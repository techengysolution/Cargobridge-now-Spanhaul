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
     * The staff address itself.
     *
     * Signed in, it is the dashboard. Signed out it is the sign-in, because this
     * host answers for nothing else: it is not the address on the business card
     * (that is the service address, which shows the website), so the only person
     * who types it is somebody who works here. That was true until 25 September,
     * when the staff portal moved onto the service address and this had to send
     * strangers to the website instead; on 26 September the owner put the staff
     * portal back on its own host — *"that and it alone is supposed to be on the
     * freight.techengysolutions.com"* — so the old behaviour is the right one
     * again.
     */
    public function staffHome(Request $request): RedirectResponse
    {
        return $request->user()
            ? redirect()->route('dashboard')
            : redirect()->route('staff.login');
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

    /**
     * The service address (spanhaul…) — the company's public address.
     *
     * It is the address on the business card, on the invoice, in the email
     * signature. Two things may arrive at it, and both are forwarded with the
     * path and query intact:
     *
     *   · its own root and anything the importer site really serves → the
     *     tracking host, which is what a prospect typing the address expects;
     *   · a staff path → the staff host. The staff portal lived here for one
     *     day (25 September), so a home-screen shortcut or a bookmark made in
     *     that day must still arrive at the same screen, one redirect later.
     *
     * Everything else is a plain 404: this host exposes no portal of its own,
     * and pretending otherwise is exactly what the owner objected to.
     */
    public function serviceAddress(Request $request): RedirectResponse
    {
        $path = trim($request->path(), '/');
        $customer = (string) config('portals.customer_domain');
        $staff = (string) config('portals.staff_domain');

        // The root is the public address: a visitor meets the website, never a
        // sign-in form and never a dashboard.
        if ($path !== '' && $this->hostServes($staff, $path)) {
            return $this->permanentTo($request, $staff, $path);
        }

        abort_unless($path === '' || $this->hostServes($customer, $path), 404);

        return $this->permanentTo($request, $customer, $path);
    }

    /**
     * The old cargo address: it was the service address once, and it forwards
     * anything the importer site serves.
     */
    public function customerLegacy(Request $request): RedirectResponse
    {
        $path = trim($request->path(), '/');

        abort_unless($this->hostServes((string) config('portals.customer_domain'), $path), 404);

        return $this->permanentTo($request, (string) config('portals.customer_domain'), $path);
    }

    /** Whether a host has a GET route for this path. */
    private function hostServes(string $host, string $path): bool
    {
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
        // The empty path keeps its trailing slash: a permanent redirect to
        // "https://track.example.com" is the same page as ".../" to a browser,
        // but the version with the slash is the one a person recognises in an
        // address bar and the one curl reports after normalising it.
        $target = $path !== '' ? 'https://'.$host.'/'.ltrim($path, '/') : 'https://'.$host.'/';
        $query = $request->getQueryString();
        if (is_string($query) && $query !== '') {
            $target .= '?'.$query;
        }

        return redirect()->away($target, 301);
    }
}
