<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Runbook;
use App\Models\Ticket;

final class ReadRunbook implements InvestigationTool
{
    public function name(): string
    {
        return 'read_runbook';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Read the team\'s runbook for a component: what it depends on, known issues, and how to diagnose common problems.',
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
        $runbook = Runbook::where('component', $input['component'])->first();

        return [
            'result' => $runbook ? ['title' => $runbook->title, 'body' => $runbook->body] : ['note' => 'There is no runbook for this component.'],
            'refs' => $runbook ? ['runbook:'.$input['component']] : [],
        ];
    }
}
