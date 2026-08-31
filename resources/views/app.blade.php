<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Brand fonts (SIL OFL 1.1): Space Grotesk for display, Inter for UI. --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

        <title inertia>{{ config('app.name', 'Spanhaul') }}</title>

        <meta name="application-name" content="Spanhaul">
        <meta name="theme-color" content="#060d18">
        <meta name="description" content="Spanhaul — shipment visibility and customer communication for cargo moving from China to Ghana.">

        <!-- Fonts: Figtree for the internal portals, Manrope + Inter for the public site -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700|inter:400,500,600,700|manrope:600,700,800&display=swap" rel="stylesheet" />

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
