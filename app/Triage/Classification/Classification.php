<?php

namespace App\Triage\Classification;

/** The first-tier decision about a ticket, from Haiku or from the rules. */
final class Classification
{
    /** @param list<string> $reasons */
    public function __construct(
        public readonly string $category,
        public readonly string $component,
        public readonly string $priority,
        public readonly string $summary,
        public readonly float $confidence,
        public readonly ?string $duplicateOf,
        public readonly float $duplicateConfidence,
        public readonly bool $needsInvestigation,
        public readonly array $reasons,
        public readonly string $source,
    ) {}

    /** @param array<string, mixed> $data validated model output */
    public static function fromModel(array $data, string $source): self
    {
        return new self(
            category: $data['category'],
            component: $data['component'],
            priority: $data['priority'],
            summary: trim($data['summary']),
            confidence: (float) $data['confidence'],
            duplicateOf: $data['duplicate_of'] ?: null,
            duplicateConfidence: (float) $data['duplicate_confidence'],
            needsInvestigation: (bool) $data['needs_investigation'],
            reasons: array_values(array_slice($data['reasons'], 0, 3)),
            source: $source,
        );
    }

    public function withPriority(string $priority): self
    {
        return new self($this->category, $this->component, $priority, $this->summary, $this->confidence,
            $this->duplicateOf, $this->duplicateConfidence, $this->needsInvestigation, $this->reasons, $this->source);
    }

    public function toArray(): array
    {
        return [
            'category' => $this->category,
            'component' => $this->component,
            'priority' => $this->priority,
            'summary' => $this->summary,
            'confidence' => $this->confidence,
            'duplicate_of' => $this->duplicateOf,
            'duplicate_confidence' => $this->duplicateConfidence,
            'needs_investigation' => $this->needsInvestigation,
            'reasons' => $this->reasons,
            'source' => $this->source,
        ];
    }
}
