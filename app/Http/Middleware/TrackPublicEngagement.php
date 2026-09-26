<?php

namespace App\Http\Middleware;

use App\Models\PageView;
use Throwable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-party page analytics for the public hosts — the website (service
 * address), the tracking host and the old cargo address — so funnel questions
 * can be answered without a third-party tracker, a cookie banner, or any
 * per-visitor storage:
 *
 * - page views are counted as daily aggregates per path/referrer/utm combo —
 *   no IP addresses, no user identifiers;
 * - first-touch UTM parameters and the landing path are parked in one
 *   readable cookie so a lead form filled days later still knows which post
 *   it came from; MarketingController merges the cookie when the form itself
 *   did not carry the values.
 *
 * Both the full page load and the Inertia partial-navigation (X-Inertia)
 * count as a view of the page the visitor landed on, which is exactly what
 * an SPA page-view means.
 */
class TrackPublicEngagement
{
    public const COOKIE = 'spanhaul_utm_v1';

    public function handle(Request $request, Closure $next): Response
    {
        $isPublic = in_array($request->getHost(), $this->publicHosts(), true);

        if ($isPublic && $request->isMethod('GET')) {
            // Queued rather than attached directly, so the web group's
            // AddQueuedCookiesToResponse encrypts it like every other cookie
            // and EncryptCookies can read it back on the next visit.
            try {
                $this->rememberFirstTouch($request);
            } catch (Throwable $exception) {
                report($exception); // analytics must never break a page view
            }
        }

        $response = $next($request);

        if ($isPublic && $this->counts($request, $response)) {
            try {
                $this->record($request);
            } catch (Throwable $exception) {
                // A broken counter must never break a page view — including
                // the window between deploying this code and running its
                // migration ("no such table: page_views"). Correctness of
                // the counter itself is enforced by the feature tests, which
                // migrate first and assert on the stored row.
                report($exception);
            }
        }

        return $response;
    }

    private function counts(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() !== 200 || ! $request->isMethod('GET')) {
            return false;
        }

        // Framework probes and offline fallbacks are not content views.
        $path = trim($request->path(), '/');
        if (in_array($path, ['up', 'health', 'offline', 'robots.txt', 'sitemap.xml'], true)) {
            return false;
        }

        $type = $response->headers->get('Content-Type', '');

        return str_contains($type, 'html') || $request->header('X-Inertia') !== null;
    }

    private function record(Request $request): void
    {
        $referrer = (string) $request->headers->get('referer', '');
        $referrerHost = $referrer !== '' ? (parse_url($referrer, PHP_URL_HOST) ?: '') : '';

        $key = [
            'viewed_on' => now()->toDateString(),
            'path' => mb_substr('/'.trim($request->path(), '/'), 0, 190),
            'referrer_host' => mb_substr((string) $referrerHost, 0, 120),
            'utm_source' => mb_substr((string) $request->query('utm_source', ''), 0, 100),
            'utm_medium' => mb_substr((string) $request->query('utm_medium', ''), 0, 100),
            'utm_campaign' => mb_substr((string) $request->query('utm_campaign', ''), 0, 100),
        ];
        $key['dedupe_hash'] = md5(implode('|', [
            $key['path'], $key['referrer_host'],
            $key['utm_source'], $key['utm_medium'], $key['utm_campaign'],
        ]));

        $lookup = ['viewed_on' => $key['viewed_on'], 'dedupe_hash' => $key['dedupe_hash']];
        $row = PageView::where($lookup)->first();
        if ($row) {
            $row->increment('views');

            return;
        }

        try {
            PageView::create($key + ['views' => 1]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Two concurrent first views of the same key: fold into the row
            // that won the race instead of failing the visitor's request.
            PageView::where($lookup)->increment('views');
        }
    }

    /**
     * Remember the first campaign that brought this visitor, for 30 days.
     * Subsequent touches never overwrite the first one.
     */
    private function rememberFirstTouch(Request $request): void
    {
        if ($request->cookie(self::COOKIE) !== null) {
            return; // already attributed
        }

        $utm = array_filter([
            'utm_source' => $request->query('utm_source'),
            'utm_medium' => $request->query('utm_medium'),
            'utm_campaign' => $request->query('utm_campaign'),
            'utm_content' => $request->query('utm_content'),
        ], fn ($v) => is_string($v) && $v !== '');

        if ($utm === []) {
            return; // nothing to attribute
        }

        $utm['landing_page'] = '/'.trim($request->path(), '/');
        $utm['recorded_at'] = now()->toIso8601String();

        Cookie::queue(Cookie::make(
            self::COOKIE,
            json_encode($utm, JSON_UNESCAPED_SLASHES),
            60 * 24 * 30,
            '/',
            null,
            $request->isSecure(),
            false, // readable by JS on purpose: none of it is a secret
            false,
            'Lax',
        ));
    }

    /** @return list<string> */
    /**
     * Only the hosts that carry the marketing surface. The service address was on
     * this list while it mirrored the marketing pages; it serves the staff portal
     * now, and a warehouse counting stock should not read as a prospect browsing.
     */
    private function publicHosts(): array
    {
        return array_values(array_filter([
            // The website lives on the service address (owner, 26 Sep 2026) and
            // the tracking host is public too — both are read by people who have
            // not signed in, on phones, over mobile data.
            config('portals.legacy_domain'),
            config('portals.customer_domain'),
            config('portals.old_domain'),
        ]));
    }
}
