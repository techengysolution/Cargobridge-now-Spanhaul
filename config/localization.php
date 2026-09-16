<?php

return [
    /*
     * Locales the interface can be shown in. Public (shared) by design: the
     * middleware that resolves the language, the switcher route and the
     * customer profile form all read this one list, so adding a language is
     * adding a file here plus lang/<code>.json.
     *
     * Spanhaul's working languages are English (Ghana side, importers) and
     * Simplified Chinese (the Guangzhou/Yiwu receiving team). Anything else
     * falls back to `app.fallback_locale`.
     */
    'locales' => [
        'en' => ['name' => 'English', 'native' => 'English', 'direction' => 'ltr'],
        'zh' => ['name' => 'Chinese (simplified)', 'native' => '中文', 'direction' => 'ltr'],
    ],

    /*
     * Persisted on the visitor so the choice survives a reload and a shared
     * link; the same name is what the middleware looks for first.
     */
    'cookie' => 'spanhaul_locale',

    // Days the browser keeps the chosen language before falling back to the
    // Accept-Language guess again.
    'cookie_days' => 365,

    /*
     * Guess the language from the browser's Accept-Language header when the
     * visitor has not chosen one yet. Kept on for authenticated staff and
     * importers whose account has no preference stored.
     */
    'negotiate' => (bool) env('LOCALE_NEGOTIATE', true),
];
