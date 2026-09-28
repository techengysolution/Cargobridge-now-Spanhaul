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
 *
 * ONE EXCEPTION, and it cost a warehouse a week: `camera=()` does not mean
 * "we do not use the camera", it means **no camera at all on this page**.
 * `getUserMedia` was refused before the browser ever asked the user, so the
 * live scanner (28 September 2026) opened for a fraction of a second and fell
 * straight through to the phone's own camera app — the shutter — which is not
 * governed by this header and therefore always worked. The header is now
 * `camera=(self)`: this app's own pages may use the camera, nothing embedded
 * elsewhere may. Microphone, geolocation and payment stay off; nothing in the
 * app asks for them.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(), microphone=(), payment=()');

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
