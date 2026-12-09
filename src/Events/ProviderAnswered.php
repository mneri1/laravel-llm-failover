<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Events;

use Mneri\LlmFailover\Reply;

/** A provider returned a complete answer. Useful for tracking token spend per provider. */
final class ProviderAnswered
{
    public function __construct(
        public readonly Reply $reply,
        public readonly int $attempt,
    ) {
    }
}
