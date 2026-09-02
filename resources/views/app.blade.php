<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title inertia>Spanhaul</title>

        <meta name="application-name" content="Spanhaul">
        <meta name="theme-color" content="#0B1728">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" href="/favicon-32x32.png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @if (! request()->routeIs('tracking.home', 'marketing.about', 'marketing.companies', 'marketing.pricing', 'marketing.contact', 'marketing.privacy', 'marketing.terms'))
            <meta name="robots" content="noindex, nofollow">
        @endif
        <meta inertia="description" name="description" content="Spanhaul keeps China–Ghana cargo visible from expected package to final handover.">

        {{-- One compact brand-font request. Both families are open licensed (SIL OFL 1.1). --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        <noscript><div style="padding:24px;font-family:Arial,sans-serif">Spanhaul needs JavaScript enabled to run. Please turn on JavaScript or update your browser.</div></noscript>
        @inertia
    </body>
</html>
