<?php

declare(strict_types=1);

namespace Mneri\LlmFailover;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Sleep;
use Mneri\LlmFailover\Contracts\Provider;
use Mneri\LlmFailover\Events\ProviderAnswered;
use Mneri\LlmFailover\Events\ProviderFailed;
use Mneri\LlmFailover\Exceptions\AllProvidersFailed;
use Mneri\LlmFailover\Exceptions\ProviderException;

/**
 * Tries each provider in order and returns the first complete answer.
 *
 * Per provider: an overloaded provider (5xx) gets up to $retries more tries after a short
 * pause; a spent quota (429), a timeout, an error or a cut off answer moves straight on to
 * the next provider. When every provider fails, AllProvidersFailed carries each reason.
 */
final class Failover
{
    /** @param list<Provider> $providers Primary first. */
    public function __construct(
        private readonly array $providers,
        private readonly int $retries = 1,
        private readonly int $retryDelayMs = 1200,
        private readonly ?Dispatcher $events = null,
    ) {
    }

    /**
     * @param list<array{role:string,content:string}> $messages Oldest first, ending on a user turn.
     *
     * @throws AllProvidersFailed
     */
    public function chat(string $system, array $messages): Reply
    {
        $failures = [];

        foreach ($this->providers as $provider) {
            for ($attempt = 1; ; $attempt++) {
                try {
                    $reply = $provider->chat($system, $messages);
                    $this->events?->dispatch(new ProviderAnswered($reply, $attempt));

                    return $reply;
                } catch (ProviderException $e) {
                    $failures[$provider->name()] = $e;
                    $this->events?->dispatch(new ProviderFailed($provider->name(), $attempt, $e));

                    if (! $e->isTransient() || $attempt > $this->retries) {
                        break;
                    }
                    Sleep::for($this->retryDelayMs)->milliseconds();
                }
            }
        }

        throw new AllProvidersFailed($failures);
    }

    /** Ask one question, return the fallback text instead of throwing when every provider fails. */
    public function chatOr(string $fallback, string $system, array $messages): string
    {
        try {
            return $this->chat($system, $messages)->text;
        } catch (AllProvidersFailed) {
            return $fallback;
        }
    }

    /**
     * A chain with only the named providers, in their original order. "groq" matches
     * "groq:any-model". Handy for testing one provider alone, such as an eval run.
     */
    public function only(string ...$names): self
    {
        $keep = array_values(array_filter($this->providers, function (Provider $p) use ($names) {
            foreach ($names as $name) {
                if ($p->name() === $name || str_starts_with($p->name(), $name . ':')) {
                    return true;
                }
            }

            return false;
        }));

        return new self($keep, $this->retries, $this->retryDelayMs, $this->events);
    }

    /** Provider names in failover order. @return list<string> */
    public function providers(): array
    {
        return array_map(fn (Provider $p) => $p->name(), $this->providers);
    }
}
