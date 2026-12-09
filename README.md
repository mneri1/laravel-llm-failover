# laravel-llm-failover

An ordered LLM provider chain for Laravel. Ask once; the package tries your providers in order and returns the first complete answer.

It exists because free and cheap LLM tiers fail in a handful of predictable ways, and each one needs a different response:

| What happens | What the chain does |
| --- | --- |
| Provider overloaded (HTTP 5xx) | Waits, tries the same provider once more, then moves on |
| Quota spent (HTTP 429) | Moves on at once. Retrying a spent quota only adds wait time |
| Timeout or connection error | Moves on at once |
| Answer cut off (`MAX_TOKENS`, `length`, safety stop) | Moves on. Half an answer is treated as no answer |
| Answer split across several parts (Gemini) | Joins every part, skips thought parts |
| Every provider failed | Throws `AllProvidersFailed` with each reason, or returns your fallback text |

These rules come from running a public portfolio assistant on Gemini with Groq as the backup. Every row in that table was a real failure first.

## Install

```bash
composer require mneri1/laravel-llm-failover
```

Add keys to `.env`. A provider with no key is left out of the chain, so the order works with one key or several.

```dotenv
GEMINI_API_KEY=...
GROQ_API_KEY=...
```

## Use

```php
use Mneri\LlmFailover\Exceptions\AllProvidersFailed;
use Mneri\LlmFailover\Failover;

try {
    $reply = app(Failover::class)->chat(
        system: 'Answer in one sentence.',
        messages: [['role' => 'user', 'content' => 'What is Laravel?']],
    );

    $reply->text;          // "Laravel is a PHP web framework ..."
    $reply->provider;      // "gemini:gemini-2.5-flash" or "groq:openai/gpt-oss-120b"
    $reply->inputTokens;   // when the provider reports usage, else null
    $reply->outputTokens;
} catch (AllProvidersFailed $e) {
    report($e);            // $e->failures holds the last error per provider
    // show your own fallback here
}
```

`messages` is the conversation so far, oldest first, ending on a user turn. Roles are `user` and `assistant`.

When you would rather show a message than handle an exception:

```php
$text = app(Failover::class)->chatOr('The assistant is busy, try again in a minute.', $system, $messages);
```

To run one provider alone, for example to test it:

```php
app(Failover::class)->only('groq')->chat($system, $messages);
```

## Configure

```bash
php artisan vendor:publish --tag=llm-failover-config
```

`config/llm-failover.php` lists providers top to bottom. Built in drivers:

| Driver | Needs | Notes |
| --- | --- | --- |
| `gemini` | `key` | Default model `gemini-2.5-flash`. `thinking_budget` defaults to 0 so short answers are not spent on reasoning |
| `groq` | `key` | Default model `openai/gpt-oss-120b` |
| `openai` | `key`, `model` | Sends `max_completion_tokens` |
| `openai-compatible` | `key`, `model`, `base_url` | Any chat/completions API. Set `name` for the label and `token_parameter` if the host wants `max_tokens` |

Shared settings: `max_tokens` (400), `temperature` (0.3, `null` to leave it out), `timeout` in seconds (12), `retries` after a 5xx (1) and `retry_delay_ms` (1200). Any provider entry may override the first three.

Keep the timeout short. A stalled primary should hand over while the user is still waiting.

### Your own provider

Implement `Mneri\LlmFailover\Contracts\Provider` and throw `ProviderException` with the HTTP status as the code (0 when there is none). Put the class name or an instance in the `providers` list.

## Events

| Event | When |
| --- | --- |
| `ProviderFailed` | Every failed attempt: provider name, attempt number, exception |
| `ProviderAnswered` | The answer that was returned, with its token usage |

Neither event carries the prompt or the conversation, so both are safe to log.

```php
Event::listen(ProviderFailed::class, fn ($e) => Log::warning('LLM failed', [
    'provider' => $e->provider,
    'attempt' => $e->attempt,
    'status' => $e->exception->getCode(),
]));
```

## Testing your app

The drivers use Laravel's HTTP client, so `Http::fake()` works:

```php
Http::fake([
    'generativelanguage.googleapis.com/*' => Http::response('busy', 503),
    'api.groq.com/*' => Http::response([
        'choices' => [['message' => ['content' => 'From the backup.'], 'finish_reason' => 'stop']],
    ]),
]);
```

Retries pause through `Illuminate\Support\Sleep`, so `Sleep::fake()` keeps tests instant.

## Requirements

PHP 8.2+ with Laravel 12, or PHP 8.3+ with Laravel 13.

## License

MIT
