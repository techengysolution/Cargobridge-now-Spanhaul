<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A clearing agent sees the customs worklist and nothing else.
 *
 * Clearing agents are not the company's staff: they are the third party who
 * clears the cargo at Tema. They need to record what is happening at the port,
 * and they must not see the company's packages, its importers, its money, or
 * anybody else's consignments — including other agents'.
 *
 * So the company's own team signs in as usual, and an agent account is confined
 * to the two routes that are their job: the worklist and recording a stage.
 * Everything else on the staff host answers with the worklist and a sentence
 * explaining why, rather than a 403 wall.
 *
 * Which consignments they see is decided in the controller (only those assigned
 * to them), not here: this middleware decides *which screens*, the controller
 * decides *which rows*.
 */
class ConfineClearingAgent
{
    /**
     * The routes an agent may use. Everything else on the staff host is closed
     * to them. Signing out, the profile screen and the health check all live
     * outside the staff group, so they are unaffected.
     */
    private const ALLOWED_ROUTES = [
        'clearance.index',
        'clearance.advance',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'clearing_agent') {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        return redirect()
            ->route('clearance.index')
            ->with('error', __('Your clearing-agent login is limited to the customs worklist.'));
    }
}
