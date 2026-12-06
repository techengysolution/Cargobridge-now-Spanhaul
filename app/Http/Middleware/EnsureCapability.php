<?php

namespace App\Http\Middleware;

use App\Services\StaffPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The second, company-owned half of the role gates: staff.role decides what a
 * role can ever reach; staff.can applies this company's tightening on top.
 */
class EnsureCapability
{
    public function __construct(
        private readonly StaffPermissions $permissions,
    ) {
    }

    public function handle(Request $request, Closure $next, string $capability): Response
    {
        $user = $request->user();

        abort_unless(
            $this->permissions->allows((int) $user?->company_id, $user?->role, $capability),
            403,
            'This area is turned off for your role in your company.',
        );

        return $next($request);
    }
}
