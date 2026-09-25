<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

/**
 * Host-boundary redirects for the portal split (see routes/web.php).
 *
 * Every legacy-host redirect is a permanent 301 that PRESERVES the path and
 * query string: bookmarks and SMS links carry real tracking numbers, and
 * dropping them on the floor (the old behaviour: everything landed on the
 * customer home) strands people mid-task.
 */
class PortalRedirectController extends Controller
{
    public function ownerHome(Request $request): RedirectResponse
    {
        return $request->user() ? redirect()->route('owner.dashboard') : redirect()->route('owner.login');
    }

    /**
     * The company's main address.
     *
     * Signed in, it is the portal. Signed out it is the address on the business
     * card and in the email signature, so a prospect typing it should meet the
     * website rather than a staff sign-in form. Staff reach the sign-in by name
     * (/login) which is what they are told and what their home-screen can hold.
     */
    public function staffHome(Request $request): RedirectResponse
    {
        return $request->user()
            ? redirect()->route('dashboard')
            : $this->permanentTo($request, (string) config('portals.customer_domain'), '');
    }

    public function ownerLegacy(Request $request): RedirectResponse
    {
        // Legacy /owner/<x> maps to the owner host's /<x> — owner routes are
        // registered without the "owner" path prefix. Anything we cannot map
        // (including bare /owner) lands on the owner dashboard, which itself
        // routes unauthenticated visitors to the owner login.
        $path = trim($request->path(), '/');
        $remainder = (string) preg_replace('#^owner(/|$)#', '', $path);
        if ($remainder === '') {
            $remainder = 'dashboard';
        }

        return $this->permanentTo($request, (string) config('portals.owner_domain'), $remainder);
    }

    public function customerLegacy(Request $request): RedirectResponse
    {
        $path = trim($request->path(), '/');

        // The service address used to forward everything to the tracking host. It
        // now answers as the staff address too, so forwarding everything would mean
        // a staff member typing /companies lands on the customer site — and the
        // promise that each host exposes only its own routes would quietly stop
        // being true. Only paths the customer portal really serves are forwarded;
        // the rest is a plain 404, which is what they were before the move.
        abort_unless($this->customerPortalServes($path), 404);

        return $this->permanentTo($request, (string) config('portals.customer_domain'), $path);
    }

    /** Whether the tracking host has a GET route for this path. */
    private function customerPortalServes(string $path): bool
    {
        $host = (string) config('portals.customer_domain');

        foreach (Route::getRoutes() as $route) {
            if ((string) $route->domain() !== $host) {
                continue;
            }
            if (! in_array('GET', array_map('strtoupper', $route->methods()), true)) {
                continue;
            }

            $uri = trim($route->uri(), '/');

            // {token?} makes its whole segment optional; {token} matches one segment.
            $regex = preg_replace('#/\{[^}]+\?\}#', '(?:/[^/]+)?', $uri);
            $regex = preg_replace('#\{[^}]+\}#', '[^/]+', (string) $regex);

            if (preg_match('#^'.$regex.'$#', $path) === 1) {
                return true;
            }
        }

        return false;
    }

    private function permanentTo(Request $request, string $host, string $path): RedirectResponse
    {
        $target = 'https://'.$host.($path !== '' ? '/'.ltrim($path, '/') : '');
        $query = $request->getQueryString();
        if (is_string($query) && $query !== '') {
            $target .= '?'.$query;
        }

        return redirect()->away($target, 301);
    }
}
