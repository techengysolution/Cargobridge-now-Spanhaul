<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isPlatformOwner()) {
            return $next($request);
        }

        // The user can reach the control portal while still inside a staff or
        // customer preview session — via the browser back button, a bookmark,
        // or the installed home-screen "Control" app icon (which opens
        // control. → /dashboard). In that state the session is authenticated
        // as the previewed user, so the owner check above would normally 403.
        //
        // Instead of a bare 403, restore the real platform owner from the
        // preview state (support_owner_id / customer_preview_owner_id) and let
        // the request proceed, so *any* navigation back to the control panel
        // "returns to owner" gracefully.
        $ownerId = $request->session()->get('support_owner_id')
            ?? $request->session()->get('customer_preview_owner_id');

        $owner = $ownerId
            ? User::where('role', 'system_admin')->find($ownerId)
            : null;

        if (! $owner) {
            abort(403);
        }

        $request->session()->forget([
            'support_owner_id',
            'support_company_id',
            'support_staff_name',
            'customer_phone_digits',
            'customer_preview_owner_id',
            'customer_preview_company_id',
        ]);

        Auth::login($owner);
        $request->session()->regenerate();

        return $next($request);
    }
}
