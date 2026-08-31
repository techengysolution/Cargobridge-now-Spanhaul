<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp']);
        $middleware->redirectGuestsTo(function (\Illuminate\Http\Request $request): string {
            return match ($request->getHost()) {
                config('portals.owner_domain') => 'https://'.config('portals.owner_domain').'/login',
                config('portals.customer_domain') => 'https://'.config('portals.customer_domain').'/login',
                default => 'https://'.config('portals.staff_domain').'/login',
            };
        });
        $middleware->alias([
            'platform.owner' => \App\Http\Middleware\EnsurePlatformOwner::class,
            'company.staff' => \App\Http\Middleware\EnsureCompanyStaff::class,
            'staff.role' => \App\Http\Middleware\EnsureRole::class,
            'customer.auth' => \App\Http\Middleware\EnsureCustomerAuthenticated::class,
            'internal.portal' => \App\Http\Middleware\ConfineToInternalPortals::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();

// All portal subdomains use this one private application. In DirectAdmin each
// host has its own public_html folder containing the same compiled frontend.
$host = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
$domainsRoot = dirname(dirname(__DIR__, 2));
$hostPublicPath = $host ? $domainsRoot.'/'.$host.'/public_html' : null;
$legacyPublicPath = dirname(__DIR__, 2).'/public_html';
if ($hostPublicPath && is_dir($hostPublicPath)) {
    $app->usePublicPath($hostPublicPath);
} elseif (is_dir($legacyPublicPath)) {
    $app->usePublicPath($legacyPublicPath);
}

return $app;
