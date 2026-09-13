<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy, in report-only mode by default.
 *
 * The policy mirrors what the app actually loads: everything same-origin,
 * inline <script> (Blade injects @routes + the service-worker registration)
 * and inline styles (Tailwind + Inertia head props) stay allowed, external
 * scripts, frames, objects and form targets do not. Fonts and data-URI
 * images cover the bundled Inter files and the base64 company logos.
 *
 * While Report-Only is in effect NOTHING is blocked — violations are sent to
 * /csp-report and logged, so weeks of real traffic can confirm the policy is
 * correct before flipping CSP_REPORT_ONLY=false in .env to enforce it.
 */
class AddContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->headers->has('Content-Security-Policy-Report-Only')
            && ! $response->headers->has('Content-Security-Policy')) {
            $policy = rtrim((string) config('security.csp.policy'), ';')
                .'; report-uri '.url('/csp-report');
            $header = filter_var(config('security.csp.report_only', true), FILTER_VALIDATE_BOOLEAN)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $response->headers->set($header, $policy);
        }

        return $response;
    }
}
