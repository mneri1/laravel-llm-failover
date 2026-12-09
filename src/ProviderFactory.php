<?php

declare(strict_types=1);

namespace Mneri\LlmFailover;

use InvalidArgumentException;
use Mneri\LlmFailover\Contracts\Provider;
use Mneri\LlmFailover\Providers\Gemini;
use Mneri\LlmFailover\Providers\OpenAiCompatible;

/** Builds providers from the config/llm-failover.php entries. */
final class ProviderFactory
{
    /**
     * Entries without a key are skipped, so a provider joins the chain the moment its key is
     * set. A class name string or a Provider instance is accepted for custom providers.
     *
     * @param list<array<string,mixed>|class-string<Provider>|Provider> $entries
     * @param array<string,mixed> $defaults max_tokens, temperature, timeout
     *
     * @return list<Provider>
     */
    public static function makeAll(array $entries, array $defaults = []): array
    {
        $providers = [];
        foreach ($entries as $entry) {
            if ($entry instanceof Provider || is_string($entry)) {
                $providers[] = is_string($entry) ? app($entry) : $entry;
                continue;
            }
            if ((string) ($entry['key'] ?? '') === '') {
                continue;
            }
            $providers[] = self::make($entry + $defaults);
        }

        return $providers;
    }

    /** @param array<string,mixed> $c One provider entry merged with the shared defaults. */
    public static function make(array $c): Provider
    {
        $key = (string) $c['key'];
        $tokens = (int) ($c['max_tokens'] ?? 400);
        $temp = array_key_exists('temperature', $c) ? ($c['temperature'] === null ? null : (float) $c['temperature']) : 0.3;
        $timeout = (int) ($c['timeout'] ?? 12);

        return match ($c['driver'] ?? null) {
            'gemini' => new Gemini($key, $c['model'] ?? 'gemini-2.5-flash', $tokens, $temp, $timeout,
                array_key_exists('thinking_budget', $c) ? $c['thinking_budget'] : 0),
            'groq' => OpenAiCompatible::groq($key, $c['model'] ?? 'openai/gpt-oss-120b', $tokens, $temp, $timeout),
            'openai' => OpenAiCompatible::openai($key, self::need($c, 'model'), $tokens, $temp, $timeout),
            'openai-compatible' => new OpenAiCompatible(
                $key,
                self::need($c, 'model'),
                self::need($c, 'base_url'),
                $c['name'] ?? 'openai-compatible',
                $tokens,
                $temp,
                $timeout,
                $c['token_parameter'] ?? 'max_completion_tokens',
            ),
            default => throw new InvalidArgumentException('Unknown LLM driver "' . ($c['driver'] ?? '') . '". Use gemini, groq, openai or openai-compatible.'),
        };
    }

    private static function need(array $c, string $field): string
    {
        return (string) ($c[$field] ?? '') !== ''
            ? (string) $c[$field]
            : throw new InvalidArgumentException("The {$c['driver']} driver needs \"{$field}\".");
    }
}
