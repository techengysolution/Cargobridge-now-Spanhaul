<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public surfaces — the website on the service address (owner, 26 Sep 2026:
 * "Customer portal on track and public on spanhaul"), the tracking host and the
 * old cargo address — must never ship the internal route table to anonymous
 * browsers: Ziggy's @routes embeds every named route (38 owner.* endpoints, the
 * webhooks, storage PUTs) in the HTML head of a page that is public by design.
 *
 * Filtering is keyed to the HOST, not the auth state, on purpose: an Inertia
 * session never re-renders the <head> after login, so a table that changes
 * mid-session would break the next client-side navigation. On the tracking host
 * the highest-privileged user a request can carry is an authenticated importer
 * (ConfineToInternalPortals 404s anything else), and importer screens only ever
 * call customer.*, tracking.*, pwa.* and the shared auth routes — all of which
 * stay. The staff and owner portals keep the full table because their post-login
 * sessions legitimately need it.
 *
 * The pruned list is also what keeps the CROSS-HOST links working: marketing.*
 * and tracking.* are not pruned, and Ziggy builds absolute URLs for a route
 * whose domain is not the current host, so the website's "Track package" and
 * the portal's "Pricing" point at each other's hosts without any hardcoded
 * hostname. The one route a public page still needs after pruning is the staff
 * sign-in; it comes from the shared `site.links` prop (see
 * HandleInertiaRequests) so the header's staff link is a real URL, not '#'.
 *
 * Ziggy 2 reads config('ziggy.except') at render time (vendor
 * tightenco/ziggy/src/Ziggy.php::applyFilters), so setting it here — before
 * the controller renders — filters every output path: @routes and the
 * /csp-style route() helper alike, server-side route() calls included by
 * design of the package.
 */
class PruneZiggyFromPublicHosts
{
    public const PRUNED_PATTERNS = [
        'owner.*', 'staff.*', 'webhooks.*', 'storage.*', 'sanctum.*',
        'company.*', 'team.*', 'consolidations.*', 'packages.*',
        'schedules.*', 'batches.*', 'customers.*', 'notifications.*',
        'support.*', 'receive.*', 'usage.*', 'dashboard',
        'csp.report', 'queue-monitor.*', 'horizon.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getHost(), self::publicHosts(), true)) {
            config(['ziggy.except' => self::PRUNED_PATTERNS]);
        }

        return $next($request);
    }

    /**
     * @return list<string>
     *
     * The service address used to be here while it only forwarded and mirrored the
     * marketing pages. It is the staff address now, so pruning there would strip the
     * route table out of the very pages that need it — every staff screen calls
     * route('packages.…') from the browser. Its public paths are redirects, and a
     * redirect renders nothing to prune.
     */
    public static function publicHosts(): array
    {
        return array_values(array_filter([
            // The website lives on the service address (owner, 26 Sep 2026) and
            // the tracking host is public too — both are read by people who have
            // not signed in, on phones, over mobile data.
            config('portals.legacy_domain'),
            config('portals.customer_domain'),
            config('portals.old_domain'),
        ]));
    }
}
