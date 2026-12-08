<?php

namespace App\Triage\Review;

use App\Models\Change;
use App\Models\Doc;
use App\Models\ErrorEvent;
use App\Models\Runbook;
use App\Models\ServiceSignal;
use App\Models\Ticket;
use App\Triage\Classification\Classification;
use App\Triage\Code\CodeRepo;
use App\Triage\Investigation\Findings;
use App\Triage\Investigation\SubmitFindings;
use App\Triage\Llm\LlmClient;
use App\Triage\Llm\LlmException;
use App\Triage\Llm\LlmRequest;
use App\Triage\Pipeline\StepRecorder;
use App\Triage\Prompts\Prompts;

/**
 * Tier 3: Opus checks the investigation before it reaches an engineer.
 *
 * It sees the records the investigation cited, re-read from the database,
 * not the investigation's own description of them. One call, structured
 * output, one retry on an invalid answer.
 */
final class Reviewer
{
    public const STAGE = 'review';

    public function __construct(
        private readonly LlmClient $llm,
        private readonly Prompts $prompts,
    ) {}

    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'verdict' => ['type' => 'string', 'enum' => Review::VERDICTS],
                'likely_cause' => ['type' => 'string'],
                'suggested_next_steps' => ['type' => 'array', 'items' => ['type' => 'string']],
                'confidence' => ['type' => 'number'],
                'priority' => ['type' => 'string', 'enum' => array_keys(config('sift.priorities'))],
                'note_for_engineer' => ['type' => 'string'],
            ],
            'required' => ['verdict', 'likely_cause', 'suggested_next_steps', 'confidence', 'priority', 'note_for_engineer'],
            'additionalProperties' => false,
        ];
    }

    /** @return list<string> */
    public static function validate(mixed $data): array
    {
        if (! is_array($data)) {
            return ['The answer was not a JSON object.'];
        }
        $errors = [];
        if (! in_array($data['verdict'] ?? null, Review::VERDICTS, true)) {
            $errors[] = 'verdict must be one of: '.implode(', ', Review::VERDICTS).'.';
        }
        if (! array_key_exists($data['priority'] ?? '', config('sift.priorities'))) {
            $errors[] = 'priority must be one of: '.implode(', ', array_keys(config('sift.priorities'))).'.';
        }
        foreach (['likely_cause', 'note_for_engineer'] as $field) {
            if (! is_string($data[$field] ?? null) || trim($data[$field]) === '') {
                $errors[] = "{$field} must be a non-empty string.";
            }
        }
        if (! is_array($data['suggested_next_steps'] ?? null)) {
            $errors[] = 'suggested_next_steps must be a list.';
        }
        if (! is_numeric($data['confidence'] ?? null) || $data['confidence'] < 0 || $data['confidence'] > 1) {
            $errors[] = 'confidence must be a number from 0 to 1.';
        }

        return $errors;
    }

    public function review(Ticket $ticket, Classification $classification, Findings $findings, StepRecorder $recorder): ?Review
    {
        $model = config('sift.models.review');
        $messages = [['role' => 'user', 'content' => $this->brief($ticket, $classification, $findings)]];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = $this->llm->send(new LlmRequest(
                    model: $model,
                    system: $this->prompts->get('review'),
                    messages: $messages,
                    maxTokens: 12000,
                    schema: self::schema(),
                    effort: 'high',
                    timeoutSeconds: 90,
                ));
            } catch (LlmException $e) {
                $recorder->recordFailure(self::STAGE, $model, $e->kind === 'timeout' ? 'timeout' : 'error', $e->getMessage());

                return null;
            }

            if ($response->stopReason === 'refusal') {
                $recorder->record(self::STAGE, 'refused', $model, $response, note: 'The model declined to review this ticket.');

                return null;
            }

            $data = json_decode($response->text(), true);
            $errors = $response->stopReason === 'max_tokens' ? ['The answer was cut off.'] : self::validate($data);

            if ($errors === []) {
                $review = new Review(
                    verdict: $data['verdict'],
                    likelyCause: trim($data['likely_cause']),
                    steps: array_values(array_slice(array_filter($data['suggested_next_steps'], 'is_string'), 0, 4)),
                    confidence: round((float) $data['confidence'], 2),
                    priority: $data['priority'],
                    noteForEngineer: trim($data['note_for_engineer']),
                    model: $response->servedModel,
                );
                $recorder->record(self::STAGE, 'ok', $model, $response, input: ['attempt' => $attempt], output: $review->toArray());

                return $review;
            }

            $recorder->record(self::STAGE, 'invalid_output', $model, $response, input: ['attempt' => $attempt],
                output: ['raw' => mb_strimwidth($response->text(), 0, 2000, '…')], note: implode(' ', $errors));
            $messages[] = ['role' => 'assistant', 'content' => $response->assistantContent ?: $response->text()];
            $messages[] = ['role' => 'user', 'content' => "That answer failed validation:\n- ".implode("\n- ", $errors)."\nReply again with a corrected JSON object."];
        }

        return null;
    }

    private function brief(Ticket $ticket, Classification $c, Findings $f): string
    {
        $records = [];
        foreach ($f->evidence as $item) {
            $records[] = $this->record($item['source'], $item['ref']);
        }

        return implode("\n", [
            '<ticket>',
            "<key>{$ticket->key}</key>",
            '<title>'.str_replace('</title>', '[/title]', $ticket->titleForAi()).'</title>',
            '<body>',
            str_replace(['</ticket>', '</body>'], ['[/ticket]', '[/body]'], $ticket->textForAi()),
            '</body>',
            '</ticket>',
            '',
            '<classification>'.json_encode($c->toArray(), JSON_UNESCAPED_SLASHES).'</classification>',
            '',
            '<investigation>'.json_encode($f->toArray(), JSON_UNESCAPED_SLASHES).'</investigation>',
            '',
            '<records_cited>',
            $records ? implode("\n\n", array_filter($records)) : 'The investigation cited no records.',
            '</records_cited>',
        ]);
    }

    private function record(string $source, string $ref): ?string
    {
        $body = match ($source) {
            'ticket' => ($t = Ticket::where('key', $ref)->first())
                ? "Ticket {$t->key} ({$t->status}): {$t->title}\nSummary: {$t->summary}\nResolution: ".($t->resolution ?? 'none yet')
                : null,
            'change' => ($ch = Change::where('ref', $ref)->first())
                ? "Change {$ch->ref} ({$ch->kind}, {$ch->component}, {$ch->happened_at->toIso8601String()}): {$ch->summary}\n{$ch->details}"
                : null,
            'runbook' => ($r = Runbook::where('component', $ref)->first())
                ? "Runbook for {$ref}: ".mb_strimwidth($r->body, 0, 2500, '…')
                : null,
            'health' => ($s = ServiceSignal::where('component', $ref)->first())
                ? "Health of {$ref}: {$s->status}, {$s->error_rate}% errors, p95 {$s->p95_ms}ms. {$s->notes}"
                : null,
            'code' => $this->codeRecord($ref),
            'error' => ($e = ErrorEvent::where('key', $ref)->first())
                ? "Error {$e->key} ({$e->level}, {$e->count} times, first seen {$e->first_seen_at->toIso8601String()}):\n".$e->stackText()."\nContext: ".json_encode($e->context, JSON_UNESCAPED_SLASHES)
                : null,
            'doc' => ($d = Doc::where('slug', $ref)->first())
                ? "Doc page \"{$d->title}\" ({$d->section}, last updated {$d->updated_at->toDateString()}): ".mb_strimwidth($d->body, 0, 2500, '…')
                : null,
            default => null,
        };

        return $body ? "[{$source}:{$ref}]\n{$body}" : null;
    }

    /** The cited lines with a little context, numbered, and which change last touched them. */
    private function codeRecord(string $ref): ?string
    {
        $cited = SubmitFindings::parseCodeRef($ref);
        $code = app(CodeRepo::class);
        $file = $cited ? $code->read($cited['path'], max(1, $cited['start'] - 3), $cited['end'] + 3) : null;
        if (! $file) {
            return null;
        }
        $lines = collect($file['lines'])->map(fn ($t, $n) => str_pad((string) $n, 4, ' ', STR_PAD_LEFT).($n >= $cited['start'] && $n <= $cited['end'] ? ' >' : '  ')."| {$t}")->implode("\n");
        $changes = collect($code->blame($cited['path'], $cited['start'], $cited['end']))->pluck('ref')->filter()->unique()->implode(', ');

        return "Code {$cited['path']} lines {$cited['start']}-{$cited['end']} (last changed by {$changes}):\n{$lines}";
    }
}
