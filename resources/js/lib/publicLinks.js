/* ════════════════════════════════════════════════════════════════════
   The public surface's own URLs, as the server sees them.

   The website lives on one host and the importer portal on another (owner,
   26 September 2026: "Customer portal on track and public on spanhaul"), so
   a page on either host links to pages on the other. Ziggy already builds an
   absolute URL when a route's domain is not the current host, and that covers
   almost everything. It cannot cover a route that has been PRUNED from the
   public hosts' route table — that is deliberate for internal endpoints, and
   it also removes the staff sign-in, which the public header links on purpose.
   Asking Ziggy for a pruned route throws, and the old fallback was '#': a
   link you can see and cannot click.

   HandleInertiaRequests shares `site.links` on every page for exactly this.
   The values come from the server's own route table, so nothing here hardcodes
   a hostname and nothing can drift out of step with config/portals.php.

   Read once per page load: the map is fixed for a given host, and every
   navigation inside the page is on that same host.
   ════════════════════════════════════════════════════════════════════ */

let cached = null;

export function publicLinks() {
    if (cached) return cached;

    try {
        const payload = document.getElementById('app')?.dataset?.page;
        const page = payload ? JSON.parse(payload) : null;
        cached = page?.props?.site?.links ?? {};
    } catch {
        cached = {};
    }

    return cached;
}

/** Route name → the plain name the server uses for the same URL. */
const LINK_KEYS = {
    'marketing.home': 'home',
    'marketing.about': 'about',
    'marketing.companies': 'companies',
    'marketing.pricing': 'pricing',
    'marketing.contact': 'contact',
    'marketing.faq': 'faq',
    'marketing.how-it-works': 'howItWorks',
    'marketing.calculator': 'calculator',
    'marketing.schedule': 'schedule',
    'marketing.privacy': 'privacy',
    'marketing.terms': 'terms',
    'tracking.home': 'track',
    'tracking.guide': 'guide',
    'customer.login': 'importerSignIn',
    'staff.login': 'staffSignIn',
};

/** Absolute URL for a public route name, or null when the server did not send one. */
export function publicLink(routeName) {
    const key = LINK_KEYS[routeName];
    const url = key ? publicLinks()[key] : null;
    return typeof url === 'string' && url !== '' ? url : null;
}

/** Test seam — the map is a page-load constant, so only tests need to clear it. */
export function forgetPublicLinks() {
    cached = null;
}
