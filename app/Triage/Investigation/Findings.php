<?php

namespace App\Triage\Investigation;

/** What the investigation concluded, or why it stopped without a conclusion. */
final class Findings
{
    public const SUBMITTED = 'submitted';

    /**
     * @param  list<array{source: string, ref: string, note: string}>  $evidence  only evidence that matched something the tools returned
     * @param  list<string>  $steps
     * @param  string  $status  submitted, turn_limit, token_limit, time_limit, budget, refused, error or no_findings
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $likelyCause = null,
        public readonly array $evidence = [],
        public readonly array $steps = [],
        public readonly float $confidence = 0.0,
        public readonly bool $needsSeniorReview = false,
        public readonly int $unsupportedEvidence = 0,
        public readonly int $turns = 0,
        public readonly ?string $note = null,
    ) {}

    public function submitted(): bool
    {
        return $this->status === self::SUBMITTED;
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'likely_cause' => $this->likelyCause,
            'evidence' => $this->evidence,
            'steps' => $this->steps,
            'confidence' => $this->confidence,
            'needs_senior_review' => $this->needsSeniorReview,
            'unsupported_evidence' => $this->unsupportedEvidence,
            'turns' => $this->turns,
            'note' => $this->note,
        ];
    }
}
