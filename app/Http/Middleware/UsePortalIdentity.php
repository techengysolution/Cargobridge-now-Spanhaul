<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * One browser, three portals, three people.
 *
 * The three portals live on three hosts — control (owner), freight (staff) and
 * track (importers) — but they share one session cookie on the parent domain,
 * because that is what lets the owner preview a staff or importer view and come
 * back. One cookie means one `web` guard, and one guard meant one signed-in
 * user: signing into the control portal silently replaced the staff sign-in,
 * and the next visit to the other portal was answered with a 403 that looked
 * like a permissions problem but was really a lost identity.
 *
 * So each portal gets its own slot in that one session. On a portal host this
 * works out who is signed in *here* and points the guard at that person:
 *
 *   • signed in for this portal      → leave them; they were noted when they
 *                                      signed in, so a trip to another portal
 *                                      and back lands on them again
 *   • not signed in here, but this
 *     browser is signed in elsewhere → this host is signed out: its own sign-in
 *                                      page, never a 403, and never somebody
 *                                      else's account
 *   • nobody signed in anywhere      → nothing to do; the portal behaves as it
 *                                      always has
 *
 * The slots hold ids of people who really did sign in on this browser, and each
 * portal only ever restores a user who belongs to it — a company user cannot be
 * restored on the owner host, and the owner cannot be restored as staff. The
 * confinement rules are untouched; only the identity bookkeeping changed.
 *
 * "Remember me" is deliberately left to Laravel's own cookie, with one
 * exception: on a host where somebody else is signed in, that cookie is ignored
 * for the request, because it belongs to the browser rather than to a portal and
 * would otherwise sign the remembered person back in on the wrong one.
 */
class UsePortalIdentity
{
    /** Where the per-portal signed-in user ids live in the session. */
    public const SESSION_KEY = 'portal_identities';

    /**
     * Session keys that mean a preview is in progress. The identity being served
     * is chosen by the preview, not by this middleware.
     */
    private const PREVIEW_KEYS = [
        'support_owner_id',
        'customer_preview_owner_id',
        'customer_preview_staff_id',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $portal = self::portalFor($request->getHost());

        // The tracking host holds no User identity at all — importers are
        // recognised by their phone in the session — so nothing here applies to
        // it, and the public hosts are left untouched for the same reason.
        if ($portal === null || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();

        foreach (self::PREVIEW_KEYS as $key) {
            if ($session->has($key)) {
                return $next($request);
            }
        }

        $guard = Auth::guard('web');
        $slot = $guard->getName();
        $identities = (array) $session->get(self::SESSION_KEY, []);
        $slotId = $session->get($slot);

        // Is the one shared slot currently holding a person this browser signed
        // in on a *different* portal? Then that is not this host's identity.
        $slotIsAnotherPortals = false;

        foreach ($identities as $otherPortal => $id) {
            if ($otherPortal !== $portal && (int) $id === (int) $slotId) {
                $slotIsAnotherPortals = true;

                break;
            }
        }

        // 1. Whoever the guard is serving now — their own sign-in on this host,
        //    the newest of the two — unless the slot is the other portal's
        //    person, who must not be served here.
        //
        //    …AND unless that account does not belong to this portal at all.
        //    Owner, 29 September 2026: *"When ever a new update happens and I try
        //    opening the freight portal, now, it rather open the control portal.
        //    … It should open the freight portal. That alone."* This is where that
        //    came from. The owner's own console account can be typed into the
        //    freight sign-in form — it is the same email and password he uses
        //    everywhere — and once the one shared session slot held him, every
        //    request to the staff address served him as an authenticated owner:
        //    the staff screens saw an owner in the staff portal and sent him to
        //    his console, so the freight app opened the control portal, and went
        //    on opening it every time (measured, not reasoned about: see
        //    PortalStaysOnItsHostTest). An account is now served on a host only
        //    when it belongs there; anything else falls through to 2 and 3, which
        //    is "this host does not know you" — its own sign-in page.
        $current = $guard->user();

        //    "Does not belong here" means THE OTHER PORTAL'S ACCOUNT, not
        //    "an account that is not a company member": an owner is not staff
        //    and a company member is not the owner, and those two crossings are
        //    what this rule is about. Anything else the guard may be holding is
        //    left exactly as it was, so the screens that already answer for it
        //    (the permission middleware, with its 403) keep answering for it.
        $belongsToAnotherPortal = $current && (
            ($portal === 'owner' && ! $current->isPlatformOwner())
            || ($portal === 'staff' && $current->isPlatformOwner())
        );

        $servesHere = $current && $current->is_active !== false && ! $belongsToAnotherPortal;

        if ($servesHere && ! $slotIsAnotherPortals) {
            // The session's slot records the person signed in on the portal
            // used last; point it at this host's person. The guard then loads
            // them lazily, exactly as it does on any ordinary request — no
            // login(), so no session id churn and no second "Authenticated"
            // event.
            if ((int) $slotId !== (int) $current->getAuthIdentifier()) {
                $session->put($slot, $current->getAuthIdentifier());
            }

            self::record($request);

            return $next($request);
        }

        // 2. The browser is signed in on the other portal, but this one
        //    remembers somebody of its own: put them back in this host's slot.
        if (isset($identities[$portal])) {
            $user = User::find($identities[$portal]);

            if ($user && $user->is_active && self::fits($user, $portal)) {
                $session->put($slot, $user->getAuthIdentifier());
                $guard->forgetUser();

                return $next($request);
            }

            // The account has since gone, been deactivated, or stopped belonging
            // to this portal, so the note is stale: drop it.
            unset($identities[$portal]);
            $session->put(self::SESSION_KEY, $identities);
        }

        // 3. Nobody is signed in on this portal, so this host is signed out —
        //    even though the browser may be signed in on another one.
        $signedInElsewhere = $current !== null || $slotId !== null || $identities !== [];

        if ($session->has($slot)) {
            $session->forget($slot);
        }

        // With somebody else signed in, "remember me" must not be consulted:
        // the guard falls back to it whenever the slot is empty, which would
        // sign the remembered person back in here a moment later. Ignored for
        // this request only — the cookie itself is left alone, so it still
        // works on the portal it belongs to. On a browser with nobody signed
        // in, it is left to work exactly as Laravel intends.
        if ($signedInElsewhere && $request->cookies->has($guard->getRecallerName())) {
            $request->cookies->remove($guard->getRecallerName());
        }

        $guard->forgetUser();

        if (array_key_exists($portal, $identities)) {
            unset($identities[$portal]);
            $session->put(self::SESSION_KEY, $identities);
        }

        return $next($request);
    }

    /**
     * Note that this browser is signed in on this host's portal.
     *
     * Called at sign-in as well as on every portal request: a person who signs
     * in and immediately opens another portal never makes a second request to
     * the one they just signed into, so remembering them lazily would lose them.
     */
    public static function record(Request $request): void
    {
        $portal = self::portalFor($request->getHost());
        $user = $request->user();

        if ($portal === null || ! $user || ! $request->hasSession() || ! self::fits($user, $portal)) {
            return;
        }

        $identities = (array) $request->session()->get(self::SESSION_KEY, []);

        if (($identities[$portal] ?? null) !== $user->id) {
            $identities[$portal] = $user->id;
            $request->session()->put(self::SESSION_KEY, $identities);
        }
    }

    /**
     * Hand somebody back to THIS host's own front door.
     *
     * The last thing a portal screen does with an account that belongs to
     * another portal. It used to be `redirect()->route('owner.dashboard')` in
     * the staff dashboard and in EnsureCompanyStaff — a correct-looking line
     * that made the staff address a door to the control panel, which is what the
     * owner met on 29 September 2026 (*"it rather open the control portal … Fix
     * this once and for all"*).
     *
     * A relative '/login' cannot leave the host it was asked on, so this class
     * and its call sites now have no way to cross an address between them. The
     * guard is logged out first — on this browser, for this portal only —
     * because the sign-in page is behind the `guest` middleware and an
     * authenticated browser would be turned straight back round to the dashboard
     * and bounce for ever. The other portals keep their own slots, so the console
     * is still signed in when this happens on the staff address.
     */
    public static function stepAside(string $message): RedirectResponse
    {
        Auth::guard('web')->logout();

        return redirect('/login')->with('status', $message);
    }

    /** Which portal a host serves, or null for everything else. */
    public static function portalFor(?string $host): ?string
    {
        $host = strtolower(explode(':', (string) $host)[0]);

        if ($host === strtolower((string) config('portals.owner_domain'))) {
            return 'owner';
        }

        if ($host === strtolower((string) config('portals.staff_domain'))) {
            return 'staff';
        }

        return null;
    }

    /** Whether this person may be signed in on this portal. */
    private static function fits(User $user, string $portal): bool
    {
        return $portal === 'owner'
            ? $user->isPlatformOwner()
            : ! $user->isPlatformOwner() && $user->company_id !== null;
    }
}
