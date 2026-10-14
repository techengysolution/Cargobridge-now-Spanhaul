<?php

return [
    // Master switch — when false, AI features fall back to heuristics.
    // Set AI_ENABLED=true in .env to enable LLM calls.
    'enabled' => env('AI_ENABLED', false),

    // Provider: gemini is primary, supports text + vision
    'provider' => env('AI_PROVIDER', 'gemini'),

    // API key is optional — heuristics work without it.
    'api_key' => env('AI_API_KEY'),

    // Model for parsing (when enabled). The intended model is gemini-3.5-flash.
    // Measured on the live host on 2026-10-14: gemini-3.5-flash returned 503
    // UNAVAILABLE (high demand) and 429 on repeated probes, while gemini-3.5-flash-lite
    // answered in about 0.6-0.8 s. The photo reader retries flash up to three times on
    // 503/429 with short waits, then tries the fast models. The model that answered is
    // returned as "model" in the response, so the answering model is always visible.
    'model' => env('AI_MODEL', 'gemini-3.5-flash'),
];
