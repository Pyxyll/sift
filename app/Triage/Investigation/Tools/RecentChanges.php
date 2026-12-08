<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Change;
use App\Models\Ticket;

final class RecentChanges implements InvestigationTool
{
    public function name(): string
    {
        return 'recent_changes';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'List deploys, config changes, feature flags and provider notices from the last few days, newest first. Sudden problems often start right after a change.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'component' => Schema::component(nullable: true) + ['description' => 'One component, or null for every component.'],
                    'days' => ['type' => 'integer', 'description' => 'How far back to look, from 1 to 14.'],
                ],
                'required' => ['component', 'days'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        $errors = [];
        if (! Schema::validComponent($input['component'] ?? null, nullable: true)) {
            $errors[] = 'component must be a known component or null.';
        }
        if (! is_int($input['days'] ?? null) || $input['days'] < 1 || $input['days'] > 14) {
            $errors[] = 'days must be a whole number from 1 to 14.';
        }

        return $errors;
    }

    public function run(array $input, Ticket $ticket): array
    {
        $changes = Change::query()
            ->where('happened_at', '>', now()->subDays($input['days']))
            ->when($input['component'], fn ($q, $c) => $q->where('component', $c))
            ->orderByDesc('happened_at')
            ->limit(12)
            ->get();

        $rows = $changes->map(fn (Change $c) => [
            'ref' => $c->ref,
            'component' => $c->component,
            'kind' => $c->kind,
            'when' => $c->happened_at->toIso8601String(),
            'summary' => $c->summary,
            'details' => $c->details,
            'author' => $c->author,
        ])->all();

        return [
            'result' => ['now' => now()->toIso8601String(), 'changes' => $rows],
            'refs' => array_map(fn ($r) => 'change:'.$r['ref'], $rows),
        ];
    }
}
