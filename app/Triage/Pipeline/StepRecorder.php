<?php

namespace App\Triage\Pipeline;

use App\Models\PipelineRun;
use App\Models\PipelineStep;
use App\Triage\Llm\LlmResponse;
use App\Triage\Llm\Pricing;
use App\Triage\Llm\Usage;

/** Writes the step-level log: one row per stage, model call and tool call, with tokens, cost and latency. */
final class StepRecorder
{
    private int $sequence = 0;

    public function __construct(public readonly PipelineRun $run) {}

    public function record(
        string $stage,
        string $status,
        ?string $model = null,
        ?LlmResponse $response = null,
        ?array $input = null,
        ?array $output = null,
        ?string $note = null,
        int $latencyMs = 0,
    ): PipelineStep {
        $usage = $response?->usage ?? new Usage;
        $served = $response?->servedModel;
        $cost = $response ? Pricing::cost($served ?: $model, $usage) : 0.0;
        $latency = $response?->latencyMs ?? $latencyMs;

        $step = PipelineStep::create([
            'run_id' => $this->run->id,
            'ticket_id' => $this->run->ticket_id,
            'sequence' => ++$this->sequence,
            'stage' => $stage,
            'model' => $model,
            'served_model' => $served,
            'status' => $status,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cache_read_tokens' => $usage->cacheReadTokens,
            'cache_write_tokens' => $usage->cacheWriteTokens,
            'cost_usd' => $cost,
            'latency_ms' => $latency,
            'input' => $input,
            'output' => $output,
            'note' => $note,
        ]);

        $this->run->cost_usd = round($this->run->cost_usd + $cost, 6);
        $this->run->latency_ms += $latency;
        $this->run->save();

        return $step;
    }

    /** A model call that failed before returning anything. */
    public function recordFailure(string $stage, string $model, string $status, string $note, int $latencyMs = 0): PipelineStep
    {
        return $this->record($stage, $status, model: $model, note: $note, latencyMs: $latencyMs);
    }

    public function runCost(): float
    {
        return (float) $this->run->cost_usd;
    }
}
