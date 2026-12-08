<?php

namespace App\Triage\Classification;

use App\Models\Ticket;
use App\Triage\Docs\DocSearch;
use App\Triage\Llm\LlmClient;
use App\Triage\Llm\LlmException;
use App\Triage\Llm\LlmRequest;
use App\Triage\Llm\LlmResponse;
use App\Triage\Pipeline\StepRecorder;
use App\Triage\Prompts\Prompts;

/**
 * Tier 1: Haiku sorts every ticket.
 *
 * The answer must match a JSON schema, and code then checks what the schema
 * can't (ranges, and that a duplicate is one we offered). A bad answer gets
 * one retry with the problems listed; a second bad answer, a refusal or an
 * API error returns null and the pipeline falls back to the rules.
 */
final class Classifier
{
    public const STAGE = 'classify';

    public function __construct(
        private readonly LlmClient $llm,
        private readonly Prompts $prompts,
        private readonly DocSearch $docs,
    ) {}

    /** @param list<array{key: string, title: string, excerpt?: string, status: string, priority?: ?string, component: ?string, created_at: string, similarity: float}> $candidates */
    public function classify(Ticket $ticket, array $candidates, StepRecorder $recorder, ?string $model = null): ?Classification
    {
        $model ??= config('sift.models.classify');
        $candidateKeys = array_column($candidates, 'key');
        $related = config('sift.docs.classify_with_docs') ? $this->docs->forTicket($ticket, (int) config('sift.docs.related')) : [];
        $input = ['candidates' => $candidateKeys, 'docs' => array_column($related, 'slug')];
        $messages = [['role' => 'user', 'content' => $this->ticketMessage($ticket, $candidates, $related)]];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $request = new LlmRequest(
                model: $model,
                system: $this->prompts->get('classify'),
                messages: $messages,
                maxTokens: 4000,
                schema: ClassificationSchema::schema(),
                effort: 'low',
                timeoutSeconds: 30,
            );

            try {
                $response = $this->llm->send($request);
            } catch (LlmException $e) {
                $recorder->recordFailure(self::STAGE, $model, $e->kind === 'timeout' ? 'timeout' : 'error', $e->getMessage());

                return null;
            }

            if ($response->stopReason === 'refusal') {
                $recorder->record(self::STAGE, 'refused', $model, $response, note: 'The model declined to classify this ticket.');

                return null;
            }

            $data = json_decode($response->text(), true);
            $errors = $response->stopReason === 'max_tokens'
                ? ['The answer was cut off before it finished.']
                : ClassificationSchema::validate($data, $candidateKeys);

            if ($errors === []) {
                $classification = Classification::fromModel($data, $model);
                $recorder->record(self::STAGE, $classification->confidence < 0.6 ? 'low_confidence' : 'ok', $model, $response,
                    input: [...$input, 'attempt' => $attempt],
                    output: $classification->toArray());

                return $classification;
            }

            $recorder->record(self::STAGE, 'invalid_output', $model, $response,
                input: [...$input, 'attempt' => $attempt],
                output: ['raw' => mb_strimwidth($response->text(), 0, 2000, '…')],
                note: implode(' ', $errors));

            $messages = $this->withCorrection($messages, $response, $errors);
        }

        return null;
    }

    /** The ticket, candidates and related docs as the model sees them. Only redacted text goes in. */
    public function ticketMessage(Ticket $ticket, array $candidates, array $docs = []): string
    {
        $lines = ['<ticket>', "<title>{$this->clean($ticket->titleForAi())}</title>", '<body>', $this->clean($ticket->textForAi()), '</body>', '</ticket>', ''];

        if ($candidates === []) {
            $lines[] = '<duplicate_candidates>None found.</duplicate_candidates>';
        } else {
            $lines[] = '<duplicate_candidates>';
            foreach ($candidates as $c) {
                $area = $c['component'] ? config("sift.components.{$c['component']}.name", $c['component']) : 'unsorted';
                $lines[] = sprintf('- %s (%s, %s, %s, opened %s): "%s"', $c['key'], $c['status'], $c['priority'] ?? 'no priority', $area, substr($c['created_at'], 0, 10), $this->clean($c['title']));
                if (($c['excerpt'] ?? '') !== '') {
                    $lines[] = '  '.$this->clean($c['excerpt']);
                }
            }
            $lines[] = '</duplicate_candidates>';
        }

        if ($docs !== []) {
            $lines[] = '';
            $lines[] = '<related_docs>';
            foreach ($docs as $d) {
                $lines[] = sprintf('- %s (%s, updated %s): "%s". %s', $d['slug'], $d['section'] === 'help' ? 'help centre' : 'engineering wiki', $d['updated_at'], $d['title'], $d['summary']);
            }
            $lines[] = '</related_docs>';
        }

        return implode("\n", $lines);
    }

    private function withCorrection(array $messages, LlmResponse $response, array $errors): array
    {
        $messages[] = ['role' => 'assistant', 'content' => $response->assistantContent ?: $response->text()];
        $messages[] = ['role' => 'user', 'content' => "That answer failed validation:\n- ".implode("\n- ", $errors)."\nReply again with a corrected JSON object."];

        return $messages;
    }

    /** Stop ticket text from closing our tags early. */
    private function clean(string $text): string
    {
        return str_replace(
            ['</ticket>', '<ticket>', '</body>', '</title>', '</duplicate_candidates>', '<duplicate_candidates>'],
            ['[/ticket]', '[ticket]', '[/body]', '[/title]', '[/duplicate_candidates]', '[duplicate_candidates]'],
            $text,
        );
    }
}
