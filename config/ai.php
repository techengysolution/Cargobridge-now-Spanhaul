<?php

return [
    // Master switch — when false, AI features fall back to heuristics.
    // Set AI_ENABLED=true in .env to enable LLM calls.
    'enabled' => env('AI_ENABLED', false),

    // Provider: gemini is primary, supports text + vision
    'provider' => env('AI_PROVIDER', 'gemini'),

    // API key is optional — heuristics work without it.
    'api_key' => env('AI_API_KEY'),

    // Model for parsing (when enabled). Measured on the live host, 2026-09-25:
    // gemini-3.5-flash opens a connection and never answers (curl timeout after
    // 20s), while gemini-3.5-flash-lite replies in ~0.6s and gemini-3.1-flash-lite
    // in ~3.8s. The controller tries the configured model first and then the
    // fast ones, and answers from the customer's records if none of them reply.
    'model' => env('AI_MODEL', 'gemini-3.5-flash-lite'),
];
