<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @php
            $seoPages = [
                'tracking.home' => [
                    'title' => 'Track your package | Spanhaul',
                    'description' => 'Track a shipment from the China warehouse to final collection in Ghana. Enter the tracking number from your supplier or platform, or your package ID, to see every recorded stage.',
                ],
                'marketing.about' => [
                    'title' => 'China–Ghana freight operations software | Spanhaul',
                    'description' => 'Spanhaul gives China–Ghana shipping companies one operating record for warehouse receiving, consolidations, importer tracking, bills and updates.',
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
            $canonical = $seo ? route($routeName) : null;
            $ogBase = 'https://'.config('portals.customer_domain').'/images/';
            $socialImage = $ogBase.($seo['image'] ?? 'spanhaul-og.png');
        @endphp
        <title inertia>{{ $seo['title'] ?? 'Spanhaul' }}</title>

        <meta name="application-name" content="Spanhaul">
        <meta name="theme-color" content="#0B1728">
        @if (config('marketing.ga_id'))
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('marketing.ga_id') }}"></script>
            <script>window.dataLayer=window.dataLayer||[];window.spanhaulTrack=function(n,d){window.dataLayer.push(Object.assign({event:n},d||{}))};function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ config('marketing.ga_id') }}');</script>
        @else
            <script>window.dataLayer=window.dataLayer||[];window.spanhaulTrack=function(n,d){window.dataLayer.push(Object.assign({event:n},d||{}))};</script>
        @endif
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" href="/favicon-32x32.png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <!-- PWA: installable on the home screen (manifest served on every portal host) -->
        <link rel="manifest" href="{{ route('pwa.manifest') }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="Spanhaul">
        <link rel="icon" type="image/png" sizes="192x192" href="/images/pwa-192.png">
        <link rel="icon" type="image/png" sizes="512x512" href="/images/pwa-512.png">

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
                '@context' => 'https://schema.org',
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
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @else
            <meta name="robots" content="noindex, nofollow">
        @endif

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        <noscript><div style="padding:24px;font-family:Arial,sans-serif">Spanhaul needs JavaScript enabled to run. Please turn on JavaScript or update your browser.</div></noscript>
        @inertia
        {{-- Register the PWA service worker for offline + installable-app behaviour. --}}
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('{{ route('pwa.serviceworker') }}').catch(function () {});
                });
            }
        </script>
    </body>
</html>
