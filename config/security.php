<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy
    |--------------------------------------------------------------------------
    |
    | Served by App\Http\Middleware\AddContentSecurityPolicy on every response.
    | Start in report-only mode and keep it there until /csp-report logs show
    | zero legitimate violations; CSP_REPORT_ONLY=false then enforces the same
    | policy. The policy string keeps the SAME list as the deploy probe prints
    | in the owner portal, so both stay in sync deliberately.
    |
    */

    'csp' => [
        'report_only' => filter_var(env('CSP_REPORT_ONLY', true), FILTER_VALIDATE_BOOLEAN),
        'policy' => implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-__CSP_NONCE__' 'wasm-unsafe-eval' https://www.googletagmanager.com",
            // OCR (Tesseract) runs in a blob: worker and compiles WebAssembly. Without these
            // two the label scanner fails once the policy is enforced.
            "worker-src 'self' blob:",
            "style-src 'self' 'unsafe-inline'",
            // blob: is the photo preview of a label the user just took in the scanner.
            "img-src 'self' data: blob: https://www.google-analytics.com https://www.googletagmanager.com",
            "font-src 'self' data:",
            "connect-src 'self' https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]),
    ],

];
