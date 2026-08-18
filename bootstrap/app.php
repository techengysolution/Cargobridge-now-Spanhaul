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
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp']);
        $middleware->alias([
            'platform.owner' => \App\Http\Middleware\EnsurePlatformOwner::class,
            'company.staff' => \App\Http\Middleware\EnsureCompanyStaff::class,
            'staff.role' => \App\Http\Middleware\EnsureRole::class,
            'customer.auth' => \App\Http\Middleware\EnsureCustomerAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();

// DirectAdmin keeps the private Laravel app beside the public_html folder.
// Local development continues to use Laravel's normal app/public directory.
$directAdminPublicPath = dirname(__DIR__, 2).'/public_html';
if (is_dir($directAdminPublicPath)) {
    $app->usePublicPath($directAdminPublicPath);
}

return $app;
