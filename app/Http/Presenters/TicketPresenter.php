<?php

namespace App\Http\Presenters;

use App\Models\Engineer;
use App\Models\ErrorEvent;
use App\Models\PipelineRun;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Triage\Code\CodeRepo;
use App\Triage\Investigation\SubmitFindings;
use Illuminate\Support\Collection;

/**
 * Shapes tickets for the browser.
 *
 * Privacy rule for the public demo: anyone can act as an engineer, so the
 * original text of a ticket is only shown to the person who wrote it, in
 * the same browser session. Everyone else sees the redacted version, the
 * same text the AI saw.
 */
final class TicketPresenter
{
    /** @param list<int> $ownTicketIds tickets submitted from this session */
    public function __construct(private readonly array $ownTicketIds = []) {}

    public function row(Ticket $t): array
    {
        $own = in_array($t->id, $this->ownTicketIds, true);

        return [
            'key' => $t->key,
            'title' => $own ? $t->title : $t->titleForAi(),
            'summary' => $t->summary,
            'status' => $t->status,
            'category' => $t->category,
            'component' => $t->component,
            'component_name' => $t->component ? config("sift.components.{$t->component}.name") : null,
            'priority' => $t->priority,
            'tier' => $t->tier,
            'needs_human' => $t->needs_human,
            'assignee' => $this->person($t->assignee),
            'duplicate_of' => $t->duplicateOf?->key,
            'due_at' => $t->due_at?->toIso8601String(),
            'created_at' => $t->created_at->toIso8601String(),
            'source' => $t->source,
            'own' => $own,
        ];
    }

    public function detail(Ticket $t): array
    {
        $own = in_array($t->id, $this->ownTicketIds, true);

        return [
            ...$this->row($t),
            'body' => $own ? $t->body : $t->textForAi(),
            'title_for_ai' => $t->titleForAi(),
            'body_for_ai' => $t->textForAi(),
            'showing_original' => $own,
            'redactions' => $t->redactions ?? [],
            'confidence' => $t->confidence,
            'needs_human_reason' => $t->needs_human_reason,
            'duplicate_of' => $t->duplicateOf ? ['key' => $t->duplicateOf->key, 'title' => $t->duplicateOf->titleForAi()] : null,
            'duplicate_suggestion' => $t->duplicateSuggestion ? ['key' => $t->duplicateSuggestion->key, 'title' => $t->duplicateSuggestion->titleForAi()] : null,
            'reviewer' => $this->person($t->reviewer),
            'assignment' => $t->assignment,
            'findings' => $t->findings ? $this->findings($t->findings) : null,
            'review' => $t->review,
            'resolution' => $t->resolution,
            'triaged_at' => $t->triaged_at?->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
        ];
    }

    /** Cited code comes with the lines themselves, and cited errors with their first frame, so the card can show them. */
    private function findings(array $findings): array
    {
        $code = app(CodeRepo::class);
        $findings['evidence'] = array_map(function ($e) use ($code) {
            if ($e['source'] === 'code' && ($ref = SubmitFindings::parseCodeRef($e['ref']))) {
                $file = $code->read($ref['path'], max(1, $ref['start'] - 2), min($ref['end'], $ref['start'] + 12) + 2);
                $e['snippet'] = $file ? [
                    'path' => $ref['path'],
                    'highlight' => [$ref['start'], $ref['end']],
                    'lines' => collect($file['lines'])->map(fn ($text, $n) => ['n' => $n, 'text' => $text])->values()->all(),
                ] : null;
            }
            if ($e['source'] === 'error' && ($event = ErrorEvent::where('key', $e['ref'])->first())) {
                $e['error'] = ['title' => $event->title, 'count' => $event->count, 'frame' => $event->frames[0] ?? null];
            }

            return $e;
        }, $findings['evidence'] ?? []);

        return $findings;
    }

    public function run(?PipelineRun $run): ?array
    {
        if (! $run) {
            return null;
        }

        return [
            'id' => $run->id,
            'mode' => $run->mode,
            'mode_reason' => $run->mode_reason,
            'status' => $run->status,
            'tier_reached' => $run->tier_reached,
            'cost_usd' => $run->cost_usd,
            'latency_ms' => $run->latency_ms,
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'steps' => $run->steps->map(fn ($s) => [
                'sequence' => $s->sequence,
                'stage' => $s->stage,
                'model' => $s->model,
                'served_model' => $s->served_model,
                'status' => $s->status,
                'input_tokens' => $s->input_tokens,
                'output_tokens' => $s->output_tokens,
                'cache_read_tokens' => $s->cache_read_tokens,
                'cache_write_tokens' => $s->cache_write_tokens,
                'cost_usd' => $s->cost_usd,
                'latency_ms' => $s->latency_ms,
                'input' => $s->input,
                'output' => $s->output,
                'note' => $s->note,
                'created_at' => $s->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /** @param Collection<int, TicketEvent> $events */
    public function events(Collection $events): array
    {
        $names = Engineer::pluck('name', 'handle');

        return $events->map(fn (TicketEvent $e) => [
            'id' => $e->id,
            'actor_type' => $e->actor_type,
            'actor' => $e->actor,
            'actor_name' => $e->actor_type === 'human' ? ($names[$e->actor] ?? $e->actor) : $e->actor,
            'action' => $e->action,
            'field' => $e->field,
            'from' => $this->displayValue($e->field, $e->from_value, $names),
            'to' => $this->displayValue($e->field, $e->to_value, $names),
            'note' => $e->note,
            'created_at' => $e->created_at?->toIso8601String(),
        ])->all();
    }

    private function displayValue(?string $field, ?string $value, $names): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            'assignee', 'reviewer' => $names[$value] ?? $value,
            'component' => config("sift.components.{$value}.name", $value),
            'category' => str_replace('_', ' ', $value),
            default => $value,
        };
    }

    private function person(?Engineer $e): ?array
    {
        return $e?->only(['id', 'name', 'handle', 'title', 'color']);
    }
}
