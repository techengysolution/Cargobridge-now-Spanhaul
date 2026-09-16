<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the language every screen is rendered in.
 *
 * Order of precedence, most deliberate first:
 *   1. session             — this browser already chose in the switcher
 *   2. `?lang=xx`          — shareable link ("send this to my Chinese partner")
 *   3. the account itself  — staff `users.preferred_locale`, importer
 *                            `customers.preferred_locale`, so a person's own
 *                            language follows them onto any device
 *   4. cookie              — same as 1 for visitors without a session
 *   5. Accept-Language     — only when LOCALE_NEGOTIATE is on and the header
 *                            asks for a language we actually ship
 *   6. config('app.locale')
 *
 * It deliberately does NOT write anything; persistence belongs to
 * App\Http\Controllers\Portal\LanguageController so a plain GET never mutates
 * state outside the switcher.
 *
 * Runs after StartSession (web group) and after the customer guard has put
 * `customer` on the request attributes for portal routes. On the public
 * tracking host there is no auth user, so 1/3/4 do the work there.
 */
class ConfigurableLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);

        if ($locale !== null) {
            app()->setLocale($locale);
        }

        return $next($request);
    }

    private function resolve(Request $request): ?string
    {
        $allowed = array_keys($this->available());

        // This browser already chose: that beats a link, because a forwarded
        // "?lang=zh" from a colleague must not silently re-translate the
        // recipient's own view every time they open one.
        if ($request->hasSession()) {
            $fromSession = (string) $request->session()->get('locale', '');
            if (in_array($fromSession, $allowed, true)) {
                return $fromSession;
            }
        }

        $wanted = (string) $request->query('lang', '');
        if ($wanted !== '' && in_array($wanted, $allowed, true)) {
            return $wanted;
        }

        // Then the person: staff and importers carry the language with them
        // onto any device, which is what "in the language they speak" means.
        $accountLocale = $this->fromAccount($request);
        if ($accountLocale !== null) {
            return $accountLocale;
        }

        $fromCookie = (string) $request->cookie((string) config('localization.cookie'), '');
        if (in_array($fromCookie, $allowed, true)) {
            return $fromCookie;
        }

        if (config('localization.negotiate')) {
            $negotiated = $this->fromAcceptLanguage($request, $allowed);
            if ($negotiated !== null) {
                return $negotiated;
            }
        }

        return null;
    }

    /**
     * A stored preference on the signed-in person. Guarded by hasColumn
     * because the suite runs migrations per test file and some legacy
     * fixtures predate the locale columns.
     */
    private function fromAccount(Request $request): ?string
    {
        $allowed = array_keys($this->available());

        $customer = $request->attributes->get('customer');
        if ($customer !== null && Schema::hasColumn('customers', 'preferred_locale')) {
            $value = (string) ($customer->preferred_locale ?? '');
            if (in_array($value, $allowed, true)) {
                return $value;
            }
        }

        $user = $request->user();
        if ($user !== null && Schema::hasColumn('users', 'preferred_locale')) {
            $value = (string) ($user->preferred_locale ?? '');
            if (in_array($value, $allowed, true)) {
                return $value;
            }
        }

        return null;
    }

    /** @return array<string, array<string, string>> */
    private function available(): array
    {
        return (array) config('localization.locales', ['en' => ['name' => 'English']]);
    }

    /**
     * Picks the highest-quality offered tag that we ship, ignoring the
     * regional subtag (zh-CN, zh-Hans → zh).
     */
    private function fromAcceptLanguage(Request $request, array $allowed): ?string
    {
        $header = (string) $request->headers->get('accept-language', '');
        if ($header === '') {
            return null;
        }

        $best = null;
        $bestQuality = -1.0;

        foreach (explode(',', $header) as $part) {
            [$tag, $quality] = array_pad(explode(';q=', trim($part), 2), 2, '1');
            $q = (float) $quality;
            $primary = strtolower(trim(explode('-', $tag)[0] ?? ''));

            if ($primary === '' || ! in_array($primary, $allowed, true) || $q <= $bestQuality) {
                continue;
            }

            $best = $primary;
            $bestQuality = $q;
        }

        return $best;
    }
}
