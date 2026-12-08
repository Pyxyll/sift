<?php

namespace App\Triage\Metrics;

use App\Models\PipelineRun;
use App\Models\PipelineStep;
use App\Models\TicketEvent;
use App\Triage\Pipeline\BudgetGuard;
use Illuminate\Support\Facades\DB;

/** What the pipeline has actually done, read from the step and event logs. */
final class Metrics
{
    public const MODEL_STAGES = ['classify', 'investigate', 'review'];

    public const PROBLEM_STATUSES = ['invalid_output', 'invalid_input', 'unsupported_evidence', 'refused', 'error', 'timeout', 'budget_exhausted', 'turn_limit', 'token_limit', 'time_limit', 'skipped'];

    public function __construct(private readonly BudgetGuard $budget) {}

    public function summary(): array
    {
        $runs = PipelineRun::query()->where('status', 'done');
        $aiRuns = (clone $runs)->where('mode', 'ai');

        $tiers = (clone $aiRuns)->selectRaw('tier_reached, count(*) n, avg(cost_usd) cost, percentile_cont(0.5) within group (order by latency_ms) p50')
            ->groupBy('tier_reached')->get()->keyBy('tier_reached');

        $aiCount = (clone $aiRuns)->count();

        return [
            'runs' => (clone $runs)->count(),
            'ai_runs' => $aiCount,
            'baseline_runs' => (clone $runs)->where('mode', 'baseline')->count(),
            'failed_runs' => PipelineRun::where('status', 'failed')->count(),
            'avg_cost' => $aiCount ? round((float) (clone $aiRuns)->avg('cost_usd'), 6) : null,
            'median_latency_ms' => $aiCount ? (int) DB::table('pipeline_runs')->where('status', 'done')->where('mode', 'ai')->selectRaw('percentile_cont(0.5) within group (order by latency_ms) p')->value('p') : null,
            'tiers' => collect([1, 2, 3])->map(fn ($t) => [
                'tier' => $t,
                'runs' => (int) ($tiers[$t]->n ?? 0),
                'avg_cost' => isset($tiers[$t]) ? round((float) $tiers[$t]->cost, 6) : null,
                'p50_latency_ms' => isset($tiers[$t]) ? (int) $tiers[$t]->p50 : null,
            ])->all(),
            'stages' => $this->stages(),
            'tools' => $this->tools(),
            'problems' => PipelineStep::query()->whereIn('status', self::PROBLEM_STATUSES)
                ->selectRaw('stage, status, count(*) n')->groupBy('stage', 'status')->orderByDesc('n')->get()
                ->map(fn ($r) => ['stage' => $r->stage, 'status' => $r->status, 'count' => (int) $r->n])->all(),
            'fallbacks' => $this->fallbacks(),
            'corrections' => $this->corrections(),
            'budget' => [
                'spent_today' => round($this->budget->spentToday(), 4),
                'daily_limit' => $this->budget->dailyLimit(),
                'ticket_limit' => $this->budget->ticketLimit(),
                'spent_total' => round((float) PipelineStep::sum('cost_usd'), 4),
            ],
        ];
    }

    private function stages(): array
    {
        return collect(self::MODEL_STAGES)->map(function (string $stage) {
            $calls = PipelineStep::where('stage', $stage)->whereNotNull('served_model');
            $n = (clone $calls)->count();
            $agg = (clone $calls)->selectRaw('
                percentile_cont(0.5) within group (order by latency_ms) p50,
                percentile_cont(0.95) within group (order by latency_ms) p95,
                avg(input_tokens + cache_read_tokens + cache_write_tokens) avg_in,
                avg(output_tokens) avg_out,
                sum(cache_read_tokens) cached,
                sum(input_tokens + cache_read_tokens + cache_write_tokens) all_in,
                sum(cost_usd) cost,
                avg(cost_usd) avg_cost
            ')->first();

            return [
                'stage' => $stage,
                'model' => config('sift.models.'.$stage),
                'calls' => $n,
                'ok' => (clone $calls)->whereIn('status', ['ok', 'low_confidence'])->count(),
                'p50_ms' => $n ? (int) $agg->p50 : null,
                'p95_ms' => $n ? (int) $agg->p95 : null,
                'avg_input_tokens' => $n ? (int) round($agg->avg_in) : null,
                'avg_output_tokens' => $n ? (int) round($agg->avg_out) : null,
                'cache_share' => $n && $agg->all_in > 0 ? round($agg->cached / $agg->all_in, 3) : null,
                'cost' => round((float) ($agg->cost ?? 0), 4),
                'avg_cost' => $n ? round((float) $agg->avg_cost, 6) : null,
            ];
        })->all();
    }

    private function tools(): array
    {
        return PipelineStep::where('stage', 'like', 'tool:%')
            ->selectRaw("substr(stage, 6) tool, count(*) n, sum(case when status in ('ok') then 1 else 0 end) ok")
            ->groupBy('stage')->orderByDesc('n')->get()
            ->map(fn ($r) => ['tool' => $r->tool, 'calls' => (int) $r->n, 'ok' => (int) $r->ok])->all();
    }

    /** AI runs where the first tier never produced a valid answer, so the rules sorted the ticket. */
    private function fallbacks(): int
    {
        return PipelineRun::where('mode', 'ai')->where('status', 'done')
            ->whereHas('steps', fn ($q) => $q->where('stage', 'classify'))
            ->whereDoesntHave('steps', fn ($q) => $q->where('stage', 'classify')->whereIn('status', ['ok', 'low_confidence']))
            ->count();
    }

    /** How often people changed what the pipeline decided, per field. */
    private function corrections(): array
    {
        $decided = TicketEvent::whereIn('actor_type', ['ai', 'system'])->whereIn('field', ['category', 'component', 'priority', 'assignee'])
            ->where('actor', '<>', 'import')
            ->selectRaw('field, count(distinct ticket_id) n')->groupBy('field')->pluck('n', 'field');
        $changed = TicketEvent::where('actor_type', 'human')->where('action', 'override')->whereIn('field', ['category', 'component', 'priority', 'assignee'])
            ->selectRaw('field, count(distinct ticket_id) n')->groupBy('field')->pluck('n', 'field');

        return collect(['category', 'component', 'priority', 'assignee'])->map(fn ($f) => [
            'field' => $f,
            'decided' => (int) ($decided[$f] ?? 0),
            'changed' => (int) ($changed[$f] ?? 0),
        ])->all();
    }
}
