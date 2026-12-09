<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Exceptions;

use RuntimeException;

/**
 * One provider call failed. The code is the HTTP status when the provider answered
 * with one, otherwise 0 (connection error, timeout, empty or partial answer).
 */
final class ProviderException extends RuntimeException
{
    /**
     * A 5xx means the provider is overloaded or briefly down, so the same call is worth
     * another try. A 429 is a spent quota: retrying only burns time, so fail over instead.
     */
    public function isTransient(): bool
    {
        return $this->getCode() >= 500 && $this->getCode() < 600;
    }
}
