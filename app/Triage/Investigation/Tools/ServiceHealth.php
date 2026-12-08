<?php

namespace App\Triage\Investigation\Tools;

use App\Models\ServiceSignal;
use App\Models\Ticket;

final class ServiceHealth implements InvestigationTool
{
    public function name(): string
    {
        return 'service_health';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Current health of a component: status, error rate, slowest-5% response time, and any notes from monitoring.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['component' => Schema::component()],
                'required' => ['component'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        return Schema::validComponent($input['component'] ?? null) ? [] : ['component must be a known component.'];
    }

    public function run(array $input, Ticket $ticket): array
    {
        $signal = ServiceSignal::where('component', $input['component'])->first();

        if (! $signal) {
            return ['result' => ['note' => 'No monitoring data for this component.'], 'refs' => []];
        }

        return [
            'result' => [
                'component' => $signal->component,
                'status' => $signal->status,
                'error_rate_percent' => $signal->error_rate,
                'p95_ms' => $signal->p95_ms,
                'notes' => $signal->notes,
                'measured_at' => $signal->measured_at->toIso8601String(),
            ],
            'refs' => ['health:'.$input['component']],
        ];
    }
}
