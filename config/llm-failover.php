<?php

/*
 * Providers are tried top to bottom. An entry with an empty key is skipped, so a
 * provider joins the chain as soon as its key is set in .env.
 *
 * Drivers: gemini, groq, openai, openai-compatible (needs base_url, optional name
 * and token_parameter). Any entry may override max_tokens, temperature and timeout.
 */

return [
    'providers' => [
        [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY', ''),
            'model' => env('LLM_GEMINI_MODEL', 'gemini-2.5-flash'),
            // 2.5 Flash spends the output budget reasoning unless told otherwise; 0 suits
            // short answers. Null keeps the model default.
            'thinking_budget' => 0,
        ],
        [
            'driver' => 'groq',
            'key' => env('GROQ_API_KEY', ''),
            'model' => env('LLM_GROQ_MODEL', 'openai/gpt-oss-120b'),
        ],
        // [
        //     'driver' => 'openai',
        //     'key' => env('OPENAI_API_KEY', ''),
        //     'model' => 'your-model-id',
        // ],
        // [
        //     'driver' => 'openai-compatible',
        //     'name' => 'openrouter',
        //     'base_url' => 'https://openrouter.ai/api/v1',
        //     'key' => env('OPENROUTER_API_KEY', ''),
        //     'model' => 'your-model-id',
        //     'token_parameter' => 'max_tokens',
        // ],
    ],

    // Shared defaults for every provider.
    'max_tokens' => (int) env('LLM_MAX_TOKENS', 400),
    'temperature' => 0.3,
    // Seconds per call. Keep it short: a stalled primary should hand over while the user still waits.
    'timeout' => (int) env('LLM_TIMEOUT', 12),

    // Extra tries on the SAME provider after a 5xx (overloaded). Quota (429), timeouts and
    // cut off answers never retry; they move to the next provider at once.
    'retries' => 1,
    'retry_delay_ms' => 1200,
];
