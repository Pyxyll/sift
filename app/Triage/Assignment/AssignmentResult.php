<?php

namespace App\Triage\Assignment;

final class AssignmentResult
{
    /** @param list<array<string, mixed>> $candidates every engineer with their score breakdown */
    public function __construct(
        public readonly ?int $assigneeId,
        public readonly ?int $reviewerId,
        public readonly array $candidates,
        public readonly string $rationale,
        public readonly ?string $flag,
    ) {}

    public function toArray(): array
    {
        return [
            'assignee_id' => $this->assigneeId,
            'reviewer_id' => $this->reviewerId,
            'rationale' => $this->rationale,
            'flag' => $this->flag,
            'candidates' => $this->candidates,
        ];
    }
}
