<?php

namespace App\Http\Controllers;

use App\Models\ShipmentBatch;
use App\Models\StatusHistory;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShipmentBatchController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Batches/Index', [
            'batches' => ShipmentBatch::withCount('packages')->withSum('packages', 'actual_weight')->latest()->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:50', Rule::unique('shipment_batches')->where('company_id', $companyId)],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'estimated_loading_at' => ['nullable', 'date'],
            'estimated_departure_at' => ['nullable', 'date'],
            'estimated_arrival_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $data += ['company_id' => $companyId, 'created_by' => $request->user()->id, 'status' => 'open_for_assignment'];
        ShipmentBatch::create($data);
        return back()->with('success', 'Shipment batch created.');
    }

    public function advance(Request $request, ShipmentBatch $shipmentBatch, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        $statuses = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];
        $current = array_search($shipmentBatch->status, $statuses, true);
        $user = $request->user();
        if ($user->isChinaWarehouseStaff() && in_array($shipmentBatch->status, ['in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'], true)) {
            abort(403, 'Ghana operations must handle the remaining shipment stages.');
        }
        if ($user->isGhanaOperationsStaff() && ! in_array($shipmentBatch->status, ['in_transit', 'arrived_ghana', 'customs_clearance', 'released'], true)) {
            abort(403, 'China operations must complete departure before Ghana can update this shipment.');
        }
        $next = $statuses[min(($current === false ? 0 : $current) + 1, count($statuses) - 1)];

        $messageCount = DB::transaction(function () use ($shipmentBatch, $next, $workflow, $notifications, $request): int {
            $previous = $shipmentBatch->status;
            $shipmentBatch->update(['status' => $next]);
            StatusHistory::create([
                'company_id' => $shipmentBatch->company_id,
                'shipment_batch_id' => $shipmentBatch->id,
                'previous_status' => $previous,
                'new_status' => $next,
                'location' => $shipmentBatch->origin,
                'changed_by' => $request->user()->id,
                'created_at' => now(),
            ]);

            $packageStatus = match ($next) {
                'loaded' => 'loaded_for_shipment',
                'departed_china' => 'departed_china',
                'in_transit' => 'in_transit',
                'arrived_ghana' => 'arrived_ghana',
                'customs_clearance' => 'customs_clearance',
                // Goods cleared and sitting at the Ghana warehouse: this is the
                // step that tells an importer their cargo is ready to collect.
                'released' => 'ready_for_collection',
                default => null,
            };
            if (! $packageStatus) { return 0; }

            $packages = $shipmentBatch->packages()->with('customer')
                ->whereNotIn('current_status', ['delivered', 'collected', 'cancelled'])->get();
            $packages->each(fn ($package) => $workflow->transition(
                $package, $packageStatus, $shipmentBatch->destination, null, 'batch_status_update', false
            ));
            return $notifications->sendBatchStatus($shipmentBatch->fresh(), $packages);
        });

        return back()->with('success', "Batch advanced to ".str_replace('_', ' ', $next).". {$messageCount} customer notification(s) generated.");
    }
}
