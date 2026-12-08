<?php

namespace App\Triage\Llm;

final class LlmResponse
{
    /**
     * @param  list<array{type: string, text?: string, id?: string, name?: string, input?: array<string, mixed>}>  $blocks
     *                                                                                                                      normalised text and tool_use blocks
     * @param  array<int, mixed>  $assistantContent  content to append to the conversation as-is (keeps thinking blocks intact)
     */
    public function __construct(
        public readonly array $blocks,
        public readonly array $assistantContent,
        public readonly ?string $stopReason,
        public readonly string $servedModel,
        public readonly Usage $usage,
        public readonly int $latencyMs,
    ) {}

    public function text(): string
    {
        $parts = [];
        foreach ($this->blocks as $block) {
            if ($block['type'] === 'text') {
                $parts[] = $block['text'] ?? '';
            }
        }

        return trim(implode("\n", $parts));
    }

    /** @return list<array{type: string, id: string, name: string, input: array<string, mixed>}> */
    public function toolUses(): array
    {
        return array_values(array_filter($this->blocks, fn ($b) => $b['type'] === 'tool_use'));
    }
}
