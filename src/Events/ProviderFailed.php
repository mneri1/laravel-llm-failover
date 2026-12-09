<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Events;

use Mneri\LlmFailover\Exceptions\ProviderException;

/** One attempt on one provider failed. Carries no message content, so it is safe to log. */
final class ProviderFailed
{
    public function __construct(
        public readonly string $provider,
        public readonly int $attempt,
        public readonly ProviderException $exception,
    ) {
    }
}
