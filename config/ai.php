<?php

return [
    // Master switch — when false, AI features fall back to heuristics.
    // Set AI_ENABLED=true in .env to enable LLM calls.
    'enabled' => env('AI_ENABLED', false),

    // Provider: gemini is primary, supports text + vision
    'provider' => env('AI_PROVIDER', 'gemini'),

    // API key is optional — heuristics work without it.
    'api_key' => env('AI_API_KEY'),

    // Model for parsing (when enabled) — gemini-3.5-flash is stable as of Sep 2026
    // Fallback list tried in code if primary fails: 3.6, 3-flash-preview, flash-latest
    'model' => env('AI_MODEL', 'gemini-3.5-flash'),
];
