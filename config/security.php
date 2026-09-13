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
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]),
    ],

];
