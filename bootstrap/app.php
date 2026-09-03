<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\ConfineToInternalPortals;
use App\Http\Middleware\EnsureCompanyStaff;
use App\Http\Middleware\EnsureCustomerAuthenticated;
use App\Http\Middleware\EnsurePlatformOwner;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(AddSecurityHeaders::class);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp', 'webhooks/paystack']);
        // Authentication utility routes are shared by the owner and staff
        // hosts. Keep redirects on the host, scheme and port that initiated
        // the request instead of accidentally sending an owner to the staff
        // portal (or dropping a non-standard local port).
        $middleware->redirectGuestsTo(function (Request $request): string {
            if (app()->environment('local')) {
                return $request->getSchemeAndHttpHost().'/login';
            }

            return 'https://'.$request->getHost().'/login';
        });
        $middleware->redirectUsersTo('/dashboard');
        $middleware->alias([
            'platform.owner' => EnsurePlatformOwner::class,
            'company.staff' => EnsureCompanyStaff::class,
            'staff.role' => EnsureRole::class,
            'customer.auth' => EnsureCustomerAuthenticated::class,
            'internal.portal' => ConfineToInternalPortals::class,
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
