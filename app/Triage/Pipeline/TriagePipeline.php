<?php

namespace App\Triage\Pipeline;

use App\Models\PipelineRun;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Triage\Baseline\RuleClassifier;
use App\Triage\Classification\Classification;
use App\Triage\Classification\Classifier;
use App\Triage\Duplicates\DuplicateFinder;
use App\Triage\Investigation\Findings;
use App\Triage\Investigation\Investigator;
use App\Triage\Review\Reviewer;
use Throwable;

/**
 * The whole flow for one ticket.
 *
 *   redact (code) -> find duplicate candidates (code) -> rules (code)
 *   -> Haiku sorts it -> Sonnet investigates if needed -> Opus reviews if needed
 *   -> assign (code) -> act (code)
 *
 * Models only ever propose. Code checks every answer and makes every change.
 */
final class TriagePipeline
{
    public function __construct(
        private readonly DuplicateFinder $duplicates,
        private readonly RuleClassifier $rules,
        private readonly Classifier $classifier,
        private readonly Investigator $investigator,
        private readonly Reviewer $reviewer,
        private readonly EscalationPolicy $policy,
        private readonly BudgetGuard $budget,
        private readonly ActionExecutor $actions,
    ) {}

    public function run(Ticket $ticket): PipelineRun
    {
        $unavailable = $this->budget->aiUnavailableReason();
        $run = PipelineRun::create([
            'ticket_id' => $ticket->id,
            'mode' => $unavailable ? 'baseline' : 'ai',
            'mode_reason' => $unavailable,
            'status' => 'running',
            'started_at' => now(),
        ]);
        $recorder = new StepRecorder($run);
        $ticket->update(['status' => 'triaging']);

        try {
            $this->triage($ticket, $run, $recorder);
            $run->update(['status' => 'done', 'finished_at' => now()]);
        } catch (Throwable $e) {
            report($e);
            $recorder->record('pipeline', 'error', note: class_basename($e).': '.mb_strimwidth($e->getMessage(), 0, 500, '…'));
            $run->update(['status' => 'failed', 'error' => mb_strimwidth($e->getMessage(), 0, 1000, '…'), 'finished_at' => now()]);
            $ticket->update([
                'status' => 'new',
                'needs_human' => true,
                'needs_human_reason' => 'Triage failed partway through, so a person needs to sort this ticket.',
            ]);
        }

        return $run->refresh();
    }

    /**
     * An engineer asked for a closer look at a ticket the first tier handled.
     * Runs tiers 2 and 3 on the ticket as it stands now, including any
     * corrections people have made.
     */
    public function escalate(Ticket $ticket): PipelineRun
    {
        $unavailable = $this->budget->aiUnavailableReason();
        $run = PipelineRun::create([
            'ticket_id' => $ticket->id,
            'mode' => $unavailable ? 'baseline' : 'ai',
            'mode_reason' => $unavailable,
            'status' => 'running',
            'started_at' => now(),
        ]);
        $recorder = new StepRecorder($run);

        try {
            if ($unavailable) {
                $recorder->record('escalate', 'skipped', note: $unavailable);
                $ticket->update(['status' => 'triaged']);
                $run->update(['status' => 'done', 'finished_at' => now()]);

                return $run;
            }

            $classification = new Classification(
                category: $ticket->category ?? 'bug',
                component: $ticket->component ?? 'infrastructure',
                priority: $ticket->priority ?? 'P3',
                summary: $ticket->summary ?? $ticket->titleForAi(),
                confidence: (float) ($ticket->confidence ?? 0.5),
                duplicateOf: null,
                duplicateConfidence: 0,
                needsInvestigation: true,
                reasons: ['An engineer asked for a closer look.'],
                source: 'human',
            );

            $recorder->record('escalate', 'ok', note: 'To Sonnet: an engineer asked for a closer look.');
            $findings = $this->investigator->investigate($ticket, $classification, $recorder);
            $review = null;
            $tier = 2;
            $reviewWhy = $this->policy->reviewReason($classification, $findings->submitted() ? $findings : null);
            if ($reviewWhy && $this->budget->allows($run, 'review')) {
                $recorder->record('escalate', 'ok', note: 'To Opus: '.$reviewWhy);
                $review = $this->reviewer->review($ticket, $classification, $findings, $recorder);
                $tier = 3;
            }

            $ticket->findings = $findings->toArray();
            $ticket->review = $review?->toArray();
            $ticket->tier = max($ticket->tier, $tier);
            $ticket->status = 'triaged';
            if (! $findings->submitted()) {
                $ticket->needs_human = true;
                $ticket->needs_human_reason = 'The investigation stopped without findings ('.str_replace('_', ' ', $findings->status).').';
            }
            $ticket->save();
            TicketEvent::create([
                'ticket_id' => $ticket->id, 'actor_type' => 'ai', 'actor' => config('sift.models.investigate'),
                'action' => 'investigated', 'note' => $findings->submitted() ? $findings->likelyCause : $findings->note,
            ]);

            $run->update(['status' => 'done', 'tier_reached' => $tier, 'finished_at' => now()]);
        } catch (Throwable $e) {
            report($e);
            $recorder->record('pipeline', 'error', note: class_basename($e).': '.mb_strimwidth($e->getMessage(), 0, 500, '…'));
            $run->update(['status' => 'failed', 'error' => mb_strimwidth($e->getMessage(), 0, 1000, '…'), 'finished_at' => now()]);
            $ticket->update(['status' => 'triaged']);
        }

        return $run->refresh();
    }

    private function triage(Ticket $ticket, PipelineRun $run, StepRecorder $recorder): void
    {
        $started = hrtime(true);
        $redaction = $ticket->applyRedaction();
        $ticket->save();
        $recorder->record('redact', 'ok', output: ['replaced' => $redaction->counts], latencyMs: $this->ms($started));

        $started = hrtime(true);
        $candidates = $this->duplicates->candidates($ticket);
        $recorder->record('candidates', 'ok',
            output: ['candidates' => array_map(fn ($c) => ['key' => $c['key'], 'similarity' => $c['similarity']], $candidates)],
            latencyMs: $this->ms($started));

        $baseline = $this->rules->classify($ticket->titleForAi(), $ticket->textForAi(), $candidates);
        $recorder->record('baseline', 'ok', output: $baseline->toArray());

        $needsHuman = [];
        $classification = null;
        $ai = $run->mode === 'ai';

        if ($ai && $this->budget->allows($run, 'classify')) {
            $classification = $this->classifier->classify($ticket, $candidates, $recorder);
            if (! $classification) {
                $needsHuman[] = 'The first-tier model failed, so the rules sorted this ticket.';
            }
        }
        $classification ??= $baseline;
        $tier = 1;
        $findings = null;
        $review = null;
        $priorityBefore = null;
        $priorityChangedBy = null;

        $investigate = $ai && $classification->source !== 'baseline' && $classification->category !== 'spam'
            ? $this->policy->investigateReason($classification)
            : null;

        if ($investigate) {
            $recorder->record('escalate', 'ok', note: 'To Sonnet: '.$investigate);
            try {
                $findings = $this->investigator->investigate($ticket, $classification, $recorder);
            } catch (Throwable $e) {
                // Keep the first tier's work: a broken investigation shouldn't leave the ticket unsorted.
                report($e);
                $recorder->record('investigate', 'error', note: class_basename($e).': '.mb_strimwidth($e->getMessage(), 0, 300, '…'));
                $findings = new Findings('error', note: 'The investigation failed on the server.');
            }
            $tier = 2;

            if (! $findings->submitted()) {
                $needsHuman[] = 'The investigation stopped without findings ('.str_replace('_', ' ', $findings->status).').';
            }

            $reviewWhy = $this->policy->reviewReason($classification, $findings->submitted() ? $findings : null);
            if ($reviewWhy && $this->budget->allows($run, 'review')) {
                $recorder->record('escalate', 'ok', note: 'To Opus: '.$reviewWhy);
                $review = $this->reviewer->review($ticket, $classification, $findings, $recorder);
                $tier = 3;

                if (! $review) {
                    $needsHuman[] = 'The review failed, so the investigation hasn\'t been checked.';
                } else {
                    if ($review->verdict === 'insufficient_evidence') {
                        $needsHuman[] = 'The reviewer found the evidence too thin to act on.';
                    }
                    if ($review->priority !== $classification->priority) {
                        $priorityBefore = $classification->priority;
                        $priorityChangedBy = $review->model;
                        $classification = $classification->withPriority($review->priority);
                    }
                }
            } elseif ($reviewWhy) {
                $recorder->record('review', 'budget_exhausted', note: 'Skipped: the ticket or daily budget would be exceeded.');
                $needsHuman[] = 'The review was skipped to stay within budget.';
            }
        }

        if ($classification->source !== 'baseline' && $classification->confidence < 0.5 && $tier === 1) {
            $needsHuman[] = sprintf('The first tier was only %d%% sure.', round($classification->confidence * 100));
        }

        $run->update(['tier_reached' => $tier]);

        $done = $this->actions->apply($ticket, new Decision(
            classification: $classification,
            candidates: $candidates,
            tier: $tier,
            findings: $findings,
            review: $review,
            needsHuman: $needsHuman,
            priorityChangedBy: $priorityChangedBy,
            priorityBefore: $priorityBefore,
        ));
        $recorder->record('act', 'ok', output: ['actions' => $done]);
    }

    private function ms(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
