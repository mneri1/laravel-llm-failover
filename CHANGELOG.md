# Changelog

## 0.1.0 (unreleased)

- Ordered provider chain with one retry on 5xx and immediate failover on 429, timeouts, empty and cut off answers.
- Drivers: Gemini, Groq, OpenAI, any OpenAI compatible API.
- Token usage on every reply; `ProviderFailed` and `ProviderAnswered` events.
- `chatOr()` fallback text and `only()` single provider chains.
