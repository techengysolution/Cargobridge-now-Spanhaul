<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PortalRedirectController extends Controller
{
    public function ownerHome(Request $request): RedirectResponse
    {
        return $request->user() ? redirect()->route('owner.dashboard') : redirect()->route('owner.login');
    }

    public function staffHome(Request $request): RedirectResponse
    {
        return $request->user() ? redirect()->route('dashboard') : redirect()->route('staff.login');
    }

    public function staffLogin(): RedirectResponse
    {
        return redirect()->away('https://'.config('portals.staff_domain').'/login');
    }

    public function ownerLegacy(): RedirectResponse
    {
        return redirect()->away('https://'.config('portals.owner_domain').'/dashboard');
    }

    public function customerLegacy(): RedirectResponse
    {
        return redirect()->away('https://'.config('portals.customer_domain'));
    }
}
