<?php

namespace App\Triage\Investigation;

use App\Models\Ticket;
use App\Triage\Classification\Classification;
use App\Triage\Investigation\Tools\Blame;
use App\Triage\Investigation\Tools\InvestigationTool;
use App\Triage\Investigation\Tools\ReadDoc;
use App\Triage\Investigation\Tools\ReadFile;
use App\Triage\Investigation\Tools\ReadRunbook;
use App\Triage\Investigation\Tools\RecentChanges;
use App\Triage\Investigation\Tools\RecentErrors;
use App\Triage\Investigation\Tools\SearchCode;
use App\Triage\Investigation\Tools\SearchDocs;
use App\Triage\Investigation\Tools\SearchPastTickets;
use App\Triage\Investigation\Tools\ServiceHealth;
use App\Triage\Investigation\Tools\ShowChange;
use App\Triage\Llm\LlmClient;
use App\Triage\Llm\LlmException;
use App\Triage\Llm\LlmRequest;
use App\Triage\Pipeline\BudgetGuard;
use App\Triage\Pipeline\StepRecorder;
use App\Triage\Prompts\Prompts;
use Throwable;

/**
 * Tier 2: Sonnet investigates with eleven read-only tools.
 *
 * A bounded loop: it stops at whichever comes first of the turn limit, the
 * input-token limit, the time limit, or the ticket's budget, and records
 * which. The tools only read. Nothing the model does here changes the
 * ticket; code applies the outcome afterwards.
 */
final class Investigator
{
    public const STAGE = 'investigate';

    /** @var array<string, InvestigationTool> */
    private array $tools;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly Prompts $prompts,
        private readonly BudgetGuard $budget,
        SearchPastTickets $search,
        ReadRunbook $runbook,
        RecentChanges $changes,
        ServiceHealth $health,
        SearchDocs $searchDocs,
        ReadDoc $readDoc,
        RecentErrors $errors,
        SearchCode $searchCode,
        ReadFile $readFile,
        Blame $blame,
        ShowChange $showChange,
    ) {
        foreach ([$search, $runbook, $changes, $health, $searchDocs, $readDoc, $errors, $searchCode, $readFile, $blame, $showChange] as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function investigate(Ticket $ticket, Classification $classification, StepRecorder $recorder, ?string $model = null): Findings
    {
        $limits = config('sift.investigation');
        $model ??= config('sift.models.investigate');
        $started = microtime(true);
        $inputTokens = 0;
        $seenRefs = [];
        $nudged = false;

        $definitions = array_values(array_map(fn (InvestigationTool $t) => $t->definition(), $this->tools));
        $definitions[] = SubmitFindings::definition();

        $messages = [['role' => 'user', 'content' => $this->brief($ticket, $classification)]];

        for ($turn = 1; $turn <= $limits['max_turns']; $turn++) {
            if (! $this->budget->allows($recorder->run, self::STAGE)) {
                return $this->stopped('budget', $turn - 1, 'Stopped: the ticket or daily budget would be exceeded.', $recorder);
            }
            if (microtime(true) - $started > $limits['max_seconds']) {
                return $this->stopped('time_limit', $turn - 1, "Stopped after {$limits['max_seconds']} seconds.", $recorder);
            }
            if ($inputTokens > $limits['max_input_tokens']) {
                return $this->stopped('token_limit', $turn - 1, "Stopped after reading {$inputTokens} tokens.", $recorder);
            }

            try {
                $response = $this->llm->send(new LlmRequest(
                    model: $model,
                    system: $this->prompts->get('investigate'),
                    messages: $messages,
                    maxTokens: 8000,
                    tools: $definitions,
                    effort: 'medium',
                    timeoutSeconds: $limits['request_timeout_seconds'],
                ));
            } catch (LlmException $e) {
                $recorder->recordFailure(self::STAGE, $model, $e->kind === 'timeout' ? 'timeout' : 'error', $e->getMessage());

                return new Findings('error', turns: $turn, note: $e->getMessage());
            }

            $inputTokens += $response->usage->totalInput();
            $uses = $response->toolUses();

            if ($response->stopReason === 'refusal') {
                $recorder->record(self::STAGE, 'refused', $model, $response, input: ['turn' => $turn]);

                return new Findings('refused', turns: $turn, note: 'The model declined to investigate this ticket.');
            }

            $recorder->record(self::STAGE, 'ok', $model, $response,
                input: ['turn' => $turn],
                output: ['tool_calls' => array_map(fn ($u) => $u['name'], $uses), 'text' => mb_strimwidth($response->text(), 0, 600, '…')]);

            $messages[] = ['role' => 'assistant', 'content' => $response->assistantContent];

            if ($uses === []) {
                if ($nudged || $response->stopReason === 'max_tokens') {
                    return new Findings('no_findings', turns: $turn, note: 'The model stopped without submitting findings.');
                }
                $nudged = true;
                $messages[] = ['role' => 'user', 'content' => 'Call submit_findings now with what you have, even if the answer is that the records don\'t explain it.'];

                continue;
            }

            $results = [];
            foreach ($uses as $use) {
                if ($use['name'] === SubmitFindings::NAME) {
                    $errors = SubmitFindings::validate($use['input']);
                    if ($errors === []) {
                        return $this->finish($use['input'], $seenRefs, $turn, $recorder);
                    }
                    $recorder->record('tool:'.SubmitFindings::NAME, 'invalid_output', input: $use['input'], note: implode(' ', $errors));
                    $results[] = $this->toolResult($use['id'], ['errors' => $errors], true);

                    continue;
                }

                $results[] = $this->runTool($use, $ticket, $recorder, $seenRefs);
            }

            if ($turn === $limits['max_turns'] - 1) {
                $results[] = ['type' => 'text', 'text' => 'You have one turn left. Call submit_findings next.'];
            }
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        return $this->stopped('turn_limit', $limits['max_turns'], "Stopped after {$limits['max_turns']} turns without findings.", $recorder);
    }

    /** @param array{id: string, name: string, input: array} $use */
    private function runTool(array $use, Ticket $ticket, StepRecorder $recorder, array &$seenRefs): array
    {
        $tool = $this->tools[$use['name']] ?? null;
        if (! $tool) {
            $recorder->record('tool:'.$use['name'], 'error', input: $use['input'], note: 'Unknown tool.');

            return $this->toolResult($use['id'], ['error' => "There is no tool called {$use['name']}."], true);
        }

        $started = hrtime(true);
        try {
            // Checking input can touch the tool's backing store (the code tools ask git which files exist),
            // so it sits inside the same guard as running the tool.
            $errors = $tool->validate($use['input']);
            if ($errors) {
                $recorder->record('tool:'.$tool->name(), 'invalid_input', input: $use['input'], note: implode(' ', $errors));

                return $this->toolResult($use['id'], ['errors' => $errors], true);
            }

            ['result' => $result, 'refs' => $refs] = $tool->run($use['input'], $ticket);
        } catch (Throwable $e) {
            report($e);
            $recorder->record('tool:'.$tool->name(), 'error', input: $use['input'], note: 'The tool failed.', latencyMs: $this->ms($started));

            return $this->toolResult($use['id'], ['error' => 'The tool failed. Try a different query or tool.'], true);
        }

        array_push($seenRefs, ...$refs);
        $recorder->record('tool:'.$tool->name(), 'ok', input: $use['input'], output: ['refs' => $refs], latencyMs: $this->ms($started));

        return $this->toolResult($use['id'], $result, false);
    }

    private function finish(array $input, array $seenRefs, int $turn, StepRecorder $recorder): Findings
    {
        [$evidence, $dropped] = SubmitFindings::checkEvidence($input['evidence'], array_unique($seenRefs));
        $confidence = (float) $input['confidence'];
        $note = null;
        if ($dropped > 0 && $evidence === []) {
            $confidence = min($confidence, 0.3);
            $note = 'None of the cited evidence matched what the tools returned, so confidence was capped.';
        } elseif ($dropped > 0) {
            $note = "{$dropped} cited item(s) didn't match anything the tools returned and were removed.";
        }

        $findings = new Findings(
            status: Findings::SUBMITTED,
            likelyCause: trim($input['likely_cause']),
            evidence: $evidence,
            steps: array_values(array_slice($input['suggested_next_steps'], 0, 4)),
            confidence: round($confidence, 2),
            needsSeniorReview: $input['needs_senior_review'],
            unsupportedEvidence: $dropped,
            turns: $turn,
            note: $note,
        );

        $recorder->record('tool:'.SubmitFindings::NAME, $dropped ? 'unsupported_evidence' : 'ok', output: $findings->toArray(), note: $note);

        return $findings;
    }

    private function stopped(string $status, int $turns, string $note, StepRecorder $recorder): Findings
    {
        $recorder->record(self::STAGE, $status === 'budget' ? 'budget_exhausted' : $status, note: $note);

        return new Findings($status, turns: $turns, note: $note);
    }

    private function brief(Ticket $ticket, Classification $c): string
    {
        $component = config("sift.components.{$c->component}.name", $c->component);

        return implode("\n", [
            '<ticket>',
            "<key>{$ticket->key}</key>",
            '<title>'.str_replace('</title>', '[/title]', $ticket->titleForAi()).'</title>',
            '<body>',
            str_replace(['</ticket>', '</body>'], ['[/ticket]', '[/body]'], $ticket->textForAi()),
            '</body>',
            '</ticket>',
            '',
            "First tier: {$c->category} in {$component} ({$c->component}), {$c->priority}. Summary: {$c->summary}",
            'Opened: '.$ticket->created_at?->toIso8601String(),
            '',
            'Work out the most likely cause and what to check first, then call submit_findings.',
        ]);
    }

    private function toolResult(string $id, array $content, bool $isError): array
    {
        return [
            'type' => 'tool_result',
            'toolUseID' => $id,
            'content' => json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'isError' => $isError,
        ];
    }

    private function ms(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
