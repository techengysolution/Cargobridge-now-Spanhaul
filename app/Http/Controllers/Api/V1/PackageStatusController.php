<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StatusHistoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * v1 package status history. The package is resolved first (so a reference
 * from another company is a plain 404 like any unknown reference), then its
 * history comes back oldest first — the order a customer system wants to
 * replay the journey.
 */
class PackageStatusController extends Controller
{
    /**
     * GET /api/v1/packages/{ref}/statuses — the StatusHistory rows for the
     * package, oldest first.
     */
    public function show(Request $request, string $ref): JsonResponse
    {
        $package = PackageRefResolver::resolve($request, $ref);

        // reorder(): the histories() relation ships with ->latest('created_at')
        // for the portal's newest-first timeline; the API replays the journey,
        // so it wants oldest first.
        $histories = $package->histories()
            ->reorder()
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return StatusHistoryResource::collection($histories)->response();
    }
}
