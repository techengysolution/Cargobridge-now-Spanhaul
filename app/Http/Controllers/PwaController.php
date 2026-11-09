<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class PwaController extends Controller
{
    /**
     * Which of the four addresses this request came in on.
     *
     *   control  — the owner's console
     *   staff    — the staff portal
     *   tracking — the importer portal and the public tracking page
     *   public   — the website
     *
     * The owner asked for these to stay in their lanes for good (26 September
     * 2026), and the installed app is where the lanes are easiest to lose: every
     * host used to serve the SAME manifest — one name, one icon, one start_url —
     * so two apps installed from two different portals were indistinguishable
     * on a home screen and opened whichever address they were installed from.
     * "When you download any of the apps, the domain changes to the spanhaul or
     * track domain," is what that looks like from the outside.
     *
     * An unknown host (the apex, a preview host) is treated as the tracking
     * portal, which is the only installable app that is public by nature.
     */
    public function lane(): string
    {
        $host = strtolower((string) request()->getHost());

        foreach ([
            'control' => config('portals.owner_domain'),
            'staff' => config('portals.staff_domain'),
            'tracking' => config('portals.customer_domain'),
            'public' => config('portals.legacy_domain'),
        ] as $lane => $domain) {
            $domain = strtolower((string) $domain);
            if ($domain !== '' && $host === $domain) {
                return $lane;
            }
        }

        return 'tracking';
    }

    /**
     * Web app manifest, one per portal.
     *
     * Served on the three portals so a browser offers "Install app", and NOT on
     * the website: the website in the browser is the thing people want, and an
     * installable app for it is how a "Spanhaul" icon on the home screen ends up
     * opening a marketing page. start_url and scope stay relative ('/'), so an
     * app always opens on the address it was installed from — which is the
     * promise the owner is asking about, and the one PwaPerPortalTest holds.
     */
    public function manifest(): JsonResponse
    {
        $lane = $this->lane();

        // The website is not an app. A shortcut to it is the browser's own
        // "Add to home screen", which needs nothing from us.
        abort_if($lane === 'public', 404);

        $apps = [
            'tracking' => [
                'name' => 'Spanhaul Tracking',
                'short_name' => 'Tracking',
                'description' => 'Live visibility of your China–Ghana cargo, from the China warehouse to collection in Ghana.',
                'icons' => '',
                // Opens the sign-in, not "/". "/" is the public tracking page, and a
                // customer whose session ended (or whose app was resumed) landed on
                // it instead of the sign-in. A signed-in importer opening /login is
                // sent straight to their portal, so this costs them nothing.
                'start_url' => '/login',
            ],
            'staff' => [
                'name' => 'Spanhaul Staff',
                'short_name' => 'Staff',
                'description' => 'The staff portal: receiving, consolidations, bills and customer updates.',
                // The arrow with the colours swapped, so the staff app is
                // recognisable beside the tracking app rather than identical.
                'icons' => 'staff-',
                // The staff app opens the sign-in, not "/". Two reasons, both
                // learned the hard way on 26 September 2026:
                //   · "/" on this host has redirected in the past (to the
                //     service address, on the day the staff portal lived there),
                //     and a phone that remembered that redirect opened an app
                //     onto the wrong page — the owner's "it lands me on the
                //     public page";
                //   · an app that opens its own sign-in shows the person
                //     something useful in the first frame instead of a hop.
                // A signed-in staff member opening /login is sent straight on to
                // the dashboard, so this costs nobody a screen.
                'start_url' => '/login',
            ],
            'control' => [
                'name' => 'Spanhaul Control',
                'short_name' => 'Control',
                'description' => 'The platform console: every company, every workspace, on Spanhaul.',
                // The "S" monogram, distinct from the portals the customers see.
                'icons' => 'control-',
            ],
        ];

        $app = $apps[$lane] ?? $apps['tracking'];
        $icon = $app['icons'];

        return response()->json([
            'id' => '/',
            'name' => $app['name'],
            'short_name' => $app['short_name'],
            'description' => $app['description'],
            'start_url' => $app['start_url'] ?? '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#0B1728',
            'theme_color' => '#0B1728',
            'lang' => 'en',
            'categories' => ['business', 'shopping'],
            'icons' => [
                ['src' => '/images/'.$icon.'pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/'.$icon.'pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/'.$icon.'pwa-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            // What the browser remembers about the app it installed lives in
            // this document — its name, its icon, the address it opens. Served
            // with no-cache so a portal that changes hands (or an app installed
            // before a portal had its own identity) can never keep handing out
            // the old one.
            'Cache-Control' => 'no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * A company's own app manifest, served for its sign-in page (/{slug}/login).
     * Installing from that page gives the company's name and colour, and an address
     * that opens its own sign-in page. The manifest id is per company, so two
     * companies' installs stay apart. Owner decision, 11 Oct 2026
     * (docs/login-redesign-brief-20261011.md, section 14).
     */
    public function companyManifest(\App\Models\Company $company): JsonResponse
    {
        abort_unless($company->status === 'active', 404);

        $lane = $this->lane();
        abort_if(in_array($lane, ['public', 'control'], true), 404);

        $start = '/'.$company->slug.'/login';
        $name = trim((string) $company->name) ?: 'Spanhaul';
        $icon = $lane === 'staff' ? 'staff-' : '';

        return response()->json([
            'id' => $start,
            'name' => $name,
            'short_name' => \Illuminate\Support\Str::limit($name, 12, ''),
            'description' => 'Sign in to '.$name.' on Spanhaul.',
            'start_url' => $start,
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#0B1728',
            'theme_color' => $company->brand_color ?: '#0B1728',
            'lang' => 'en',
            'categories' => ['business'],
            'icons' => [
                ['src' => '/images/'.$icon.'pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/'.$icon.'pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/'.$icon.'pwa-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Version-safe service worker. The page shell is network-first (so a deploy
     * never serves stale HTML) and only the content-hashed build/assets, fonts
     * and images are cached. Bumping SW_VERSION clears the old caches.
     */
    public function serviceWorker(): Response
    {
        $sw = <<<'JS'
// Version-safe service worker. The page shell is network-first so a deploy never
// serves stale HTML; only content-hashed assets are cached. Bump SW_VERSION to
// force the update and clear the previous caches.
//
// ── WHY THIS FILE LOOKS PARANOID ABOUT REDIRECTS ────────────────────────────
// The owner, 26 September 2026: "I go back to open the freight portal, it
// reloads and then lands me on the … public page … let this kind of thing stop."
//
// He was describing this file. `cache.put(request, response)` keys a body by the
// URL that was ASKED FOR, while `fetch()` follows redirects and hands back the
// page that ANSWERED — so a navigation to this host's "/" that redirected to
// another address stored THAT address's page under this app's own URL. Installed
// apps then served a page from another portal out of their own cache, offline or
// on a flaky connection, and it survived every deploy: the URL was this host's,
// the bytes were somebody else's. (Measured on the live host, not reasoned about:
// preview/app-launch/ goes offline and reads back what the worker serves.)
//
// Two rules now, and they are the whole fix:
//   1. a body is only ever cached under the URL it actually arrived from
//      (`response.url`), and never when the response is a redirect's destination
//      (`response.redirected`);
//   2. nothing is precached except our own /offline page — never a URL that can
//      redirect, which is how the first poisoned entry got in.
//
// v7 also purges what v6 and earlier left behind, on every installed app, the
// first time it opens online. No reinstall is needed for this.
const SW_VERSION = 'spanhaul-v7';
const CACHE = SW_VERSION + '-cache';
const PRECACHE = [ '/offline' ];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => {
      return Promise.all(PRECACHE.map((u) => cache.add(u).catch(() => {})));
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    // Delete every versioned cache EXCEPT the one this build uses. Using
    // `k !== CACHE` (not a "startsWith" test) guarantees the previous build's
    // cache is purged — including the entries an older worker wrote under our
    // URLs from somebody else's page.
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

/* Store a page only under the address that served it. */
function remember(request, response) {
  if (!response || !response.ok) return;
  if (response.redirected) return;              // somebody else's page, or another URL's
  const key = response.url || request.url;
  if (new URL(key).origin !== self.location.origin) return;
  const copy = response.clone();
  caches.open(CACHE).then((cache) => cache.put(key, copy));
}

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;

  // The manifest is the app's identity — its name, its icon, the address it
  // opens. It is never cached: an installed app must be able to learn that the
  // portal it came from now serves a different app.
  if (url.pathname === '/manifest.webmanifest') return;

  const isPage = event.request.mode === 'navigate' || event.request.destination === 'document';

  if (isPage) {
    // Network-first so a newly deployed app shell is always served; fall back to
    // this same URL's cached copy, then to the /offline screen, so an installed
    // app opens — as ITSELF — without a network.
    event.respondWith(
      fetch(event.request)
        .then((res) => {
          // A redirect is followed by the browser exactly as it always was; we
          // simply do not keep a copy of wherever it landed.
          if (res && res.ok && !res.redirected) remember(event.request, res);
          return res;
        })
        .catch(() => caches.match(event.request).then((hit) => hit || caches.match('/offline')))
    );
    return;
  }

  // Static, content-hashed assets: cache-first with a background refresh.
  event.respondWith(
    caches.match(event.request).then((hit) => {
      const refresh = fetch(event.request).then((res) => {
        if (res && res.ok && !res.redirected) remember(event.request, res);
        return res;
      }).catch(() => hit);
      return hit || refresh;
    })
  );
});
JS;

        return response($sw, 200, [
            'Content-Type' => 'application/javascript',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache',
        ]);
    }

    /** Simple branded fallback page served when the installed app is opened offline. */
    public function offline(): Response
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>You're offline — Spanhaul</title>
    <style>
      body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0B1728;color:#F2F4F8;
        font-family:'Inter',system-ui,'Segoe UI',sans-serif;text-align:center;padding:24px}
      .card{max-width:360px}
      .mark{font-size:56px;color:#F2B33D;font-weight:800}
      h1{font-size:20px;margin:12px 0 8px}
      p{color:#94A3B8;font-size:14px;line-height:1.6}
      a{color:#F2B33D;font-weight:700;text-decoration:none}
    </style>
  </head>
  <body>
    <div class="card">
      <div class="mark">Spanhaul</div>
      <h1>You're offline</h1>
      <p>We couldn't reach the network. Check your connection and try again — your shipment info will load as soon as you're back online.</p>
      <p><a href="/">Try again</a></p>
    </div>
  </body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
