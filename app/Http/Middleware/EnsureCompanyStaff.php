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
        if ($user?->isPlatformOwner()) {
            return redirect()->route('owner.dashboard');
        }
        abort_unless($user?->company_id && $user->company?->status === 'active', 403, 'This shipping-company account is not active.');
        return $next($request);
    }
}
