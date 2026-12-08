<?php

namespace App\Triage\Assignment;

use App\Models\Ticket;

/** The numbers the assigner works from, read from the database. */
final class WorkloadSnapshot
{
    /** @return array<int, int> engineer id => open points */
    public function openPoints(?int $exceptTicketId = null): array
    {
        $points = [];
        Ticket::query()->open()->whereNotNull('assignee_id')
            ->when($exceptTicketId, fn ($q) => $q->where('id', '<>', $exceptTicketId))
            ->whereNull('duplicate_of_id')
            ->get(['assignee_id', 'priority'])
            ->each(function (Ticket $t) use (&$points) {
                $points[$t->assignee_id] = ($points[$t->assignee_id] ?? 0) + $t->points();
            });

        return $points;
    }

    /** @return array<int, int> engineer id => tickets resolved in this component in the last 90 days */
    public function recentInComponent(string $component): array
    {
        return Ticket::query()
            ->where('component', $component)
            ->whereIn('status', ['resolved', 'closed'])
            ->where('resolved_at', '>', now()->subDays(90))
            ->whereNotNull('assignee_id')
            ->selectRaw('assignee_id, count(*) as n')
            ->groupBy('assignee_id')
            ->pluck('n', 'assignee_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
