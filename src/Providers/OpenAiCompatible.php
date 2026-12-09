<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Providers;

use Illuminate\Http\Client\PendingRequest;
use Mneri\LlmFailover\Reply;

/**
 * Any provider that speaks the OpenAI chat/completions format: Groq, OpenAI,
 * OpenRouter, Together, a local server and so on. Only the base URL differs.
 */
final class OpenAiCompatible extends HttpProvider
{
    /**
     * @param string $tokenParameter Name of the output cap field. OpenAI wants
     *                               "max_completion_tokens"; some hosts only know "max_tokens".
     */
    public function __construct(
        string $apiKey,
        string $model,
        private readonly string $baseUrl,
        private readonly string $label = 'openai',
        int $maxTokens = 400,
        ?float $temperature = 0.3,
        int $timeout = 12,
        private readonly string $tokenParameter = 'max_completion_tokens',
    ) {
        parent::__construct($apiKey, $model, $maxTokens, $temperature, $timeout);
    }

    public static function groq(string $apiKey, string $model = 'openai/gpt-oss-120b', int $maxTokens = 400, ?float $temperature = 0.3, int $timeout = 12): self
    {
        return new self($apiKey, $model, 'https://api.groq.com/openai/v1', 'groq', $maxTokens, $temperature, $timeout, 'max_tokens');
    }

    public static function openai(string $apiKey, string $model, int $maxTokens = 400, ?float $temperature = 0.3, int $timeout = 12): self
    {
        return new self($apiKey, $model, 'https://api.openai.com/v1', 'openai', $maxTokens, $temperature, $timeout);
    }

    protected function label(): string
    {
        return $this->label;
    }

    public function chat(string $system, array $messages): Reply
    {
        $turns = array_map(fn (array $m) => [
            'role' => $m['role'] === 'assistant' ? 'assistant' : 'user',
            'content' => $m['content'],
        ], $messages);
        if ($system !== '') {
            array_unshift($turns, ['role' => 'system', 'content' => $system]);
        }

        $body = array_filter([
            'model' => $this->model,
            'messages' => $turns,
            $this->tokenParameter => $this->maxTokens,
            'temperature' => $this->temperature,
        ], fn ($v) => $v !== null);

        $res = $this->post(
            rtrim($this->baseUrl, '/') . '/chat/completions',
            $body,
            fn (PendingRequest $r) => $r->withToken($this->apiKey),
        );

        $text = $res->json('choices.0.message.content');
        if (! is_string($text) || trim($text) === '') {
            throw $this->fail('returned no text (' . ($res->json('choices.0.finish_reason') ?? 'empty') . ')');
        }

        // "length" or "content_filter" means the answer was cut off.
        $finish = $res->json('choices.0.finish_reason');
        if (is_string($finish) && $finish !== 'stop') {
            throw $this->fail("stopped early ({$finish})");
        }

        [$in, $out] = self::tokens($res->json('usage.prompt_tokens'), $res->json('usage.completion_tokens'));

        return new Reply(trim($text), $this->name(), $in, $out);
    }
}
