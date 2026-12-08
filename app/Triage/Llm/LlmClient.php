<?php

namespace App\Triage\Llm;

interface LlmClient
{
    /**
     * Send one request. Implementations must not retry on invalid output:
     * deciding what to do about a bad answer is the caller's job.
     *
     * @throws LlmException on transport, API or timeout errors
     */
    public function send(LlmRequest $request): LlmResponse;

    /** False when there are no credentials, so the pipeline can fall back to rules. */
    public function isAvailable(): bool;
}
