<?php

namespace App\Triage\Redaction;

final class RedactionResult
{
    /** @param array<string, int> $counts how many distinct values of each type were replaced */
    public function __construct(
        public readonly string $text,
        public readonly array $counts,
    ) {}

    public function total(): int
    {
        return array_sum($this->counts);
    }
}
