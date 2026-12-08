<?php

namespace App\Triage\Llm;

final class LlmRequest
{
    /**
     * @param  list<array<string, mixed>>  $messages  SDK-shaped messages (camelCase keys)
     * @param  list<array<string, mixed>>|null  $tools  tool definitions
     * @param  array<string, mixed>|null  $schema  JSON schema for structured output
     */
    public function __construct(
        public readonly string $model,
        public readonly string $system,
        public readonly array $messages,
        public readonly int $maxTokens = 4000,
        public readonly ?array $tools = null,
        public readonly ?array $schema = null,
        public readonly ?string $effort = null,
        public readonly int $timeoutSeconds = 60,
    ) {}
}
