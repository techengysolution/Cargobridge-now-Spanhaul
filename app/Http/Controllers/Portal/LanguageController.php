<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * The only place the language choice is *written*.
 *
 * `/language/zh` then `/language/en` are plain links (not forms) because the
 * choice is a display preference of the viewer, never a state change on
 * somebody else's data — CSRF protection would only add a failure mode
 * (a stale token on a cached tracking page would silently break switching).
 *
 * The target host is not hard-coded: the redirect uses the app URL for the
 * host the request came in on, so the same link works on the tracking host,
 * the staff portal, the owner portal and in tests.
 */
class LanguageController extends Controller
{
    public function set(Request $request, string $locale): RedirectResponse
    {
        $allowed = array_keys((array) config('localization.locales', ['en' => []]));

        if (! in_array($locale, $allowed, true)) {
            $locale = (string) config('app.fallback_locale', 'en');
        }

        app()->setLocale($locale);
        $request->session()->put('locale', $locale);

        $minutes = 60 * 24 * max(1, (int) config('localization.cookie_days', 365));
        $cookieName = (string) config('localization.cookie', 'spanhaul_locale');

        // Persist the choice against the signed-in person too, so an importer
        // reading their updates in Chinese keeps Chinese on the next device.
        $this->rememberOnCustomer($request, $locale);
        $this->rememberOnStaff($request, $locale);

        $previous = url()->previous();
        $target = $previous && $previous !== url('/') ? $previous : url('/');

        return redirect()
            ->to($this->safeTarget($target, $request))
            ->withCookie(cookie()->forever($cookieName, $locale, '/', null, true, true, false, 'Lax'));
    }

    /**
     * Never follow an off-site referer just because a link was crafted.
     * Only same-host targets are allowed through.
     */
    private function safeTarget(string $target, Request $request): string
    {
        $parts = parse_url($target);

        if (($parts['host'] ?? '') !== '' && $parts['host'] !== $request->getHost()) {
            return url('/');
        }

        return $target;
    }

    private function rememberOnCustomer(Request $request, string $locale): void
    {
        $customer = $request->attributes->get('customer');

        if ($customer === null || ! Schema::hasColumn('customers', 'preferred_locale')) {
            return;
        }

        if ($customer->preferred_locale !== $locale) {
            $customer->forceFill(['preferred_locale' => $locale])->saveQuietly();
        }
    }

    private function rememberOnStaff(Request $request, string $locale): void
    {
        $user = $request->user();

        if ($user === null || ! Schema::hasColumn('users', 'preferred_locale')) {
            return;
        }

        if ($user->preferred_locale !== $locale) {
            $user->forceFill(['preferred_locale' => $locale])->saveQuietly();
        }
    }
}
