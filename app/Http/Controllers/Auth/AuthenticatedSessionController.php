<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\UsePortalIdentity;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'company' => null,
        ]);
    }

    /**
     * A company's own sign-in page, shown with that company's name, logo and
     * colour. Unknown or suspended companies get a 404, never a half page.
     */
    public function companyLogin(\App\Models\Company $company): Response
    {
        abort_unless($company->status === 'active', 404);

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'company' => [
                'name' => $company->name,
                'slug' => $company->slug,
                'brand_color' => $company->brand_color ?: '#16324F',
                'logo_data' => $company->logo_data,
            ],
            'manifestUrl' => '/'.$company->slug.'/manifest.webmanifest',
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Which portal this sign-in belongs to. The browser may already be
        // signed in on the other one, and this is what keeps the two apart.
        UsePortalIdentity::record($request);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session — on this portal only.
     *
     * One session cookie carries all three portals, so signing out of one must
     * not sign the browser out of the others. The other portals' identities are
     * lifted out first, the guard is cleared, and they are put back afterwards;
     * Laravel's session guard is the wrong shape for that on its own.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $portal = UsePortalIdentity::portalFor($request->getHost());
        $identities = [];

        if ($request->hasSession()) {
            $identities = (array) $request->session()->pull(UsePortalIdentity::SESSION_KEY, []);
            if ($portal !== null) {
                unset($identities[$portal]);
            }
        }

        Auth::guard('web')->logout();

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        if ($identities !== []) {
            $request->session()->put(UsePortalIdentity::SESSION_KEY, $identities);
        }

        return redirect('/');
    }
}
