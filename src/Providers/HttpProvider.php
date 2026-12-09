<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Providers;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Mneri\LlmFailover\Contracts\Provider;
use Mneri\LlmFailover\Exceptions\ProviderException;

/** Shared transport for JSON over HTTP providers: key check, timeout, status mapping. */
abstract class HttpProvider implements Provider
{
    public function __construct(
        protected readonly string $apiKey,
        protected readonly string $model,
        protected readonly int $maxTokens = 400,
        protected readonly ?float $temperature = 0.3,
        protected readonly int $timeout = 12,
    ) {
    }

    /** Short provider label, e.g. "gemini". */
    abstract protected function label(): string;

    public function name(): string
    {
        return $this->label() . ':' . $this->model;
    }

    /**
     * POST the body and return the response, or throw a ProviderException whose code is the
     * HTTP status (0 when no response came back), so the chain can decide: retry or fail over.
     *
     * @param callable(PendingRequest):PendingRequest $auth Adds the provider's auth header.
     */
    protected function post(string $url, array $body, callable $auth): Response
    {
        if ($this->apiKey === '') {
            throw $this->fail('API key missing');
        }

        try {
            $res = $auth(Http::timeout($this->timeout)->acceptJson())->post($url, $body);
        } catch (ConnectionException|TransferException $e) {
            throw $this->fail('request failed: ' . $e->getMessage(), 0, $e);
        }

        if ($res->status() >= 400) {
            // Keep the provider's own words (often the reason for a 400) but cap them for logs.
            throw $this->fail("HTTP {$res->status()}: " . mb_substr($res->body(), 0, 300), $res->status());
        }

        return $res;
    }

    protected function fail(string $message, int $code = 0, ?\Throwable $previous = null): ProviderException
    {
        return new ProviderException("{$this->name()} {$message}", $code, $previous);
    }

    /** @return array{0:?int,1:?int} Input and output tokens, or nulls when not both reported. */
    protected static function tokens(mixed $in, mixed $out): array
    {
        return is_int($in) && is_int($out) ? [$in, $out] : [null, null];
    }
}
