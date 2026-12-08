<?php

namespace App\Triage\Llm;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\RateLimitException;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Claude through the official PHP SDK.
 *
 * Every call goes through the beta Messages endpoint so Sonnet and Opus can
 * use server-side refusal fallbacks: security tickets describe attacks, and
 * a declined request should be rescued by another model, not lost.
 */
final class AnthropicLlmClient implements LlmClient
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        #[\SensitiveParameter] private readonly ?string $apiKey,
    ) {}

    public function isAvailable(): bool
    {
        return filled($this->apiKey);
    }

    public function send(LlmRequest $request): LlmResponse
    {
        if (! $this->isAvailable()) {
            throw new LlmException('No Anthropic API key is configured.', 'auth');
        }

        $client = new Client(
            apiKey: $this->apiKey,
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => $request->timeoutSeconds]),
                'maxRetries' => 2,
            ],
        );

        $outputConfig = array_filter([
            'effort' => $request->effort,
            'format' => $request->schema ? ['type' => 'json_schema', 'schema' => $request->schema] : null,
        ]);

        $withFallback = $this->supportsFallback($request->model);
        $started = hrtime(true);

        try {
            $message = $client->beta->messages->create(
                maxTokens: $request->maxTokens,
                messages: $request->messages,
                model: $request->model,
                // Stable system prompt first, cached; the ticket text lives in messages.
                system: [['type' => 'text', 'text' => $request->system, 'cacheControl' => ['type' => 'ephemeral']]],
                tools: $request->tools,
                outputConfig: $outputConfig ?: null,
                fallbacks: $withFallback ? 'default' : null,
                betas: $withFallback ? [self::FALLBACK_BETA] : null,
            );
        } catch (APITimeoutException $e) {
            throw new LlmException('The request timed out.', 'timeout', $e);
        } catch (RateLimitException $e) {
            throw new LlmException('Rate limited by the API.', 'rate_limit', $e);
        } catch (OverloadedException $e) {
            throw new LlmException('The API is overloaded.', 'overloaded', $e);
        } catch (AuthenticationException $e) {
            throw new LlmException('The API key was rejected.', 'auth', $e);
        } catch (BadRequestException $e) {
            throw new LlmException('Bad request: '.$e->getMessage(), 'bad_request', $e);
        } catch (APIStatusException $e) {
            throw new LlmException('API error: '.$e->getMessage(), 'api', $e);
        } catch (APIConnectionException $e) {
            throw new LlmException('Could not reach the API.', 'connection', $e);
        }

        $latencyMs = (int) round((hrtime(true) - $started) / 1_000_000);

        $blocks = [];
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $blocks[] = ['type' => 'text', 'text' => $block->text];
            } elseif ($block->type === 'tool_use') {
                $blocks[] = ['type' => 'tool_use', 'id' => $block->id, 'name' => $block->name, 'input' => $block->input];
            }
        }

        $usage = new Usage(
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadTokens: $message->usage->cacheReadInputTokens ?? 0,
            cacheWriteTokens: $message->usage->cacheCreationInputTokens ?? 0,
        );

        return new LlmResponse(
            blocks: $blocks,
            assistantContent: $message->content,
            stopReason: $message->stopReason,
            servedModel: $message->model,
            usage: $usage,
            latencyMs: $latencyMs,
        );
    }

    private function supportsFallback(string $model): bool
    {
        return str_starts_with($model, 'claude-sonnet-5-5') || str_starts_with($model, 'claude-opus-5-5');
    }
}
