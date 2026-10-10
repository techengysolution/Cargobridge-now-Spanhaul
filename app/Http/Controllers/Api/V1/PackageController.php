<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PackageResource;
use App\Models\Customer;
use App\Models\Package;
use App\Models\StatusHistory;
use App\Services\PackageWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * v1 packages endpoints. Both routes are scoped: the credential's company
 * is the only company the queries ever touch, so a reference belonging to
 * another company is indistinguishable from a reference that does not
 * exist (both are a plain 404).
 *
 * Slice 9 adds the limited write surface: registering expected cargo and
 * correcting it while it is still expected. Both go through the same
 * PackageWorkflowService the portals use, so an API package is a normal
 * package — same events, same audit, same portal view. Status is never
 * writable: the journey is proved in the warehouse, not by a caller.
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
        return PackageResource::make(PackageRefResolver::resolve($request, $ref))->response();
    }

    /**
     * POST /api/v1/packages — register expected cargo (scope write:packages).
     *
     * The external twin of the importer portal's registration: the same
     * PackageWorkflowService::createExpected, the same validations, and the
     * same claim rules for a number the warehouse already holds. The caller
     * is the company's own system, so the importer is referenced by
     * customer_code instead of a portal session.
     */
    public function store(Request $request, PackageWorkflowService $workflow): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');
        $company = $credential->company;

        $data = $request->validate([
            'customer_code' => ['required', 'string', 'max:100'],
            'courier_tracking_number' => ['required', 'string', 'max:100'],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'description' => ['required', 'string', 'max:2000'],
            'expected_quantity' => ['nullable', 'integer', 'min:1'],
            'expected_weight' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
        ]);

        // Company-scoped: a code from another company is the same 404 as a
        // missing one — the resolver's contract, extended to importers.
        $customer = Customer::query()
            ->where('company_id', $company->id)
            ->where('customer_code', $data['customer_code'])
            ->first();

        abort_unless($customer, 404, 'Unknown importer.');

        $tracking = trim((string) $data['courier_tracking_number']);

        /* The portal's three outcomes, carried over: cargo the warehouse
           already holds unowned is claimed by whoever registers it; the
           same cargo already in this importer's account is idempotent; a
           number owned by a different importer is a conflict — and the
           answer names no importer, only the fact of the clash. */
        $existing = Package::query()
            ->where('company_id', $company->id)
            ->where('courier_tracking_number', $tracking)
            ->first();

        if ($existing) {
            if ($existing->customer_id === null) {
                $workflow->claimUnowned($existing, $customer, 'registered the tracking number via the company API');

                return PackageResource::make($existing->fresh())->response()->setStatusCode(201);
            }

            if ((int) $existing->customer_id === (int) $customer->id) {
                return PackageResource::make($existing)->response();
            }

            return response()->json([
                'error' => 'tracking_number_conflict',
                'message' => 'This tracking number is already registered to a different importer in your company.',
            ], 409);
        }

        $package = $workflow->createExpected([
            'customer_id' => $customer->id,
            'company_id' => $company->id,
            'courier_tracking_number' => $tracking,
            'shipping_method' => $data['shipping_method'],
            'description' => $data['description'],
            'expected_quantity' => $data['expected_quantity'] ?? null,
            'expected_weight' => $data['expected_weight'] ?? null,
            'shipping_mark' => $customer->currentShippingMark($company),
            'quantity_unit' => 'cartons',
        ]);

        return PackageResource::make($package->fresh())->response()->setStatusCode(201);
    }

    /**
     * PUT /api/v1/packages/{ref} — correct a package while it is still
     * expected (scope write:packages).
     *
     * The external twin of the importer portal's edit: the same window
     * (until the warehouse has the carton), the same fields, the same
     * per-company uniqueness rule, and the same history line. Partial
     * update — only the fields sent are changed. Status is never writable.
     */
    public function update(Request $request, string $ref): JsonResponse
    {
        $package = PackageRefResolver::resolve($request, $ref);

        // The portal's rule, carried over: once the warehouse has the carton
        // the record is the warehouse's. Anything past package_expected 422s.
        abort_unless(
            $package->current_status === 'package_expected',
            422,
            'The warehouse has this carton now; its details are the warehouse record.'
        );

        $data = $request->validate([
            'courier_tracking_number' => ['sometimes', 'string', 'max:100'],
            'shipping_method' => ['sometimes', Rule::in(['air', 'sea'])],
            'description' => ['sometimes', 'string', 'max:2000'],
            'expected_quantity' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'expected_weight' => ['sometimes', 'nullable', 'numeric', 'min:0.01', 'max:100000'],
        ]);

        if ($data === []) {
            return response()->json([
                'error' => 'no_fields',
                'message' => 'Send at least one field to correct.',
            ], 422);
        }

        if (array_key_exists('courier_tracking_number', $data)) {
            $tracking = trim((string) $data['courier_tracking_number']);
            $clash = Package::query()
                ->where('company_id', $package->company_id)
                ->where('courier_tracking_number', $tracking)
                ->where('id', '!=', $package->id)
                ->exists();
            abort_if($clash, 422, 'This tracking number is already registered in your company.');
            $data['courier_tracking_number'] = $tracking;
        }

        $package->update($data);

        // The same audit line the portal writes for an importer's correction.
        // previous == new, so the event outbox (rightly) stays quiet.
        StatusHistory::create([
            'company_id' => $package->company_id,
            'package_id' => $package->id,
            'previous_status' => $package->current_status,
            'new_status' => $package->current_status,
            'location' => 'Customer API edit',
            'note' => 'Importer corrected details via the company API',
            'changed_by' => null,
            'source' => 'customer',
            'created_at' => now(),
        ]);

        return PackageResource::make($package->fresh())->response();
    }
}
