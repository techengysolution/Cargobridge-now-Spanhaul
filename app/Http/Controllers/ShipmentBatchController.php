<?php

namespace App\Http\Controllers;

use App\Models\Package;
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

    /**
     * Attach the day's received cargo to a batch in one action.
     *
     * Staff group everything the warehouse has physically received (for the
     * batch's air/sea method) onto the shipment, exactly like folding the
     * day's packing list into one consignment. Only packages that are
     * received, verified and not already on another shipment are picked up.
     */
    public function attach(Request $request, ShipmentBatch $shipmentBatch): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_if($shipmentBatch->status === 'closed', 422, 'A closed shipment can no longer take cargo.');

        $eligible = Package::where('company_id', $shipmentBatch->company_id)
            ->whereNull('shipment_batch_id')
            ->where('shipping_method', $shipmentBatch->shipping_method)
            ->where('current_status', 'received_verified_china')
            ->get();

        abort_if($eligible->isEmpty(), 422, 'There are no received '.strtoupper($shipmentBatch->shipping_method)." packages waiting to be loaded. Receive them on the receiving desk first.");

        $eligible->each(fn (Package $package) => $package->update(['shipment_batch_id' => $shipmentBatch->id]));

        return back()->with('success', count($eligible).' received package(s) attached to '.$shipmentBatch->reference.'.');
    }

    /**
     * Create a shipment directly from a hand-picked group of received packages.
     *
     * Staff tick the packages on the Packages page and choose "New shipment",
     * so a batch always starts from real received cargo rather than being
     * created empty and filled in afterwards.
     */
    public function storeFromSelection(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'reference' => ['required', 'string', 'max:50', Rule::unique('shipment_batches')->where('company_id', $companyId)],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'estimated_loading_at' => ['nullable', 'date'],
            'estimated_departure_at' => ['nullable', 'date'],
            'estimated_arrival_at' => ['nullable', 'date'],
        ]);

        $packages = Package::where('company_id', $companyId)->whereIn('id', $data['ids'])->get();
        abort_if($packages->isEmpty(), 404);

        $batch = ShipmentBatch::create([
            'company_id' => $companyId,
            'created_by' => $request->user()->id,
            'reference' => $data['reference'],
            'shipping_method' => $data['shipping_method'],
            'origin' => $data['origin'],
            'destination' => $data['destination'],
            'estimated_loading_at' => $data['estimated_loading_at'] ?? null,
            'estimated_departure_at' => $data['estimated_departure_at'] ?? null,
            'estimated_arrival_at' => $data['estimated_arrival_at'] ?? null,
            'status' => 'open_for_assignment',
        ]);

        $packages->each(fn (Package $package) => $package->update(['shipment_batch_id' => $batch->id]));

        return back()->with('success', 'Shipment '.$batch->reference.' created with '.$packages->count().' received package(s).');
    }

    public function update(Request $request, ShipmentBatch $shipmentBatch): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_if($shipmentBatch->status === 'closed', 422, 'A closed shipment can no longer be edited.');

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:50'],
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'estimated_loading_at' => ['nullable', 'date'],
            'estimated_departure_at' => ['nullable', 'date'],
            'estimated_arrival_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $shipmentBatch->update($data);
        return back()->with('success', 'Shipment updated.');
    }

    public function destroy(Request $request, ShipmentBatch $shipmentBatch): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_if($shipmentBatch->packages()->count() > 0, 422, 'This shipment still has packages on it. Remove them first.');

        $shipmentBatch->delete();
        return back()->with('success', 'Shipment deleted.');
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

        $messageCount = $this->applyBatchStatus($shipmentBatch, $next, $workflow, $notifications, $request);

        return back()->with('success', "Batch advanced to ".str_replace('_', ' ', $next).". {$messageCount} customer notification(s) generated.");
    }

    /**
     * Set a batch to an exact status (not just the next one), updating its
     * packages and queueing the consolidated customer notification.
     */
    public function setStatus(Request $request, ShipmentBatch $shipmentBatch, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);

        $data = $request->validate(['status' => ['required', \Illuminate\Validation\Rule::in(self::BATCH_STATUSES)]]);
        $next = $data['status'];
        $user = $request->user();

        $ghanaStages = ['arrived_ghana', 'customs_clearance', 'released', 'closed'];
        $chinaStages = ['loading', 'loaded', 'departed_china', 'in_transit'];
        if ($user->isChinaWarehouseStaff() && in_array($next, $ghanaStages, true)) {
            abort(403, 'Ghana operations must handle the remaining shipment stages.');
        }
        if ($user->isGhanaOperationsStaff() && in_array($next, $chinaStages, true)) {
            abort(403, 'China operations must complete departure before Ghana can update this shipment.');
        }

        $messageCount = $this->applyBatchStatus($shipmentBatch, $next, $workflow, $notifications, $request);

        return back()->with('success', "Shipment set to ".str_replace('_', ' ', $next).". {$messageCount} customer notification(s) generated.");
    }

    private const BATCH_STATUSES = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];

    private function applyBatchStatus(ShipmentBatch $shipmentBatch, string $next, PackageWorkflowService $workflow, CustomerNotificationService $notifications, Request $request): int
    {
        return DB::transaction(function () use ($shipmentBatch, $next, $workflow, $notifications, $request): int {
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
                'released' => 'ready_for_collection',
                default => null,
            };
            if (! $packageStatus) {
                return 0;
            }

            $packages = $shipmentBatch->packages()->with('customer')
                ->whereNotIn('current_status', ['delivered', 'collected', 'cancelled'])->get();
            $packages->each(fn ($package) => $workflow->transition(
                $package, $packageStatus, $shipmentBatch->destination, null, 'batch_status_update', false
            ));

            return $notifications->sendBatchStatus($shipmentBatch->fresh(), $packages);
        });
    }
}
