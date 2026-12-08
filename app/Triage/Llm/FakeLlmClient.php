<?php

namespace App\Triage\Llm;

use Closure;
use RuntimeException;

/**
 * A scripted stand-in for Claude, used by the tests and by the demo when no
 * API key is set. Each queued item is an LlmResponse, an LlmException to
 * throw, or a closure that receives the request and returns either.
 */
final class FakeLlmClient implements LlmClient
{
    /** @var list<LlmResponse|LlmException|Closure> */
    private array $queue = [];

    /** @var list<LlmRequest> */
    public array $requests = [];

    public function __construct(private readonly bool $available = true) {}

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function push(LlmResponse|LlmException|Closure ...$items): self
    {
        array_push($this->queue, ...$items);

        return $this;
    }

    public function send(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? throw new RuntimeException('FakeLlmClient has no response queued for '.$request->model);

        if ($next instanceof Closure) {
            $next = $next($request);
        }
        if ($next instanceof LlmException) {
            throw $next;
        }

        return $next;
    }

    public function remaining(): int
    {
        return count($this->queue);
    }

    /** Everything sent to the model, flattened to text. Used to prove personal data never leaves. */
    public function everythingSent(): string
    {
        return implode("\n", array_map(
            fn (LlmRequest $r) => $r->system."\n".json_encode($r->messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $this->requests,
        ));
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, string $model = 'claude-haiku-5-5', ?Usage $usage = null): LlmResponse
    {
        return self::text(json_encode($data), $model, $usage);
    }

    public static function text(string $text, string $model = 'claude-haiku-5-5', ?Usage $usage = null): LlmResponse
    {
        $block = ['type' => 'text', 'text' => $text];

        return new LlmResponse([$block], [$block], 'end_turn', $model, $usage ?? new Usage(900, 120), 420);
    }

    /** @param array<string, mixed> $input */
    public static function toolCall(string $name, array $input, string $model = 'claude-sonnet-5-5', ?Usage $usage = null, ?string $id = null): LlmResponse
    {
        $block = ['type' => 'tool_use', 'id' => $id ?? 'toolu_'.bin2hex(random_bytes(6)), 'name' => $name, 'input' => $input];

        return new LlmResponse([$block], [$block], 'tool_use', $model, $usage ?? new Usage(2400, 180), 900);
    }

    public static function refusal(string $model = 'claude-sonnet-5-5'): LlmResponse
    {
        return new LlmResponse([], [], 'refusal', $model, new Usage(800, 0), 300);
    }
}
