<?php

declare(strict_types=1);

namespace Mneri\LlmFailover\Providers;

use Illuminate\Http\Client\PendingRequest;
use Mneri\LlmFailover\Reply;

/** Google Gemini through the generateContent REST endpoint. */
final class Gemini extends HttpProvider
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /**
     * @param int|null $thinkingBudget Tokens the model may spend reasoning before it answers.
     *                                 2.5 Flash spends the output budget thinking unless told
     *                                 otherwise and can stop with no text, so short answers want 0.
     *                                 Null leaves the model default.
     */
    public function __construct(
        string $apiKey,
        string $model = 'gemini-2.5-flash',
        int $maxTokens = 400,
        ?float $temperature = 0.3,
        int $timeout = 12,
        private readonly ?int $thinkingBudget = 0,
    ) {
        parent::__construct($apiKey, $model, $maxTokens, $temperature, $timeout);
    }

    protected function label(): string
    {
        return 'gemini';
    }

    public function chat(string $system, array $messages): Reply
    {
        $body = [
            'contents' => array_map(fn (array $m) => [
                'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $m['content']]],
            ], $messages),
            'generationConfig' => array_filter([
                'maxOutputTokens' => $this->maxTokens,
                'temperature' => $this->temperature,
                'thinkingConfig' => $this->thinkingBudget === null ? null : ['thinkingBudget' => $this->thinkingBudget],
            ], fn ($v) => $v !== null),
        ];
        if ($system !== '') {
            $body['system_instruction'] = ['parts' => [['text' => $system]]];
        }

        $res = $this->post(
            self::ENDPOINT . rawurlencode($this->model) . ':generateContent',
            $body,
            fn (PendingRequest $r) => $r->withHeaders(['x-goog-api-key' => $this->apiKey]),
        );

        // One answer can arrive split across several parts. Reading only the first part
        // ships a reply cut off mid sentence, so join every text part and skip thoughts.
        $parts = $res->json('candidates.0.content.parts');
        $text = is_array($parts) ? implode('', array_map(
            fn ($p) => is_array($p) && is_string($p['text'] ?? null) && empty($p['thought']) ? $p['text'] : '',
            $parts,
        )) : '';

        if (trim($text) === '') {
            throw $this->fail('returned no text (' . ($res->json('promptFeedback.blockReason') ?? $res->json('candidates.0.finishReason') ?? 'empty') . ')');
        }

        // Any finish but STOP (MAX_TOKENS, SAFETY, RECITATION...) is a partial answer.
        $finish = $res->json('candidates.0.finishReason');
        if (is_string($finish) && $finish !== 'STOP') {
            throw $this->fail("stopped early ({$finish})");
        }

        [$in, $out] = self::tokens($res->json('usageMetadata.promptTokenCount'), $res->json('usageMetadata.candidatesTokenCount'));

        return new Reply(trim($text), $this->name(), $in, $out);
    }
}
