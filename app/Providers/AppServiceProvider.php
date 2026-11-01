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

        Vite::prefetch(concurrency: 3);

        // LiteSpeed turns every modulepreload tag into one Link response header and
        // rejects responses whose dynamic headers exceed 4 KB, which returned a 500
        // on pages with many chunks (35-44 tags). Downgrade JS chunk preloads to
        // prefetch, which LiteSpeed does not fold into the header. CSS keeps preload.
        Vite::usePreloadTagAttributes(
            fn ($src, $url, $chunk, $manifest) => str_ends_with((string) $url, ".css") ? [] : ["rel" => "prefetch"]
        );
    }
}
