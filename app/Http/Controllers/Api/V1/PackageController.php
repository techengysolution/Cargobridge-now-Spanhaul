<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PackageResource;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * v1 packages endpoints. Both routes are scoped: the credential's company
 * is the only company the queries ever touch, so a reference belonging to
 * another company is indistinguishable from a reference that does not
 * exist (both are a plain 404).
 */
class PackageController extends Controller
{
    /**
     * GET /api/v1/packages — this company's packages, newest first.
     *
     * Query params: status (exact current_status), method (exact
     * shipping_method), per_page (default 20, max 100).
     */
    public function index(Request $request): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');

        $packages = Package::query()
            ->where('company_id', $credential->company_id)
            ->when($request->query('status'), fn ($query, $status) => $query->where('current_status', $status))
            ->when($request->query('method'), fn ($query, $method) => $query->where('shipping_method', $method))
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return PackageResource::collection($packages)->response();
    }

    /**
     * GET /api/v1/packages/{ref} — look up by internal_package_id or
     * courier_tracking_number, whichever the customer's system holds.
     */
    public function show(Request $request, string $ref): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');

        $package = Package::query()
            ->where('company_id', $credential->company_id)
            ->where(function ($query) use ($ref) {
                $query->where('internal_package_id', $ref)
                    ->orWhere('courier_tracking_number', $ref);
            })
            ->first();

        if ($package === null) {
            throw new NotFoundHttpException();
        }

        return PackageResource::make($package)->response();
    }
}
