<?php

namespace App\Triage\Review;

final class Review
{
    public const VERDICTS = ['agree', 'revise', 'insufficient_evidence'];

    /** @param list<string> $steps */
    public function __construct(
        public readonly string $verdict,
        public readonly string $likelyCause,
        public readonly array $steps,
        public readonly float $confidence,
        public readonly string $priority,
        public readonly string $noteForEngineer,
        public readonly string $model,
    ) {}

    public function toArray(): array
    {
        return [
            'verdict' => $this->verdict,
            'likely_cause' => $this->likelyCause,
            'steps' => $this->steps,
            'confidence' => $this->confidence,
            'priority' => $this->priority,
            'note_for_engineer' => $this->noteForEngineer,
            'model' => $this->model,
        ];
    }
}
