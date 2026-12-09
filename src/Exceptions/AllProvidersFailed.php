<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Exceptions;

use RuntimeException;

/** Every provider in the chain failed. Catch it to show your own fallback message. */
final class AllProvidersFailed extends RuntimeException
{
    /** @param array<string,ProviderException> $failures Last failure per provider name, in chain order. */
    public function __construct(public readonly array $failures)
    {
        parent::__construct($failures === []
            ? 'No LLM providers are configured.'
            : 'Every LLM provider failed: ' . implode('; ', array_map(
                fn (string $name, ProviderException $e) => "{$name}: {$e->getMessage()}",
                array_keys($failures),
                $failures,
            )));
    }
}
