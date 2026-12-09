<?php

declare(strict_types=1);

namespace Mneri\LlmFailover;

/** A complete answer from one provider, with token usage when the provider reported it. */
final class Reply
{
    public function __construct(
        public readonly string $text,
        public readonly string $provider,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
    ) {
    }
}
