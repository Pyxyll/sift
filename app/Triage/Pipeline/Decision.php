<?php

namespace App\Triage\Pipeline;

use App\Triage\Classification\Classification;
use App\Triage\Investigation\Findings;
use App\Triage\Review\Review;

/** Everything the pipeline decided, handed to code to act on. */
final class Decision
{
    /**
     * @param  list<array{key: string, similarity: float}>  $candidates
     * @param  list<string>  $needsHuman  reasons a person should look
     */
    public function __construct(
        public readonly Classification $classification,
        public readonly array $candidates,
        public readonly int $tier,
        public readonly ?Findings $findings = null,
        public readonly ?Review $review = null,
        public readonly array $needsHuman = [],
        public readonly ?string $priorityChangedBy = null,
        public readonly ?string $priorityBefore = null,
    ) {}
}
