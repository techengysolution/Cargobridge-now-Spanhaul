<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confine a route group to the two internal portals.
 *
 * routes/auth.php (staff sign-in, password reset, email verification) and the
 * /profile group are not declared inside a Route::domain() block, so on their
 * own they answer on every host the application is reached through — including
 * the customer tracking subdomain and any unrecognised one such as the apex
 * domain. Customers must never be shown a staff sign-in or a staff password
 * reset, and no portal should be served from an unexpected host.
 *
 * This is deliberately a 404 rather than a redirect: an unrecognised host
 * should not be told where the real portals live.
 */
class ConfineToInternalPortals
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower(explode(':', $request->getHost())[0]);

        $allowed = array_filter([
            config('portals.owner_domain'),
            config('portals.staff_domain'),
        ]);

        abort_unless(in_array($host, $allowed, true), 404);

        return $next($request);
    }
}
