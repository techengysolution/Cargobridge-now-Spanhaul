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

        $cookieName = (string) config('localization.cookie', 'spanhaul_locale');

        // Persist the choice against the signed-in person too, so an importer
        // reading their updates in Chinese keeps Chinese on the next device.
        $this->rememberOnCustomer($request, $locale);
        $this->rememberOnStaff($request, $locale);

        return redirect()
            ->to($this->target($request))
            ->withCookie(cookie()->forever($cookieName, $locale, '/', null, true, true, false, 'Lax'));
    }

    /**
     * Where to send the reader back to: the page they were on, in this order —
     * an explicit relative `?next=` from the switcher, the referer when it is a
     * plain path on this same host, the session's previous URL, then '/'.
     *
     * Anything absolute or off-host is dropped: a crafted `next` must never turn
     * a language preference into an open redirect. `?lang=` is stripped from the
     * target so the return trip cannot re-pin the language of that one page over
     * the account preference the reader just saved.
     */
    private function target(Request $request): string
    {
        $root = rtrim((string) url('/'), '/');

        foreach ([$request->query('next'), $this->refererPath($request), url()->previous()] as $candidate) {
            $path = $this->safePath($candidate);
            if ($path !== null) {
                return $root.$path;
            }
        }

        return $root.'/';
    }

    private function refererPath(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '') {
            return null;
        }

        $parts = parse_url($referer);

        if (($parts['host'] ?? '') !== $request->getHost()) {
            return null;
        }

        return ($parts['path'] ?? '/').(($parts['query'] ?? '') !== '' ? '?'.$parts['query'] : '');
    }

    /** @return string|null a same-site path with no ?lang= left on it */
    private function safePath(mixed $candidate): ?string
    {
        if (! is_string($candidate) || $candidate === '') {
            return null;
        }

        $parts = parse_url($candidate);

        // Reject anything carrying a scheme/host: only a path is acceptable.
        if (($parts['scheme'] ?? '') !== '' || ($parts['host'] ?? '') !== '') {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (! str_starts_with($path, '/') || str_contains($path, '//') || str_contains($path, '\\')) {
            return null;
        }

        if (str_starts_with($path, '/language/')) {
            return null;
        }

        $query = [];
        parse_str($parts['query'] ?? '', $query);
        unset($query['lang']);
        $qs = http_build_query($query);

        return $path.($qs !== '' ? '?'.$qs : '');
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
