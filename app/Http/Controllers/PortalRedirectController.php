<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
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

    public function staffHome(Request $request): RedirectResponse
    {
        return $request->user() ? redirect()->route('dashboard') : redirect()->route('staff.login');
    }

    public function staffLogin(Request $request): RedirectResponse
    {
        return $this->permanentTo($request, (string) config('portals.staff_domain'), 'login');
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

        return $this->permanentTo($request, (string) config('portals.customer_domain'), $path);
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
