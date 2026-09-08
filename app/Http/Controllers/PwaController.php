<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class PwaController extends Controller
{
    /**
     * Web app manifest. Served on every portal host so browsers offer the
     * "Install app" action; start_url/scope are relative so they resolve
     * against whichever subdomain the manifest was fetched from.
     */
    public function manifest(): JsonResponse
    {
        // The owner/control portal gets its own icon set (the Spanhaul "S"
        // monogram) so its installed app is distinguishable from the customer
        // tracking portal (which keeps the arrow mark). Everything else — the
        // public/customer portal and the staff portal — keeps the brand arrow.
        $icons = $this->isOwnerHost()
            ? [
                ['src' => '/images/control-pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/control-pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/control-pwa-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ]
            : [
                ['src' => '/images/pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/pwa-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ];

        return response()->json([
            'id' => '/',
            'name' => 'Spanhaul',
            'short_name' => 'Spanhaul',
            'description' => 'Live visibility of your China–Ghana cargo, from the China warehouse to collection in Ghana.',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#0B1728',
            'theme_color' => '#0B1728',
            'lang' => 'en',
            'categories' => ['business', 'shopping'],
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    /**
     * Whether the current request is for the platform-owner (control) portal.
     * Used to switch the PWA icon set per portal host.
     */
    protected function isOwnerHost(): bool
    {
        $owner = strtolower((string) config('portals.owner_domain'));
        if ($owner === '') {
            return false;
        }

        return strtolower((string) request()->getHost()) === $owner;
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
const SW_VERSION = 'spanhaul-v3';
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
