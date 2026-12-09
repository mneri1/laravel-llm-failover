<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Tests;

use Illuminate\Support\Facades\Http;
use Mneri\LlmFailover\LlmFailoverServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected const GEMINI = 'generativelanguage.googleapis.com/*';
    protected const GROQ = 'api.groq.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [LlmFailoverServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('llm-failover.providers.0.key', 'test-gemini-key');
        $app['config']->set('llm-failover.providers.1.key', 'test-groq-key');
        $app['config']->set('llm-failover.retry_delay_ms', 0);
    }

    /** A finished Gemini answer; pass several strings to split it across parts. */
    protected static function gemini(string|array $text, string $finish = 'STOP', int $status = 200): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'candidates' => [[
                'content' => ['parts' => array_map(fn ($t) => is_array($t) ? $t : ['text' => $t], (array) $text)],
                'finishReason' => $finish,
            ]],
            'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 30],
        ], $status);
    }

    protected static function groq(string $text, string $finish = 'stop'): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'choices' => [['message' => ['content' => $text], 'finish_reason' => $finish]],
            'usage' => ['prompt_tokens' => 140, 'completion_tokens' => 25],
        ]);
    }

    protected static function ask(): array
    {
        return [['role' => 'user', 'content' => 'Where is the office?']];
    }
}
