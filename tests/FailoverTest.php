<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mneri\LlmFailover\Events\ProviderAnswered;
use Mneri\LlmFailover\Events\ProviderFailed;
use Mneri\LlmFailover\Exceptions\AllProvidersFailed;
use Mneri\LlmFailover\Failover;

final class FailoverTest extends TestCase
{
    private function chain(): Failover
    {
        return $this->app->make(Failover::class);
    }

    public function test_the_primary_answers_with_token_usage(): void
    {
        Http::fake([self::GEMINI => self::gemini('Cagayan de Oro.')]);

        $reply = $this->chain()->chat('Be brief.', self::ask());

        $this->assertSame('Cagayan de Oro.', $reply->text);
        $this->assertSame('gemini:gemini-2.5-flash', $reply->provider);
        $this->assertSame([120, 30], [$reply->inputTokens, $reply->outputTokens]);
        Http::assertSentCount(1);
    }

    public function test_a_spent_quota_fails_over_without_a_retry(): void
    {
        Http::fake([
            self::GEMINI => Http::response(['error' => 'quota'], 429),
            self::GROQ => self::groq('Cagayan de Oro.'),
        ]);

        $reply = $this->chain()->chat('', self::ask());

        $this->assertSame('groq:openai/gpt-oss-120b', $reply->provider);
        $this->assertSame([140, 25], [$reply->inputTokens, $reply->outputTokens]);
        Http::assertSentCount(2);
    }

    public function test_an_overloaded_provider_gets_one_more_try_after_a_pause(): void
    {
        Sleep::fake();
        config(['llm-failover.retry_delay_ms' => 1200]);
        Http::fake([self::GEMINI => Http::sequence()->push('busy', 503)->pushResponse(self::gemini('Second try.'))]);

        $reply = $this->chain()->chat('', self::ask());

        $this->assertSame('Second try.', $reply->text);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
        Sleep::assertSequence([Sleep::for(1200)->milliseconds()]);
    }

    public function test_a_provider_still_overloaded_after_its_retry_hands_over(): void
    {
        Http::fake([
            self::GEMINI => Http::sequence()->push('busy', 503)->push('busy', 503)->push('unexpected third try', 200),
            self::GROQ => self::groq('From the backup.'),
        ]);

        $this->assertSame('From the backup.', $this->chain()->chat('', self::ask())->text);
        Http::assertSentCount(3);
    }

    public function test_zero_retries_fails_over_on_the_first_5xx(): void
    {
        config(['llm-failover.retries' => 0]);
        Http::fake([self::GEMINI => Http::response('busy', 503), self::GROQ => self::groq('Backup.')]);

        $this->assertSame('Backup.', $this->chain()->chat('', self::ask())->text);
        Http::assertSentCount(2);
    }

    public function test_a_timeout_fails_over_without_a_retry(): void
    {
        Http::fake([self::GEMINI => Http::failedConnection(), self::GROQ => self::groq('Backup.')]);

        $this->assertSame('Backup.', $this->chain()->chat('', self::ask())->text);
        Http::assertSentCount(2);
    }

    public function test_an_answer_split_across_parts_is_joined_and_thoughts_are_skipped(): void
    {
        Http::fake([self::GEMINI => self::gemini([['text' => 'planning...', 'thought' => true], 'I do ', 'not have that detail.'])]);

        $this->assertSame('I do not have that detail.', $this->chain()->chat('', self::ask())->text);
    }

    public function test_cut_off_answers_fail_over(): void
    {
        Http::fake([
            self::GEMINI => self::gemini('I do', 'MAX_TOKENS'),
            self::GROQ => self::groq('Half an ans', 'length'),
        ]);

        try {
            $this->chain()->chat('', self::ask());
            $this->fail('Expected AllProvidersFailed');
        } catch (AllProvidersFailed $e) {
            $this->assertSame(['gemini:gemini-2.5-flash', 'groq:openai/gpt-oss-120b'], array_keys($e->failures));
            $this->assertStringContainsString('stopped early (MAX_TOKENS)', $e->getMessage());
            $this->assertStringContainsString('stopped early (length)', $e->getMessage());
        }
    }

    public function test_an_empty_answer_fails_over(): void
    {
        Http::fake([
            self::GEMINI => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']]),
            self::GROQ => self::groq('Backup.'),
        ]);

        $this->assertSame('Backup.', $this->chain()->chat('', self::ask())->text);
    }

    public function test_chat_or_returns_the_fallback_when_every_provider_fails(): void
    {
        Http::fake([self::GEMINI => Http::response('', 500), self::GROQ => Http::response('', 401)]);

        $this->assertSame('Try again soon.', $this->chain()->chatOr('Try again soon.', '', self::ask()));
    }

    public function test_events_report_each_attempt_without_message_content(): void
    {
        Event::fake([ProviderFailed::class, ProviderAnswered::class]);
        Http::fake([
            self::GEMINI => Http::response('busy', 503),
            self::GROQ => self::groq('Backup.'),
        ]);

        $this->chain()->chat('secret system prompt', self::ask());

        Event::assertDispatchedTimes(ProviderFailed::class, 2);
        Event::assertDispatched(ProviderFailed::class, fn (ProviderFailed $e) => $e->attempt === 2 && $e->exception->getCode() === 503);
        Event::assertDispatched(ProviderAnswered::class, fn (ProviderAnswered $e) => $e->reply->provider === 'groq:openai/gpt-oss-120b' && $e->attempt === 1);
    }

    public function test_only_keeps_the_named_providers(): void
    {
        Http::fake([self::GROQ => self::groq('Groq alone.')]);

        $groq = $this->chain()->only('groq');

        $this->assertSame(['groq:openai/gpt-oss-120b'], $groq->providers());
        $this->assertSame('Groq alone.', $groq->chat('', self::ask())->text);
        $this->assertSame([], $this->chain()->only('nope')->providers());
    }

    public function test_an_empty_chain_says_so(): void
    {
        $this->expectException(AllProvidersFailed::class);
        $this->expectExceptionMessage('No LLM providers are configured.');

        (new Failover([]))->chat('', self::ask());
    }
}
