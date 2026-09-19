<?php

return [
    // Master switch — when false, AI features fall back to heuristics.
    // Set AI_ENABLED=true in .env to enable future LLM Vision calls.
    'enabled' => env('AI_ENABLED', false),

    // Provider for future LLM integration (openai, anthropic, etc.)
    'provider' => env('AI_PROVIDER', 'openai'),

    // API key is optional — heuristics work without it.
    'api_key' => env('AI_API_KEY'),

    // Model for parsing (when enabled)
    'model' => env('AI_MODEL', 'gpt-4o-mini'),
];
