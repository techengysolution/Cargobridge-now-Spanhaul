<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BatchResource;
use App\Models\ShipmentBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * v1 shipment batches. Same tenancy rule as packages: queries are bound to
 * the credential's company, and a foreign reference is a plain 404.
 */
class BatchController extends Controller
{
    /**
     * GET /api/v1/batches — this company's batches, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');

        $batches = ShipmentBatch::query()
            ->where('company_id', $credential->company_id)
            ->withCount('packages')
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return BatchResource::collection($batches)->response();
    }

    /**
     * GET /api/v1/batches/{ref} — look up by batch reference.
     */
    public function show(Request $request, string $ref): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');

        $batch = ShipmentBatch::query()
            ->where('company_id', $credential->company_id)
            ->where('reference', $ref)
            ->withCount('packages')
            ->first();

        if ($batch === null) {
            throw new NotFoundHttpException();
        }

        return BatchResource::make($batch)->response();
    }
}
