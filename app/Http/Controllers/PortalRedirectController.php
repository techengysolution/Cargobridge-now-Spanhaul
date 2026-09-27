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
 *
 * Owner decision, 27 September 2026 — "Staff-first for shared sign-in paths."
 * The five paths that exist on both portals (/login, /dashboard, /packages,
 * /problems, /guide) resolve to the STAFF portal when typed on a company
 * address, because importers arrive by link (the SMS and the website's own
 * sign-in button) and a bare path typed by hand belongs to the desk that types
 * it. Both halves are asserted: StaffAddressMoveTest and PublicAndPortalHostsTest.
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
     * The public address (spanhaul…) — the website, plus one hop to a portal.
     *
     * Owner, 26 September 2026: *"Customer portal on track and public on
     * spanhaul."* The website's own pages (home, pricing, faq, contact, legal,
     * sitemap) are registered as routes on this host, so they are served and
     * never reach this method. What does arrive here is a path that belongs to
     * one of the two portals, and it is forwarded with the path and query
     * intact:
     *
     *   · a staff path → the staff host. Staff bookmarked this address on the
     *     one day the staff portal lived here (25 September), and the
     *     business-card address is a plausible thing to type when someone
     *     means the portal;
     *   · an importer path → the tracking host, which is where the importer
     *     portal lives.
     *
     * The staff host is checked first: /login exists on both, and the person
     * typing a bare /login on the company's own address is staff (importers
     * arrive by link, from an SMS or the website's own sign-in button). The
     * same is true of /guide, which both portals have.
     *
     * Everything else is a plain 404 — this host serves the website, and
     * inventing a page for an unknown path is how a site starts lying.
     */
    public function serviceAddress(Request $request): RedirectResponse
    {
        $path = trim($request->path(), '/');
        $staff = (string) config('portals.staff_domain');
        $customer = (string) config('portals.customer_domain');

        if ($this->hostServes($staff, $path)) {
            return $this->permanentTo($request, $staff, $path);
        }

        if ($this->hostServes($customer, $path)) {
            return $this->permanentTo($request, $customer, $path);
        }

        abort(404);
    }

    /**
     * The tracking host (track…) — the importer portal, plus one hop to the website.
     *
     * Everything the importer portal serves is registered as a route on this
     * host, so this method only sees paths that belong to the public website:
     * /pricing, /faq, /about and the rest lived here until 26 September 2026, and
     * a link written then — in a chat, in an email, in a search result — still
     * works. Anything else is a 404, for the same reason as above.
     */
    public function customerHost(Request $request): RedirectResponse
    {
        $path = trim($request->path(), '/');
        $public = (string) config('portals.legacy_domain');

        abort_unless($this->hostServes($public, $path), 404);

        return $this->permanentTo($request, $public, $path);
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

    /**
     * Whether a host SERVES a GET route for this path.
     *
     * A forward is not a page: every portal host ends its route list with a
     * catch-all that hands an unknown path to whoever owns it, and counting
     * those as "served" would make every host claim every path — the first
     * version of this did exactly that, and turned a 404 on the public address
     * into a redirect to a 404 on the portal. So the controller's own methods
     * are skipped: if all a host can do with a path is pass it on, it does not
     * serve it.
     */
    private function hostServes(string $host, string $path): bool
    {
        foreach (Route::getRoutes() as $route) {
            if ((string) $route->domain() !== $host) {
                continue;
            }
            if (! in_array('GET', array_map('strtoupper', $route->methods()), true)) {
                continue;
            }
            $uses = $route->getAction('uses');
            if (is_string($uses) && str_contains($uses, self::class)) {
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

    /**
     * A permanent redirect that a browser will not silently remember.
     *
     * The status is 301 because these moves are permanent, and a search engine
     * should treat them that way. The cache headers are deliberately the
     * opposite of permanent, and that is not decoration: a 301 with no
     * Cache-Control is cached by browsers for as long as they feel like keeping
     * it — Chrome keeps them for weeks — so a host map that changes again (and
     * this one has changed three times in two days) leaves anyone who visited
     * earlier stuck on the old arrangement, with no way to tell that the server
     * has moved on. The owner hit exactly that on 26 September 2026: he typed
     * the company's address and his browser took him to yesterday's answer.
     *
     * A forward costs one small request. Believing a stale one costs the owner's
     * confidence in every other change, which is a much worse trade.
     */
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

        return redirect()->away($target, 301)->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }
}
