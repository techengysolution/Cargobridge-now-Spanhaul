<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scope gate, applied after EnsureApiAuthenticated. Each credential carries
 * explicit grants in its scopes column; a credential that exists but was
 * never granted this scope is refused, not upgraded. New read surfaces
 * (invoices, batches) each get their own scope string when they ship.
 */
class EnsureApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $credential = $request->attributes->get('api.credential');

        if ($credential === null || ! $credential->hasScope($scope)) {
            return response()->json([
                'error' => 'insufficient_scope',
                'required_scope' => $scope,
                'message' => 'This credential does not have the required scope.',
            ], 403);
        }

        return $next($request);
    }
}
