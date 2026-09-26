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
            ],
            'staff' => [
                'name' => 'Spanhaul Staff',
                'short_name' => 'Staff',
                'description' => 'The staff portal: receiving, consolidations, bills and customer updates.',
                // The arrow with the colours swapped, so the staff app is
                // recognisable beside the tracking app rather than identical.
                'icons' => 'staff-',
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
            'start_url' => '/',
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
const SW_VERSION = 'spanhaul-v5';
const CACHE = SW_VERSION + '-cache';
const PRECACHE = [ '/', '/offline' ];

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
    // cache is purged, so an installed app never keeps serving an old asset
    // (e.g. a stale app icon) after an update.
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;

  // The manifest is the app's identity — its name, its icon, the address it
  // opens. It is never cached: an installed app must be able to learn that the
  // portal it came from now serves a different app. (spanhaul-v5 cleared the
  // cache that held the old shared name and icon for every host.)
  if (url.pathname === '/manifest.webmanifest') return;

  const isPage = event.request.mode === 'navigate' || event.request.destination === 'document';

  if (isPage) {
    // Network-first so a newly deployed app shell is always served; fall back to
    // the cached copy, then to the /offline screen, so the installed app opens.
    event.respondWith(
      fetch(event.request)
        .then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(event.request, copy));
          }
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
        if (res && res.ok) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(event.request, copy));
        }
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
