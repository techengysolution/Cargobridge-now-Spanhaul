<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // InterServer's MySQL configuration limits index keys to 1000 bytes.
        // A 191-character UTF-8 string stays within that safe limit.
        Schema::defaultStringLength(191);

        // Staff creation, password resets and self-service password changes
        // must enforce the same minimum shown throughout the portals.
        Password::defaults(fn () => Password::min(8));

        // LiteSpeed folds every preload/prefetch <link> in the head into one response
        // header and rejects responses whose dynamic headers exceed 4 KB, which
        // returned a 500 on pages with 35-44 chunk links. Drop the JS chunk preloads
        // and the lazy-chunk prefetch hint (a performance hint only, the browser loads
        // chunks on demand). CSS keeps its preload.
        Vite::usePreloadTagAttributes(
            fn ($src, $url, $chunk, $manifest) => str_ends_with((string) $url, ".css") ? [] : false
        );
    }
}
