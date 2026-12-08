<?php

namespace App\Triage\Llm;

use RuntimeException;

class LlmException extends RuntimeException
{
    /** @param string $kind timeout, rate_limit, overloaded, auth, bad_request, connection, refusal or api */
    public function __construct(string $message, public readonly string $kind = 'api', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
