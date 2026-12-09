<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Contracts;

use Mneri\LlmFailover\Exceptions\ProviderException;
use Mneri\LlmFailover\Reply;

/** One LLM provider. Implementations map the neutral message list to their own API. */
interface Provider
{
    /** Stable label used in replies, events and logs, e.g. "gemini:gemini-2.5-flash". */
    public function name(): string;

    /**
     * @param list<array{role:string,content:string}> $messages Oldest first, ending on a user turn.
     *                                                           Roles are "user" or "assistant".
     *
     * @throws ProviderException On any transport error, error status, empty or partial answer.
     */
    public function chat(string $system, array $messages): Reply;
}
