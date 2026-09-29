<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        /* See DashboardController: an owner on the staff address is answered by
           the staff address — never by a jump to the control panel. */
        if ($user?->isPlatformOwner()) {
            return UsePortalIdentity::stepAside(__('That account belongs to the platform console, not the staff portal. Sign in here with a staff account.'));
        }
        abort_unless($user?->company_id && $user->company?->status === 'active', 403, 'This shipping-company account is not active.');
        return $next($request);
    }
}
