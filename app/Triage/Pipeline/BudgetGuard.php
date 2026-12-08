<?php

namespace App\Triage\Pipeline;

use App\Models\PipelineRun;
use App\Models\PipelineStep;
use App\Triage\Llm\LlmClient;

/**
 * Two spending limits, checked before every model call: one per day across
 * the whole demo, one per ticket. When either is reached the pipeline keeps
 * working on the rule baseline and says so.
 */
final class BudgetGuard
{
    /** Rough upper estimates per call, used to decide whether to start a call. */
    public const ESTIMATES = [
        'classify' => 0.003,
        'investigate' => 0.04,
        'review' => 0.08,
    ];

    public function __construct(private readonly LlmClient $llm) {}

    /** Null when the AI can run, otherwise the reason it can't. */
    public function aiUnavailableReason(): ?string
    {
        if (! $this->llm->isAvailable()) {
            return 'No API key is configured, so the rules are running on their own.';
        }
        if ($this->spentToday() >= $this->dailyLimit()) {
            return sprintf('Today\'s AI budget of $%.2f is used up, so the rules are running on their own until midnight UTC.', $this->dailyLimit());
        }

        return null;
    }

    /**
     * What the status line shows. Like aiUnavailableReason(), except a web
     * container without the key trusts SIFT_AI_ON_WORKER, because triage runs
     * on the worker, which has it.
     */
    public function statusReason(): ?string
    {
        if (! $this->llm->isAvailable() && ! config('sift.ai_on_worker')) {
            return 'No API key is configured, so the rules are running on their own.';
        }
        if ($this->spentToday() >= $this->dailyLimit()) {
            return sprintf('Today\'s AI budget of $%.2f is used up, so the rules are running on their own until midnight UTC.', $this->dailyLimit());
        }

        return null;
    }

    public function allows(PipelineRun $run, string $stage): bool
    {
        $estimate = self::ESTIMATES[$stage] ?? 0.05;

        return $this->spentToday() + $estimate <= $this->dailyLimit()
            && (float) $run->cost_usd + $estimate <= $this->ticketLimit();
    }

    public function spentToday(): float
    {
        return (float) PipelineStep::query()->where('created_at', '>=', now()->utc()->startOfDay())->sum('cost_usd');
    }

    public function dailyLimit(): float
    {
        return (float) config('sift.budget.daily_usd');
    }

    public function ticketLimit(): float
    {
        return (float) config('sift.budget.ticket_usd');
    }
}
