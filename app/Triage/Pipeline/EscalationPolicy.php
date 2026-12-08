<?php

namespace App\Triage\Pipeline;

use App\Triage\Classification\Classification;
use App\Triage\Investigation\Findings;

/** Decides when a bigger model is worth paying for. Plain rules, so they can be read and argued with. */
final class EscalationPolicy
{
    /** Why Sonnet should investigate, or null if the first tier is enough. */
    public function investigateReason(Classification $c): ?string
    {
        $cfg = config('sift.escalation');

        return match (true) {
            in_array($c->category, $cfg['investigate_categories'], true) => ucfirst(str_replace('_', ' ', $c->category)).' tickets always get a closer look.',
            in_array($c->priority, $cfg['investigate_priorities'], true) => "{$c->priority} tickets always get a closer look.",
            $c->confidence < $cfg['investigate_below_confidence'] => sprintf('The first tier was only %d%% sure.', round($c->confidence * 100)),
            $c->needsInvestigation => 'The first tier flagged that the cause needs digging into.',
            default => null,
        };
    }

    /** Why Opus should review the investigation, or null if it can stand. */
    public function reviewReason(Classification $c, ?Findings $findings): ?string
    {
        $cfg = config('sift.escalation');

        return match (true) {
            $findings === null => null,
            in_array($c->category, $cfg['review_categories'], true) => 'Security findings are always checked by a second model.',
            in_array($c->priority, $cfg['review_priorities'], true) => 'Urgent findings are always checked by a second model.',
            $findings->confidence < $cfg['review_below_confidence'] => sprintf('The investigation was only %d%% sure.', round($findings->confidence * 100)),
            $findings->unsupportedEvidence > 0 => 'The investigation cited evidence it had not looked at.',
            $findings->needsSeniorReview => 'The investigation asked for a second opinion.',
            default => null,
        };
    }
}
