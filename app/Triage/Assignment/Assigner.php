<?php

namespace App\Triage\Assignment;

use App\Models\Engineer;
use Illuminate\Support\Collection;

/**
 * Suggests who should take a ticket and who should review it.
 *
 * This is plain code, not a model, on purpose. Choosing a person is the
 * most sensitive decision in the pipeline, so it uses only what people have
 * said they work on, what they've recently worked on, and how much is on
 * their plate. It never looks at performance. Every suggestion carries its
 * score breakdown, and a person can always override it.
 */
final class Assigner
{
    public const EXPERTISE_WEIGHT = 3.0;

    public const EXPERIENCE_PER_TICKET = 0.4;

    public const EXPERIENCE_CAP = 5;

    public const LOAD_WEIGHT = 4.0;

    public const SECURITY_BONUS = 3.0;

    /**
     * @param  Collection<int, Engineer>  $engineers
     * @param  array<int, int>  $openPoints  engineer id => points of open work
     * @param  array<int, int>  $recentInComponent  engineer id => tickets they closed in this component in the last 90 days
     */
    public function suggest(string $component, string $category, string $priority, Collection $engineers, array $openPoints, array $recentInComponent): AssignmentResult
    {
        $ticketPoints = (int) config("sift.priorities.{$priority}.points", 1);
        $security = $category === 'security';

        $rows = $engineers->map(function (Engineer $e) use ($component, $openPoints, $recentInComponent, $ticketPoints, $security, $priority) {
            $level = $e->expertiseIn($component);
            $recent = min($recentInComponent[$e->id] ?? 0, self::EXPERIENCE_CAP);
            $open = $openPoints[$e->id] ?? 0;
            $loadRatio = $e->capacity_points > 0 ? $open / $e->capacity_points : 1;

            $expertisePoints = $level * self::EXPERTISE_WEIGHT;
            $experiencePoints = $recent * self::EXPERIENCE_PER_TICKET;
            $loadPoints = -round($loadRatio * self::LOAD_WEIGHT, 2);
            $securityPoints = $security && $e->hasSkill('security') ? self::SECURITY_BONUS : 0.0;

            $excluded = null;
            if ($e->on_leave) {
                $excluded = 'On leave';
            } elseif ($open + $ticketPoints > $e->capacity_points) {
                $excluded = 'At capacity';
            } elseif ($priority === 'P1' && $level < 2 && ! ($security && $e->hasSkill('security'))) {
                $excluded = 'Urgent tickets go to someone with experience in this area';
            }

            return [
                'engineer_id' => $e->id,
                'name' => $e->name,
                'handle' => $e->handle,
                'expertise' => $level,
                'expertise_points' => $expertisePoints,
                'recent' => $recent,
                'experience_points' => round($experiencePoints, 2),
                'open_points' => $open,
                'capacity' => $e->capacity_points,
                'load_points' => $loadPoints,
                'security_points' => $securityPoints,
                'total' => round($expertisePoints + $experiencePoints + $loadPoints + $securityPoints, 2),
                'excluded' => $excluded,
            ];
        })->sortBy([['total', 'desc'], ['open_points', 'asc'], ['engineer_id', 'asc']])->values();

        $eligible = $rows->whereNull('excluded')->values();
        $flag = null;

        if ($eligible->isEmpty()) {
            // Nobody has room. Don't block the ticket and don't hand it to someone
            // outside the area: give it to the least-loaded person who knows the
            // area, over capacity, and tell a human so a lead can rebalance.
            $available = $rows->filter(fn ($r) => $r['excluded'] !== 'On leave');
            $experts = $available->filter(fn ($r) => $r['expertise'] >= 2 || $r['security_points'] > 0);
            $eligible = ($experts->isNotEmpty() ? $experts : $available)->sortBy([['open_points', 'asc'], ['total', 'desc']])->values();
            $flag = $experts->isNotEmpty()
                ? 'Everyone who knows this area is at capacity, so it went to the least loaded of them. A lead may want to rebalance.'
                : 'Nobody who knows this area is available, so it went to whoever has the most room.';
        }

        $assignee = $eligible->first();
        $reviewerPool = $rows->filter(fn ($r) => $assignee === null || $r['engineer_id'] !== $assignee['engineer_id'])
            ->filter(fn ($r) => $r['excluded'] !== 'On leave');
        $reviewer = $reviewerPool->first(fn ($r) => $security ? $r['security_points'] > 0 : $r['expertise'] >= 2)
            ?? $reviewerPool->first();

        return new AssignmentResult(
            assigneeId: $assignee['engineer_id'] ?? null,
            reviewerId: $reviewer['engineer_id'] ?? null,
            candidates: $rows->all(),
            rationale: $assignee ? $this->rationale($assignee, $component) : 'No one is available.',
            flag: $flag,
        );
    }

    private function rationale(array $row, string $component): string
    {
        $area = config("sift.components.{$component}.name", $component);
        $parts = [];
        $parts[] = match ($row['expertise']) {
            3 => "leads on {$area}",
            2 => "works regularly on {$area}",
            1 => "knows {$area}",
            default => "has the most room",
        };
        if ($row['recent'] > 0) {
            $parts[] = "closed {$row['recent']} similar ".($row['recent'] === 1 ? 'ticket' : 'tickets').' recently';
        }
        $parts[] = $row['excluded'] === 'At capacity'
            ? "already has {$row['open_points']} of {$row['capacity']} points in use"
            : "has {$row['open_points']} of {$row['capacity']} points in use";
        if ($row['security_points'] > 0) {
            $parts[] = 'covers security';
        }

        return ucfirst($row['name']).' '.implode(', ', $parts).'.';
    }
}
