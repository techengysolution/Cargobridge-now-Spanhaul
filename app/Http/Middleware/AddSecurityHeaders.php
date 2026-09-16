<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline transport / framing hardening for every response.
 * No CSP here on purpose: the Inertia + Vite app relies on inline boot
 * scripts, so a strict CSP would break the portals. HSTS, framing and
 * sniffing protections are safe everywhere.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=(), payment=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // The public tracking/marketing screens now render in the visitor's
        // language, so any cache in front of them (LiteSpeed here) must keep
        // one variant per language instead of serving a cached English page to
        // a 中文 browser. Internal portals are cookie-gated already.
        if (in_array($request->getHost(), PruneZiggyFromPublicHosts::publicHosts(), true)) {
            $response->headers->set('Vary', 'Accept-Language');
        }

        return $response;
    }
}
