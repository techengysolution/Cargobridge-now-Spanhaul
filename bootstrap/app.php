<?php

use App\Http\Middleware\AddContentSecurityPolicy;
use App\Http\Middleware\ConfigurableLocale;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureApiAuthenticated;
use App\Http\Middleware\EnsureApiScope;
use App\Http\Middleware\ConfineClearingAgent;
use App\Http\Middleware\ConfineToInternalPortals;
use App\Http\Middleware\EnsureCompanyStaff;
use App\Http\Middleware\EnsureCustomerAuthenticated;
use App\Http\Middleware\EnsurePlatformOwner;
use App\Http\Middleware\EnsureCapability;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PruneZiggyFromPublicHosts;
use App\Http\Middleware\TrackPublicEngagement;
use App\Http\Middleware\UsePortalIdentity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

$app = Application::configure(basePath: dirname(__DIR__))
->withRouting(
            web: __DIR__.'/../routes/web.php',
            api: __DIR__.'/../routes/api.php',
            commands: __DIR__.'/../routes/console.php',
            health: '/up',
        )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(AddSecurityHeaders::class);
        // Anonymous browsers on the marketing/customer hosts must never see
        // the internal route table (PruneZiggyFromPublicHosts); the CSP runs
        // report-only until /csp-report logs prove the policy is right; and
        // first-party page analytics need the same host list as the pruning,
        // so all three share one gate by design.
        $middleware->append(PruneZiggyFromPublicHosts::class);
        $middleware->append(TrackPublicEngagement::class);
        $middleware->append(AddContentSecurityPolicy::class);
        // Last, so the customer guard and the session are already resolved and
        // an account-level language preference (or a ?lang= link) can win over
        // the browser default before any view, mail or JSON is rendered.
        $middleware->append(ConfigurableLocale::class);
        // Runs after StartSession and before HandleInertiaRequests, so the user
        // Inertia shares is the one signed in on the portal being served.
        $middleware->web(append: [
            UsePortalIdentity::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        // …and positioned right after the session starts, before authentication.
        // Laravel runs its priority middleware first: 'auth' is one of them, so a
        // middleware that merely sits in the web group runs after the guest has
        // already been redirected to a sign-in page — before its own portal's
        // identity could be restored.
        $middleware->appendToPriorityList(
            \Illuminate\Session\Middleware\StartSession::class,
            UsePortalIdentity::class,
        );
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp', 'webhooks/paystack', 'csp-report']);
        // NOTE: this closure runs before the config repository exists, so the
        // name is a literal rather than config('localization.cookie') — keep the
        // two in step if the cookie is ever renamed.
        //
        // The language cookie holds a two-letter display preference and nothing
        // else, so it stays readable outside the encryption envelope. That is not
        // tidiness for its own sake: base64-of-encrypted JSON is exactly the shape
        // that quietly breaks (a) a cookie read from a cache/CDN edge, (b) a
        // hand-written ?lang= style link, and (c) any non-Laravel consumer of the
        // same value. Everything sensitive still rides on the encrypted session.
        $middleware->encryptCookies(except: ['spanhaul_locale']); // must equal config('localization.cookie')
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
            // The company-owned half of the gate: staff.role decides what a
            // role can EVER reach; staff.can applies this company's tightening
            // on top (StaffPermissions / the Team screen's area switches).
            'staff.can' => EnsureCapability::class,
            'customer.auth' => EnsureCustomerAuthenticated::class,
            'internal.portal' => ConfineToInternalPortals::class,
            // A clearing agent is confined to the customs worklist: the port is
            // their job, and the rest of the company's books are not.
            'agent.scope' => ConfineClearingAgent::class,
            // Customer-system API (docs/INTEGRATION-PLAN.md): resolve the
            // Bearer credential, then enforce its explicit scope grants.
            'api.auth' => EnsureApiAuthenticated::class,
            'api.scope' => EnsureApiScope::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A 419 on a login POST is almost always a stale form - a cached or
        // restored login page resubmitted after the token rotated (often by
        // the login that already succeeded). Never show the bare 419 page:
        // authenticated users go to their dashboard, everyone else gets a
        // fresh form with a hint instead of an error wall.
        // The framework maps TokenMismatchException to a 419 HttpException
        // before custom renderers run, so accept both shapes here.
        $exceptions->render(function (\Throwable $exception, Request $request) {
            $isCsrf = $exception instanceof TokenMismatchException
                || ($exception instanceof HttpException && $exception->getStatusCode() === 419);

            if ($isCsrf && $request->is('login') && $request->isMethod('post')) {
                if (Auth::guard('web')->check()) {
                    return redirect()->intended(route('dashboard', absolute: false));
                }

                return redirect('/login')->with('status', 'Your session expired while the form was open. Please sign in again.');
            }
        });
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
