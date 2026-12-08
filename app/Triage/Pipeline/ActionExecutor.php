<?php

namespace App\Triage\Pipeline;

use App\Models\Engineer;
use App\Models\EngineerNotification;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Triage\Assignment\Assigner;
use App\Triage\Assignment\WorkloadSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * Applies a decision to the ticket. This is the only place the pipeline
 * changes anything, and every change is written to the ticket's event log
 * with who made it: which model, the rules, or the assigner.
 */
final class ActionExecutor
{
    public function __construct(
        private readonly Assigner $assigner,
        private readonly WorkloadSnapshot $workload,
    ) {}

    /** @return list<string> plain descriptions of what was done */
    public function apply(Ticket $ticket, Decision $d): array
    {
        return DB::transaction(function () use ($ticket, $d) {
            $c = $d->classification;
            $actor = $c->source === 'baseline' ? ['system', 'rules'] : ['ai', $c->source];
            $done = [];
            $needsHuman = $d->needsHuman;

            foreach (['category' => $c->category, 'component' => $c->component] as $field => $value) {
                $this->set($ticket, $field, $value, $actor, $done);
            }

            if ($d->priorityChangedBy) {
                $this->set($ticket, 'priority', $d->priorityBefore, $actor, $done);
                $this->set($ticket, 'priority', $c->priority, ['ai', $d->priorityChangedBy], $done, 'Changed by the review.');
            } else {
                $this->set($ticket, 'priority', $c->priority, $actor, $done);
            }

            $ticket->summary = $c->summary;
            $ticket->confidence = $c->confidence;
            $ticket->tier = $d->tier;
            $ticket->findings = $d->findings?->toArray();
            $ticket->review = $d->review?->toArray();

            $linkedTo = $this->duplicates($ticket, $d, $actor, $done);

            if ($c->category === 'spam') {
                $done[] = 'Left unassigned as possible spam.';
                $this->event($ticket, $actor, 'left_unassigned', note: 'Possible spam. Nothing is deleted automatically.');
            } elseif ($linkedTo) {
                $ticket->assignee_id = $linkedTo->assignee_id;
                if ($linkedTo->assignee_id) {
                    $done[] = "Gave it to {$linkedTo->assignee?->name}, who owns {$linkedTo->key}.";
                    $this->event($ticket, ['system', 'assigner'], 'assigned', 'assignee', null, $linkedTo->assignee?->handle, "Owner of {$linkedTo->key}.");
                }
            } else {
                $needsHuman = array_merge($needsHuman, $this->assign($ticket, $c, $done));
            }

            $sla = (int) config("sift.priorities.{$c->priority}.sla_hours");
            $ticket->due_at = $ticket->created_at->copy()->addHours($sla);
            $this->event($ticket, ['system', 'rules'], 'due_set', 'due_at', null, $ticket->due_at->toIso8601String(), "{$c->priority} is due within {$sla} hours.");
            $done[] = "Set it due by {$ticket->due_at->format('D j M, H:i')} ({$c->priority}).";

            $this->notify($ticket, $c, $done);

            $ticket->needs_human = $needsHuman !== [];
            $ticket->needs_human_reason = $needsHuman ? implode(' ', array_unique($needsHuman)) : null;
            if ($ticket->needs_human) {
                $this->event($ticket, ['system', 'pipeline'], 'flagged', note: $ticket->needs_human_reason);
                $done[] = 'Flagged for a person to check.';
            }

            $ticket->status = 'triaged';
            $ticket->triaged_at = now();
            $ticket->save();

            return $done;
        });
    }

    private function duplicates(Ticket $ticket, Decision $d, array $actor, array &$done): ?Ticket
    {
        $c = $d->classification;
        if (! $c->duplicateOf) {
            return null;
        }

        $candidate = collect($d->candidates)->firstWhere('key', $c->duplicateOf);
        $original = Ticket::where('key', $c->duplicateOf)->first();
        if (! $candidate || ! $original) {
            return null;
        }

        $cfg = config('sift.duplicates');
        $who = $c->source === 'baseline' ? 'Rules' : 'Model';
        if ($c->duplicateConfidence >= $cfg['auto_link_confidence'] && $candidate['similarity'] >= $cfg['auto_link_similarity']) {
            $ticket->duplicate_of_id = $original->id;
            $this->event($ticket, $actor, 'linked_duplicate', 'duplicate_of', null, $original->key,
                sprintf('%s %d%% sure, text similarity %.2f.', $who, round($c->duplicateConfidence * 100), $candidate['similarity']));
            $done[] = "Linked it as a duplicate of {$original->key}.";

            return $original;
        }

        $ticket->duplicate_suggestion_id = $original->id;
        $this->event($ticket, $actor, 'suggested_duplicate', 'duplicate_of', null, $original->key,
            sprintf('Not linked automatically: %s %d%% sure, text similarity %.2f.', strtolower($who), round($c->duplicateConfidence * 100), $candidate['similarity']));
        $done[] = "Suggested it may duplicate {$original->key}.";

        return null;
    }

    /** @return list<string> reasons for a person to look */
    private function assign(Ticket $ticket, $c, array &$done): array
    {
        $engineers = Engineer::orderBy('id')->get();
        $result = $this->assigner->suggest(
            $c->component, $c->category, $c->priority, $engineers,
            $this->workload->openPoints($ticket->id),
            $this->workload->recentInComponent($c->component),
        );

        $ticket->assignment = $result->toArray();
        $ticket->assignee_id = $result->assigneeId;
        $ticket->reviewer_id = $result->reviewerId;

        $assignee = $engineers->firstWhere('id', $result->assigneeId);
        $reviewer = $engineers->firstWhere('id', $result->reviewerId);

        if ($assignee) {
            $this->event($ticket, ['system', 'assigner'], 'assigned', 'assignee', null, $assignee->handle, $result->rationale);
            $done[] = "Assigned it to {$assignee->name}.";
        }
        if ($reviewer) {
            $this->event($ticket, ['system', 'assigner'], 'reviewer_set', 'reviewer', null, $reviewer->handle);
            $done[] = "Asked {$reviewer->name} to review.";
        }

        return $result->flag ? [$result->flag] : [];
    }

    private function notify(Ticket $ticket, $c, array &$done): void
    {
        if (! $ticket->assignee_id) {
            return;
        }

        $ids = [$ticket->assignee_id];
        if ($ticket->reviewer_id && ($c->priority === 'P1' || $c->category === 'security')) {
            $ids[] = $ticket->reviewer_id;
        }

        foreach (array_unique($ids) as $id) {
            EngineerNotification::create([
                'engineer_id' => $id,
                'ticket_id' => $ticket->id,
                'message' => "{$c->priority} {$ticket->key}: ".mb_strimwidth($c->summary, 0, 140, '…'),
            ]);
        }

        $this->event($ticket, ['system', 'notifier'], 'notified', note: count($ids) === 1 ? 'Assignee notified.' : 'Assignee and reviewer notified.');
        $done[] = count($ids) === 1 ? 'Notified the assignee.' : 'Notified the assignee and reviewer.';
    }

    private function set(Ticket $ticket, string $field, ?string $value, array $actor, array &$done, ?string $note = null): void
    {
        $before = $ticket->{$field};
        if ($value === null || $before === $value) {
            return;
        }
        $ticket->{$field} = $value;
        $this->event($ticket, $actor, 'set', $field, $before, $value, $note);
        if ($note) {
            $done[] = ucfirst($field)." changed from {$before} to {$value}. {$note}";
        }
    }

    private function event(Ticket $ticket, array $actor, string $action, ?string $field = null, ?string $from = null, ?string $to = null, ?string $note = null): void
    {
        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'actor_type' => $actor[0],
            'actor' => $actor[1],
            'action' => $action,
            'field' => $field,
            'from_value' => $from,
            'to_value' => $to,
            'note' => $note,
        ]);
    }
}
