<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Mneri\LlmFailover\Exceptions\ProviderException;
use Mneri\LlmFailover\Failover;
use Mneri\LlmFailover\ProviderFactory;
use Mneri\LlmFailover\Providers\Gemini;
use Mneri\LlmFailover\Providers\OpenAiCompatible;

final class ProvidersTest extends TestCase
{
    private const HISTORY = [
        ['role' => 'user', 'content' => 'Hi'],
        ['role' => 'assistant', 'content' => 'Hello.'],
        ['role' => 'user', 'content' => 'Where is the office?'],
    ];

    public function test_gemini_request_shape(): void
    {
        Http::fake([self::GEMINI => self::gemini('ok')]);

        (new Gemini('k', 'gemini-2.5-flash', 200, 0.2))->chat('Be brief.', self::HISTORY);

        Http::assertSent(function (Request $r) {
            return str_ends_with($r->url(), '/models/gemini-2.5-flash:generateContent')
                && $r->header('x-goog-api-key') === ['k']
                && $r['system_instruction'] === ['parts' => [['text' => 'Be brief.']]]
                && array_column($r['contents'], 'role') === ['user', 'model', 'user']
                && $r['generationConfig'] === ['maxOutputTokens' => 200, 'temperature' => 0.2, 'thinkingConfig' => ['thinkingBudget' => 0]];
        });
    }

    public function test_gemini_leaves_out_what_is_not_set(): void
    {
        Http::fake([self::GEMINI => self::gemini('ok')]);

        (new Gemini('k', temperature: null, thinkingBudget: null))->chat('', self::HISTORY);

        Http::assertSent(fn (Request $r) => ! isset($r['system_instruction']) && $r['generationConfig'] === ['maxOutputTokens' => 400]);
    }

    public function test_openai_compatible_request_shape(): void
    {
        Http::fake(['openrouter.example/*' => self::groq('ok')]);

        $reply = (new OpenAiCompatible('k', 'some/model', 'https://openrouter.example/api/v1/', 'openrouter', 300, null))->chat('Be brief.', self::HISTORY);

        $this->assertSame('openrouter:some/model', $reply->provider);
        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://openrouter.example/api/v1/chat/completions'
                && $r->header('Authorization') === ['Bearer k']
                && array_column($r['messages'], 'role') === ['system', 'user', 'assistant', 'user']
                && $r['max_completion_tokens'] === 300
                && ! isset($r['temperature']);
        });
    }

    public function test_groq_preset_uses_max_tokens(): void
    {
        Http::fake([self::GROQ => self::groq('ok')]);

        OpenAiCompatible::groq('k')->chat('', self::HISTORY);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.groq.com/openai/v1/chat/completions'
            && $r['max_tokens'] === 400 && ! isset($r['max_completion_tokens']) && $r['messages'][0]['role'] === 'user');
    }

    public function test_a_missing_key_fails_without_a_request(): void
    {
        Http::fake();

        try {
            (new Gemini(''))->chat('', self::HISTORY);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame('gemini:gemini-2.5-flash API key missing', $e->getMessage());
            $this->assertFalse($e->isTransient());
        }
        Http::assertNothingSent();
    }

    public function test_status_codes_decide_retry(): void
    {
        $this->assertTrue((new ProviderException('', 503))->isTransient());
        $this->assertFalse((new ProviderException('', 429))->isTransient());
        $this->assertFalse((new ProviderException('', 0))->isTransient());
    }

    public function test_config_skips_providers_without_a_key(): void
    {
        config(['llm-failover.providers.0.key' => '']);
        $this->app->forgetInstance(Failover::class);

        $this->assertSame(['groq:openai/gpt-oss-120b'], $this->app->make(Failover::class)->providers());
    }

    public function test_factory_builds_every_driver_and_accepts_instances(): void
    {
        $custom = new Gemini('k', 'gemini-custom');
        $providers = ProviderFactory::makeAll([
            ['driver' => 'openai', 'key' => 'k', 'model' => 'm1'],
            ['driver' => 'openai-compatible', 'name' => 'local', 'base_url' => 'http://localhost:8080/v1', 'key' => 'k', 'model' => 'm2'],
            $custom,
        ], ['max_tokens' => 100]);

        $this->assertSame(['openai:m1', 'local:m2', 'gemini:gemini-custom'], array_map(fn ($p) => $p->name(), $providers));
    }

    public function test_factory_rejects_bad_entries(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('needs "base_url"');

        ProviderFactory::make(['driver' => 'openai-compatible', 'key' => 'k', 'model' => 'm']);
    }

    public function test_factory_rejects_an_unknown_driver(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProviderFactory::make(['driver' => 'nope', 'key' => 'k']);
    }
}
