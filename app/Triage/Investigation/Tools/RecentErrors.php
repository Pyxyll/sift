<?php

namespace App\Triage\Investigation\Tools;

use App\Models\ErrorEvent;
use App\Models\Ticket;

final class RecentErrors implements InvestigationTool
{
    public function name(): string
    {
        return 'recent_errors';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Grouped errors and warnings from the error tracker for a component, with counts, when they started, and stack traces into the code.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['component' => Schema::component(nullable: true) + ['description' => 'One component, or null for every component.']],
                'required' => ['component'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        return Schema::validComponent($input['component'] ?? null, nullable: true) ? [] : ['component must be a known component or null.'];
    }

    public function run(array $input, Ticket $ticket): array
    {
        $events = ErrorEvent::query()
            ->when($input['component'] ?? null, fn ($q, $c) => $q->where('component', $c))
            ->orderByDesc('last_seen_at')->limit(10)->get();

        return [
            'result' => $events->isEmpty() ? ['note' => 'No errors or warnings recorded.'] : ['errors' => $events->map(fn (ErrorEvent $e) => [
                'key' => $e->key,
                'component' => $e->component,
                'level' => $e->level,
                'count' => $e->count,
                'first_seen' => $e->first_seen_at->toIso8601String(),
                'last_seen' => $e->last_seen_at->toIso8601String(),
                'stack' => $e->stackText(),
                'context' => $e->context,
            ])->all()],
            'refs' => $events->flatMap(fn (ErrorEvent $e) => [
                "error:{$e->key}",
                ...array_map(fn ($f) => "code:{$f['path']}:{$f['line']}", $e->frames),
            ])->all(),
        ];
    }
}
