<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) === 'zh' ? 'zh-CN' : str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @php
            $seoPages = [
                'tracking.home' => [
                    'title' => 'Track your package | Spanhaul',
                    'description' => 'Track a shipment from the China warehouse to final collection in Ghana. Enter the courier tracking number or your package ID, to see every recorded stage.',
                ],
                'marketing.home' => [
                    'title' => 'China–Ghana freight operations software | Spanhaul',
                    'description' => 'Spanhaul gives China–Ghana shipping companies one operating record for warehouse receiving, consolidations, importer tracking, bills and updates.',
                ],
                'marketing.about' => [
                    'title' => 'China–Ghana freight operations software | Spanhaul',
                    'description' => 'Spanhaul gives China–Ghana shipping companies one operating record for warehouse receiving, consolidations, importer tracking, bills and updates.',
                    // /about renders the same page as the home and is kept
                    // because links exist to it; a duplicate should not compete
                    // with the real one in a search result.
                    'canonical' => 'marketing.home',
                ],
                'marketing.companies' => [
                    'title' => 'Freight software for China–Ghana shipping companies | Spanhaul',
                    'description' => 'Spanhaul gives China and Ghana freight teams one operating record, role-based workspaces and a private shipment portal for every importer.',
                    'image' => 'og-companies.png',
                ],
                'marketing.pricing' => [
                    'title' => 'Tailored pricing for shipping companies | Spanhaul',
                    'description' => 'Request a tailored Spanhaul proposal based on your China–Ghana freight volume, team workflow and rollout requirements.',
                    'image' => 'og-pricing.png',
                ],
                'marketing.contact' => [
                    'title' => 'Book a China–Ghana freight workflow review | Spanhaul',
                    'description' => 'Book a 30-minute Spanhaul workflow review for China receiving, Ghana operations, importer updates and rollout requirements.',
                ],
                'marketing.privacy' => [
                    'title' => 'Privacy notice | Spanhaul',
                    'description' => 'How Spanhaul and Techengy Solutions collect, use, protect and retain account, shipment and sales enquiry information.',
                ],
                'marketing.terms' => [
                    'title' => 'Terms of service | Spanhaul',
                    'description' => 'Terms governing access to the Spanhaul freight operations platform and public shipment tracking service.',
                ],
            ];
            $routeName = request()->route()?->getName();
            $seo = $seoPages[$routeName] ?? null;
            $canonical = $seo ? route($seo['canonical'] ?? $routeName) : null;
            // Served by the page's own host: the deploy syncs public/images into
            // every webroot, and since 26 September 2026 the website is on the
            // service address rather than the tracking host, so a fixed hostname
            // here would point a shared link at the wrong site.
            $ogBase = request()->getSchemeAndHttpHost().'/images/';
            $socialImage = $ogBase.($seo['image'] ?? 'spanhaul-og.png');

            // One address, one job (owner, 26 September 2026: "can the track
            // always remain the tracking portal and the spanhaul always remain
            // the public and the freight always remain the staff portal and the
            // control always remain the control portal?"). Each portal's app
            // gets its own name, icon and install text; the website gets none,
            // because the website is not an app.
            $lane = app(\App\Http\Controllers\PwaController::class)->lane();
            $laneLabels = [
                'tracking' => ['icon' => '', 'app' => 'Spanhaul Tracking', 'message' => 'Install Spanhaul Tracking — it opens track.techengysolutions.com.'],
                'staff' => ['icon' => 'staff-', 'app' => 'Spanhaul Staff', 'message' => 'Install Spanhaul Staff — it opens freight.techengysolutions.com.'],
                'control' => ['icon' => 'control-', 'app' => 'Spanhaul Control', 'message' => 'Install Spanhaul Control — it opens control.techengysolutions.com.'],
                'public' => ['icon' => '', 'app' => 'Spanhaul', 'message' => null],
            ];
            $laneLabel = $laneLabels[$lane] ?? $laneLabels['tracking'];
            $icon = $laneLabel['icon'];
        @endphp
        <title inertia>{{ $seo['title'] ?? 'Spanhaul' }}</title>

        <meta name="application-name" content="{{ $laneLabel['app'] }}">
        <meta name="theme-color" content="#101B21">
        @if (config('marketing.ga_id'))
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('marketing.ga_id') }}"></script>
            <script nonce="{{ $cspNonce ?? '' }}">window.dataLayer=window.dataLayer||[];window.spanhaulTrack=function(n,d){window.dataLayer.push(Object.assign({event:n},d||{}))};function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ config('marketing.ga_id') }}');</script>
        @else
            <script nonce="{{ $cspNonce ?? '' }}">window.dataLayer=window.dataLayer||[];window.spanhaulTrack=function(n,d){window.dataLayer.push(Object.assign({event:n},d||{}))};</script>
        @endif
        <!-- Favicons + iOS home-screen icon. These live under /images/ because the
             deploy poller only syncs public/build, public/fonts and public/images
             into each webroot; the legacy root-level files are kept as fallbacks. -->
        <link rel="icon" href="/images/{{ $icon }}favicon.ico" sizes="any">
        <link rel="icon" type="image/png" href="/images/{{ $icon }}favicon-48x48.png" sizes="48x48">
        <link rel="icon" type="image/png" href="/images/{{ $icon }}favicon-32x32.png" sizes="32x32">
        <link rel="apple-touch-icon" href="/images/{{ $icon }}apple-touch-icon.png" sizes="180x180">
        <!-- PWA: each PORTAL is installable, on its own address and under its
             own name. The website is not: an installable marketing site is how a
             home-screen icon ends up opening the wrong place. -->
        @unless ($lane === 'public')
            <link rel="manifest" href="{{ $page['props']['manifestUrl'] ?? route('pwa.manifest') }}">
        @endunless
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="{{ $laneLabel['app'] }}">
        <link rel="icon" type="image/png" sizes="192x192" href="/images/{{ $icon }}pwa-192.png">
        <link rel="icon" type="image/png" sizes="512x512" href="/images/{{ $icon }}pwa-512.png">

        @if ($seo)
            <meta inertia="description" name="description" content="{{ $seo['description'] }}">
            <meta inertia="robots" name="robots" content="index, follow">
            <meta inertia="og:title" property="og:title" content="{{ $seo['title'] }}">
            <meta inertia="og:description" property="og:description" content="{{ $seo['description'] }}">
            <meta inertia="og:type" property="og:type" content="website">
            <meta inertia="og:url" property="og:url" content="{{ $canonical }}">
            <meta inertia="og:image" property="og:image" content="{{ $socialImage }}">
            <meta inertia="og:image:width" property="og:image:width" content="1200">
            <meta inertia="og:image:height" property="og:image:height" content="630">
            <meta inertia="og:image:alt" property="og:image:alt" content="Spanhaul — China to Ghana shipment visibility">
            <meta inertia="twitter:card" name="twitter:card" content="summary_large_image">
            <meta inertia="twitter:image" name="twitter:image" content="{{ $socialImage }}">
            <link inertia="canonical" rel="canonical" href="{{ $canonical }}">
            <script type="application/ld+json">{!! json_encode([
                '@@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => 'Spanhaul',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'url' => $canonical,
                'description' => $seo['description'],
                'provider' => [
                    '@type' => 'Organization',
                    'name' => 'Techengy Solutions',
                    'address' => [
                        '@type' => 'PostalAddress',
                        'addressLocality' => 'Accra',
                        'addressRegion' => 'Greater Accra',
                        'addressCountry' => 'GH',
                    ],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @else
            <meta name="robots" content="noindex, nofollow">
        @endif

        {{-- Language for the browser side, written before any bundle runs. The
             React app overwrites it with the same values from its page props;
             this is the copy that exists pre-hydration, in the preview, and for
             anything that reads the DOM before React mounts. It carries labels
             only — never a route table — so PruneZiggyFromPublicHosts still
             holds on the public host. --}}
        @php
            $i18nLocale = app()->getLocale();
            $i18nFile = base_path('lang/'.$i18nLocale.'.json');
            $i18nTranslations = is_readable($i18nFile)
                ? (json_decode((string) file_get_contents($i18nFile), true) ?: [])
                : [];
            $i18nAvailable = collect(config('localization.locales', []))
                ->map(fn (array $meta, string $code): array => [
                    'code' => $code,
                    'name' => $meta['name'] ?? $code,
                    'native' => $meta['native'] ?? $code,
                ])
                ->values()
                ->all();
        @endphp
        <script nonce="{{ $cspNonce ?? '' }}">
            @php $i18nPayload = ['locale' => $i18nLocale, 'available' => $i18nAvailable, 'translations' => $i18nTranslations]; @endphp
            window.i18n = @json($i18nPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        </script>
        @routes(nonce: $cspNonce ?? null)
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        <noscript><div style="padding:24px;font-family:Arial,sans-serif">
            @php $noscriptZh = app()->getLocale() === 'zh'; @endphp
            {{ $noscriptZh ? 'Spanhaul 需要启用 JavaScript 才能显示。请开启 JavaScript 或更新浏览器。' : 'Spanhaul needs JavaScript enabled to run. Please turn on JavaScript or update your browser.' }}
            {{-- The switcher is a plain link, so it is still reachable when the
                 React bundle cannot run — the one case a translated page must
                 not depend on hydration for. --}}
            <a href="/language/{{ $noscriptZh ? 'en' : 'zh' }}" style="color:#C08A22;font-weight:700">{{ $noscriptZh ? 'Switch to English' : '切换为中文' }}</a>
        </div></noscript>
        @inertia
        {{-- Register the PWA service worker for offline + installable-app behaviour.
             Registered when this script runs, not on window "load": Chrome decides
             whether the app can be installed at the moment the person asks for it,
             and on a slow connection waiting for every image first is the
             difference between Chrome offering "Install app" and only offering
             "Add to Home screen", which makes a shortcut rather than an app. --}}
        <script nonce="{{ $cspNonce ?? '' }}">
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('{{ route('pwa.serviceworker') }}').catch(function () {});
            }
        </script>
        {{-- Installable-app behaviour. Exposes window.spanhaulInstall() so the site
             footer's "Get the app" link and the auto-prompt can share one handler.
             If the browser offers a native install (beforeinstallprompt) we use it;
             otherwise (e.g. iOS Safari, which never fires one) we show a short
             "Add to Home Screen" hint. Brand-matched, removable. --}}
        <div id="pwa-install" style="position:fixed;right:16px;bottom:var(--pwa-install-bottom,16px);z-index:2147483647;display:none;align-items:center;gap:12px;max-width:340px;padding:12px 16px;background:#101B21;color:#fff;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.28);font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;font-size:14px;line-height:1.35;">
            <span id="pwa-install-msg" style="white-space:pre-line">{{ __($laneLabel['message'] ?? 'Install the Spanhaul app for quick access.') }}</span>
            <button id="pwa-install-btn" style="border:0;border-radius:8px;padding:9px 14px;background:#C08A22;color:#101B21;font-weight:600;font-size:14px;cursor:pointer;white-space:nowrap;">{{ __('Install') }}</button>
            <button id="pwa-install-dismiss" aria-label="{{ __('Dismiss') }}" style="border:0;background:transparent;color:#9aa4b2;font-size:20px;line-height:1;cursor:pointer;padding:0 2px;">&times;</button>
        </div>
        <script nonce="{{ $cspNonce ?? '' }}">
            (function () {
                var box = document.getElementById('pwa-install');
                var btn = document.getElementById('pwa-install-btn');
                var dismiss = document.getElementById('pwa-install-dismiss');
                var msg = document.getElementById('pwa-install-msg');
                var deferred = null;
                function show() { if (box) { box.style.display = 'flex'; } }
                function hide() { if (box) { box.style.display = 'none'; } }

                // Is there a native install offer in hand right now? Chrome fires
                // `beforeinstallprompt` only once it judges the app installable,
                // so this is the honest answer to "can this install in one tap?".
                function notify() {
                    try {
                        window.dispatchEvent(new CustomEvent('spanhaul:installable', { detail: { ready: Boolean(deferred) } }));
                    } catch (e) {}
                }
                window.spanhaulInstallReady = function () { return Boolean(deferred); };

                // The manual route, said precisely. "Add to Home screen" is the
                // trap: on Android it makes a shortcut carrying a small Chrome
                // badge, not the app. Owner, 27 September 2026, on the freight
                // icon he added: "it doesn't install, instead it only adds a
                // shortcut to home screen carrying a tiny chrome attachment to
                // the carton logo." So this names the install entry, in order,
                // and says which entry not to take.
                function howToInstall() {
                    var ua = navigator.userAgent || '';
                    if (/(FBAN|FBAV|FB_IAB|Instagram|Line\/|WhatsApp|Twitter|MicroMessenger|; wv\))/i.test(ua)) {
                        return @json(__('install.howto.inapp'));
                    }
                    if (/iphone|ipad|ipod/i.test(ua)) {
                        return @json(__('install.howto.ios'));
                    }
                    return @json(__('install.howto.chrome')) + '\n' + @json(__('install.howto.shortcut'));
                }

                // Trigger installation. Returns nothing. Used by the auto-prompt,
                // the site footer's "Get the app" and the staff portal's row.
                window.spanhaulInstall = function () {
                    if (deferred) {
                        deferred.prompt();
                        deferred.userChoice.then(function (choice) {
                            if (choice.outcome === 'accepted') { hide(); }
                            deferred = null;
                            notify();
                        });
                    } else {
                        // No native prompt on this page: say exactly what to tap.
                        if (msg) { msg.textContent = howToInstall(); }
                        if (btn) { btn.textContent = @json(__('Got it')); }
                        show();
                    }
                };
                window.spanhaulHideInstall = hide;

                if (box && btn && dismiss) {
                    window.addEventListener('beforeinstallprompt', function (e) {
                        e.preventDefault();
                        deferred = e;
                        if (msg) { msg.textContent = @json(__($laneLabel['message'] ?? 'Install the Spanhaul app for quick access.')); }
                        if (btn) { btn.textContent = @json(__('Install')); }
                        notify();
                        show();
                    });
                    btn.addEventListener('click', window.spanhaulInstall);
                    dismiss.addEventListener('click', hide);
                    window.addEventListener('appinstalled', function () { deferred = null; notify(); hide(); });
                }
            })();
        </script>
    </body>
</html>
