<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy, in report-only mode by default.
 *
 * Every response gets its own nonce. Inline <script> tags in the Blade shells
 * carry it, and Vite's tags do too, so the policy allows no inline script
 * without it. 'unsafe-inline' is gone from script-src. Inline styles stay
 * allowed (Tailwind + Inertia head props). External scripts, frames, objects
 * and form targets are not allowed, except the Google Analytics host the
 * shells load when GA_MEASUREMENT_ID is set.
 *
 * While Report-Only is in effect nothing is blocked. Violations go to
 * /csp-report. Set CSP_REPORT_ONLY=false to enforce the same policy once the
 * reports are clean.
 */
class AddContentSecurityPolicy
{
    public const NONCE_PLACEHOLDER = '__CSP_NONCE__';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));

        // Set before the view renders, so the shells can read $cspNonce.
        view()->share('cspNonce', $nonce);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        if (! $response->headers->has('Content-Security-Policy-Report-Only')
            && ! $response->headers->has('Content-Security-Policy')) {
            $policy = str_replace(
                self::NONCE_PLACEHOLDER,
                $nonce,
                rtrim((string) config('security.csp.policy'), ';')
            ).'; report-uri '.url('/csp-report');

            $header = filter_var(config('security.csp.report_only', true), FILTER_VALIDATE_BOOLEAN)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $response->headers->set($header, $policy);
        }

        return $response;
    }
}
