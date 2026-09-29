<?php

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Support\BatchCargo;
use App\Support\CargoMeasure;
use App\Models\StatusHistory;
use App\Services\ActivityLogger;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use App\Support\PackageTotals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShipmentBatchController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * The carton count for a batch, as a correlated sub-select.
     *
     * A shipment's "items" are the cartons, not the package rows: one record
     * can hold several cartons, and the printed load manifest has always
     * totalled cartons. Counting only rows made a batch carrying 40 cartons
     * read as "7" beside a manifest that said 40 — the owner's "the batch
     * should show the real number of items added to it".
     */
    public static function cartonCountSelect(): array
    {
        return ['cartons_count' => Package::query()
            ->selectRaw(PackageTotals::cartonsSql())
            ->whereColumn('packages.shipment_batch_id', 'shipment_batches.id')];
    }

    /**
     * The volume on each shipment, beside the weight the list already sums.
     *
     * The owner, 29 September 2026, looking at a SEA shipment's card that showed
     * only "10.00 kg": *"prioritize cbm if the package is sea, and prioritize
     * weight of the package is air."* The list could not obey him without this
     * number — it was never queried. Same expression the package records use for
     * volume (Package::volumeExpression), so the list and the records agree.
     *
     * @return array<string, \Illuminate\Database\Query\Expression>
     */
    public static function cbmSumSelect(): array
    {
        return ['packages_sum_cbm' => Package::query()
            ->selectRaw('COALESCE(SUM('.Package::volumeExpression('packages').'), 0)')
            ->whereColumn('packages.shipment_batch_id', 'shipment_batches.id')];
    }

    public function index(Request $request): Response
    {
        $batches = ShipmentBatch::withCount('packages')
            ->addSelect(self::cartonCountSelect())
            ->addSelect(self::cbmSumSelect())
            ->withSum('packages', 'actual_weight')
            ->with([
                'histories' => fn ($query) => $query->with('changedBy:id,name')->latest('created_at'),
            ])
            ->latest()
            ->paginate(20);

        /* What each shipment on this page costs the platform, with the volume
           rebate applied to every package in it. Company admins and the
           platform owner only (the owner's rule: "Only shipping company admin
           and me"), and only for shipments that actually hold cargo — an empty
           shipment has no cost to show. */
        $costs = [];
        if ($request->user()->isCompanyAdmin()) {
            $company = $request->user()->company;
            $costs = app(\App\Services\PlatformCostService::class)->batchCostsBulk(
                $company,
                collect($batches->items())->filter(fn ($batch) => $batch->packages_count > 0)->values(),
            );
        }

        return Inertia::render('Batches/Index', [
            'batches' => $batches,
            'platformCosts' => $costs,
        ]);
    }

    /**
     * One shipment, opened: its cargo, importer by importer.
     *
     * The owner, 29 September 2026: *"When I press on a shipment batch it
     * should be able to open that batch and give me items of that batch."*
     *
     * The rows come from BatchCargo, which is also what the group action and
     * the tests read, so this screen cannot hold a different story from the
     * records. Totals lead with the measure the cargo is charged on — CBM for
     * a sea shipment, kilograms for an air one (CargoMeasure).
     */
    public function show(Request $request, ShipmentBatch $shipmentBatch): Response
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);

        $cargo = BatchCargo::of($shipmentBatch);

        return Inertia::render('Batches/Show', [
            'batch' => $shipmentBatch->load(['histories' => fn ($query) => $query->with('changedBy:id,name')->latest('created_at')]),
            'cargo' => $cargo,
            'leadMeasure' => CargoMeasure::primary($shipmentBatch->shipping_method),
            'canManage' => in_array($request->user()->role, ['company_admin', 'china_warehouse'], true),
            /* The groups that could still be added whole, so the office can
               load a container without walking each importer's page first. */
            'addableGroups' => $this->addableGroups($shipmentBatch),
            'documents' => [
                'manifest' => route('documents.manifest', $shipmentBatch),
                'manifest_pdf' => route('documents.manifest.pdf', $shipmentBatch),
            ],
        ]);
    }

    /**
     * The consolidations this shipment could take whole.
     *
     * A group is offered only when EVERY one of its packages clears the same
     * rule the picker uses — received and verified in China, no shipment yet,
     * this shipment's own air/sea method. Offering a group that would then be
     * refused wastes the desk's time, so the rule is applied here, once.
     *
     * @return array<int, array<string, mixed>>
     */
    private function addableGroups(ShipmentBatch $shipmentBatch): array
    {
        if ($shipmentBatch->status === 'closed') {
            return [];
        }

        return Consolidation::query()
            ->where('company_id', $shipmentBatch->company_id)
            ->with(['customer:id,name,customer_code', 'packages'])
            ->whereHas('packages')
            ->get()
            ->map(function (Consolidation $consolidation) use ($shipmentBatch): ?array {
                $packages = $consolidation->packages;
                if (BatchCargo::refusalsFor($shipmentBatch, $packages) !== []) {
                    return null;
                }

                $totals = PackageTotals::of($packages);

                return [
                    'id' => $consolidation->id,
                    'reference' => $consolidation->reference,
                    'customer' => $consolidation->customer?->name,
                    'customer_code' => $consolidation->customer?->customer_code,
                    'packages_count' => $packages->count(),
                    'cartons' => $totals['cartons'],
                    'weight' => $totals['weight'],
                    'cbm' => $totals['cbm'],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Put a whole consolidated group on this shipment, from the shipment's own page.
     *
     * The same rule and the same refusal as the group's page (one implementation,
     * in BatchCargo) — a container is loaded from either end without the two
     * screens disagreeing about what is allowed.
     */
    public function attachConsolidation(Request $request, ShipmentBatch $shipmentBatch, Consolidation $consolidation): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_unless($consolidation->company_id === $request->user()->company_id, 403);

        $packages = $consolidation->packages()->get();

        if ($packages->isEmpty()) {
            return back()->withErrors(['group' => __('This group has no cartons in it yet.')]);
        }

        $refusals = BatchCargo::refusalsFor($shipmentBatch, $packages);

        if ($refusals !== []) {
            return back()->withErrors(['group' => __('Nothing was moved. :reasons', ['reasons' => implode(' ', $refusals)])]);
        }

        DB::transaction(function () use ($packages, $shipmentBatch): void {
            $packages->each(fn (Package $package) => $package->update(['shipment_batch_id' => $shipmentBatch->id]));
        });

        $this->activity->record('shipment.group_added', $shipmentBatch,
            "Added group {$consolidation->reference} ({$packages->count()} package(s)) to {$shipmentBatch->reference}.",
            companyId: $shipmentBatch->company_id);

        return back()->with('success', __(':count package(s) of :group added to :reference.', [
            'count' => $packages->count(),
            'group' => $consolidation->reference,
            'reference' => $shipmentBatch->reference,
        ]));
    }

    /**
     * Take one carton off a shipment.
     *
     * The owner, 29 September 2026, when asked whether cargo may come off an
     * opened shipment: *"Yes — a carton, and a whole group."* A mistake must be
     * reversible without deleting the shipment and re-creating it, which would
     * lose its history.
     */
    public function detachPackage(Request $request, ShipmentBatch $shipmentBatch, Package $package): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_unless((int) $package->shipment_batch_id === (int) $shipmentBatch->id, 404);
        abort_if($shipmentBatch->status === 'closed', 422, 'A closed shipment cannot be changed.');

        $package->update(['shipment_batch_id' => null]);

        $this->activity->record('shipment.package_removed', $shipmentBatch,
            "Removed {$package->internal_package_id} ({$package->courier_tracking_number}) from {$shipmentBatch->reference}.",
            companyId: $shipmentBatch->company_id);

        return back()->with('success', __(':package taken off :reference.', [
            'package' => $package->internal_package_id ?: $package->courier_tracking_number,
            'reference' => $shipmentBatch->reference,
        ]));
    }

    /**
     * Take a whole consolidated group off a shipment, in one action.
     *
     * Only the cartons that are actually on THIS shipment move; if two cartons
     * of the group sit on another container, those are left where they are and
     * the desk is told how many moved.
     */
    public function detachConsolidation(Request $request, ShipmentBatch $shipmentBatch, Consolidation $consolidation): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_unless($consolidation->company_id === $request->user()->company_id, 403);
        abort_if($shipmentBatch->status === 'closed', 422, 'A closed shipment cannot be changed.');

        $onThisShipment = $consolidation->packages()
            ->where('shipment_batch_id', $shipmentBatch->id)
            ->get();

        abort_if($onThisShipment->isEmpty(), 404, 'That group has no cartons on this shipment.');

        $onThisShipment->each(fn (Package $package) => $package->update(['shipment_batch_id' => null]));

        $this->activity->record('shipment.group_removed', $shipmentBatch,
            "Removed group {$consolidation->reference} ({$onThisShipment->count()} package(s)) from {$shipmentBatch->reference}.",
            companyId: $shipmentBatch->company_id);

        return back()->with('success', __(':count package(s) of :group taken off :reference.', [
            'count' => $onThisShipment->count(),
            'group' => $consolidation->reference,
            'reference' => $shipmentBatch->reference,
        ]));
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
            'transit_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'estimated_arrival_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $data = $this->applyTransitDays($data);
        $data += ['company_id' => $companyId, 'created_by' => $request->user()->id, 'status' => 'open_for_assignment'];
        ShipmentBatch::create($data);

        return back()->with('success', __('Shipment batch created.'));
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

        $data = $request->validate([
            'ids' => ['sometimes', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $waiting = Package::where('company_id', $shipmentBatch->company_id)
            ->whereNull('shipment_batch_id')
            ->where('shipping_method', $shipmentBatch->shipping_method)
            ->where('current_status', 'received_verified_china');

        /* Two doors into the same rule. With no list, the desk is asking for
           everything the warehouse is holding — the day's received cargo, as
           before. With a list, the desk has picked the cartons itself, which is
           what the Shipments page offers: tick the packages, add them, no
           detour through another screen. Either way only received packages with
           no shipment, of this shipment's own air/sea method, move. */
        if (! empty($data['ids'])) {
            $ids = array_values(array_unique(array_map('intval', $data['ids'])));
            $eligible = (clone $waiting)->whereIn('id', $ids)->get();

            /* If one of the ticked packages cannot go on this shipment, the
               whole request is refused: attaching three of four and saying
               nothing is how cargo goes missing between two screens. */
            if ($eligible->count() !== count($ids)) {
                return back()->withErrors([
                    'ids' => __('One or more of those packages cannot go on this shipment. Only received '.strtoupper($shipmentBatch->shipping_method).' packages with no shipment can be added.'),
                ]);
            }

            $eligible->each(fn (Package $package) => $package->update(['shipment_batch_id' => $shipmentBatch->id]));

            return back()->with('success', $eligible->count().' package(s) added to '.$shipmentBatch->reference.'.');
        }

        $eligible = $waiting->get();

        abort_if($eligible->isEmpty(), 422, 'There are no received '.strtoupper($shipmentBatch->shipping_method).' packages waiting to be loaded. Receive them on the receiving desk first.');

        $eligible->each(fn (Package $package) => $package->update(['shipment_batch_id' => $shipmentBatch->id]));

        return back()->with('success', count($eligible).' received package(s) attached to '.$shipmentBatch->reference.'.');
    }

    /**
     * The packages this shipment could still take, for the picker on the
     * Shipments page.
     *
     * Same rule as attach(): received, verified, no shipment yet, this
     * shipment's own method, this company only. Returned as JSON because the
     * picker searches as the desk types and must never hold a stale list —
     * two operators working the same afternoon would otherwise both attach the
     * same carton, because both screens said it was free.
     */
    public function candidates(Request $request, ShipmentBatch $shipmentBatch): JsonResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);

        $search = trim((string) $request->query('q', ''));

        $query = Package::with('customer:id,name,customer_code')
            ->where('company_id', $shipmentBatch->company_id)
            ->whereNull('shipment_batch_id')
            ->where('shipping_method', $shipmentBatch->shipping_method)
            ->where('current_status', 'received_verified_china');

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('courier_tracking_number', 'like', $like)
                    ->orWhere('shipping_mark', 'like', $like)
                    ->orWhere('internal_package_id', 'like', $like)
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like));
            });
        }

        $packages = $query->orderByDesc('received_at')->orderByDesc('id')->limit(200)->get();

        return response()->json([
            'batch' => [
                'id' => $shipmentBatch->id,
                'reference' => $shipmentBatch->reference,
                'shipping_method' => $shipmentBatch->shipping_method,
                'status' => $shipmentBatch->status,
            ],
            'packages' => $packages->map(fn (Package $package) => [
                'id' => $package->id,
                'tracking' => $package->courier_tracking_number,
                'mark' => $package->shipping_mark,
                'customer' => $package->customer?->name,
                'customer_code' => $package->customer?->customer_code,
                'cartons' => PackageTotals::cartonsOf($package),
                'weight' => $package->actual_weight,
                'received_at' => $package->received_at,
            ])->values(),
            'total_waiting' => (int) (clone $query)->count(),
        ]);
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
            'transit_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'estimated_arrival_at' => ['nullable', 'date'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $packages = Package::where('company_id', $companyId)->whereIn('id', $ids)->get();

        if ($packages->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'Some selected packages could not be found.']);
        }
        if ($packages->contains(fn (Package $package) => $package->current_status !== 'received_verified_china')) {
            throw ValidationException::withMessages(['ids' => 'Only packages received and verified in China can start a new shipment.']);
        }
        if ($packages->contains(fn (Package $package) => $package->shipment_batch_id !== null)) {
            throw ValidationException::withMessages(['ids' => 'A selected package is already assigned to a shipment.']);
        }
        if ($packages->contains(fn (Package $package) => $package->shipping_method !== $data['shipping_method'])) {
            throw ValidationException::withMessages(['shipping_method' => 'Every selected package must use the shipment’s air or sea method.']);
        }

        $data = $this->applyTransitDays($data);
        $batch = DB::transaction(function () use ($companyId, $data, $packages, $request): ShipmentBatch {
            $batch = ShipmentBatch::create([
                'company_id' => $companyId,
                'created_by' => $request->user()->id,
                'reference' => $data['reference'],
                'shipping_method' => $data['shipping_method'],
                'origin' => $data['origin'],
                'destination' => $data['destination'],
                'estimated_loading_at' => $data['estimated_loading_at'] ?? null,
                'estimated_departure_at' => $data['estimated_departure_at'] ?? null,
                'transit_days' => $data['transit_days'] ?? null,
                'estimated_arrival_at' => $data['estimated_arrival_at'] ?? null,
                'status' => 'open_for_assignment',
            ]);

            Package::whereIn('id', $packages->pluck('id'))->update(['shipment_batch_id' => $batch->id]);

            return $batch;
        });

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
            'transit_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'estimated_arrival_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $shipmentBatch->update($this->applyTransitDays($data));

        return back()->with('success', __('Shipment updated.'));
    }

    public function destroy(Request $request, ShipmentBatch $shipmentBatch): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_if($shipmentBatch->packages()->count() > 0, 422, 'This shipment still has packages on it. Remove them first.');

        $shipmentBatch->delete();

        return back()->with('success', __('Shipment deleted.'));
    }

    public function advance(Request $request, ShipmentBatch $shipmentBatch, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);
        abort_if($shipmentBatch->status === 'closed', 422, 'This shipment is already closed.');

        $statuses = ShipmentBatch::STATUSES;
        $current = array_search($shipmentBatch->status, $statuses, true);
        $user = $request->user();
        if ($user->isChinaWarehouseStaff() && in_array($shipmentBatch->status, ['in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'], true)) {
            abort(403, 'Ghana operations must handle the remaining shipment stages.');
        }
        if ($user->isGhanaOperationsStaff() && ! in_array($shipmentBatch->status, ['in_transit', 'arrived_ghana', 'customs_clearance', 'released'], true)) {
            abort(403, 'China operations must complete departure before Ghana can update this shipment.');
        }
        $next = $statuses[min(($current === false ? 0 : $current) + 1, count($statuses) - 1)];

        $messageCount = $this->applyBatchStatus(
            $shipmentBatch,
            $next,
            $workflow,
            $notifications,
            $request,
            null,
            'stage_advance',
        );

        return back()->with('success', 'Batch advanced to '.str_replace('_', ' ', $next).". {$messageCount} customer notification(s) generated.");
    }

    /**
     * Set a batch to an exact status (not just the next one), updating its
     * packages and queueing the consolidated customer notification.
     */
    public function setStatus(Request $request, ShipmentBatch $shipmentBatch, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        abort_unless($shipmentBatch->company_id === $request->user()->company_id, 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(self::BATCH_STATUSES)],
            'correction_reason' => ['nullable', 'string', 'min:10', 'max:1000'],
        ]);
        $next = $data['status'];
        if ($next === $shipmentBatch->status) {
            throw ValidationException::withMessages(['status' => 'The shipment is already at that status.']);
        }

        $currentIndex = array_search($shipmentBatch->status, self::BATCH_STATUSES, true);
        $nextIndex = array_search($next, self::BATCH_STATUSES, true);
        $movingBackward = $currentIndex !== false && $nextIndex !== false && $nextIndex < $currentIndex;
        if ($movingBackward && blank($data['correction_reason'] ?? null)) {
            throw ValidationException::withMessages([
                'correction_reason' => 'Explain why this shipment and its packages must move backward.',
            ]);
        }

        $user = $request->user();

        $chinaStages = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit'];
        $ghanaStages = ['in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];
        if ($user->isChinaWarehouseStaff()
            && (! in_array($shipmentBatch->status, $chinaStages, true) || ! in_array($next, $chinaStages, true))) {
            abort(403, 'Ghana operations must handle the remaining shipment stages.');
        }
        if ($user->isGhanaOperationsStaff()
            && (! in_array($shipmentBatch->status, $ghanaStages, true) || ! in_array($next, $ghanaStages, true))) {
            abort(403, 'China operations must complete departure before Ghana can update this shipment.');
        }

        $messageCount = $this->applyBatchStatus(
            $shipmentBatch,
            $next,
            $workflow,
            $notifications,
            $request,
            $data['correction_reason'] ?? null,
            $movingBackward ? 'backward_correction' : 'exact_status_change',
        );

        $recorded = $movingBackward ? ' The correction reason was added to the audit trail.' : '';

        return back()->with('success', 'Shipment set to '.str_replace('_', ' ', $next).". {$messageCount} customer notification(s) generated.{$recorded}");
    }

    private const BATCH_STATUSES = ShipmentBatch::STATUSES;

    /**
     * If the admin registered a transit duration (days) and a departure date,
     * derive the estimated arrival automatically: departure + transit days.
     * A manually entered arrival date still wins if no departure date is set.
     */
    private function applyTransitDays(array $data): array
    {
        $days = isset($data['transit_days']) && $data['transit_days'] !== '' && $data['transit_days'] !== null
            ? (int) $data['transit_days']
            : null;
        $departure = isset($data['estimated_departure_at']) && $data['estimated_departure_at'] !== ''
            ? $data['estimated_departure_at']
            : null;

        if ($days !== null && $days > 0 && $departure) {
            try {
                $data['estimated_arrival_at'] = \Illuminate\Support\Carbon::parse($departure)->addDays($days)->toDateTimeString();
            } catch (\Throwable) {
                // Leave whatever arrival was supplied if the departure is invalid.
            }
        }

        return $data;
    }

    private function applyBatchStatus(
        ShipmentBatch $shipmentBatch,
        string $next,
        PackageWorkflowService $workflow,
        CustomerNotificationService $notifications,
        Request $request,
        ?string $note = null,
        string $source = 'staff',
    ): int {
        return DB::transaction(function () use ($shipmentBatch, $next, $workflow, $notifications, $request, $note, $source): int {
            $previous = $shipmentBatch->status;
            $shipmentBatch->update(['status' => $next]);
            StatusHistory::create([
                'company_id' => $shipmentBatch->company_id,
                'shipment_batch_id' => $shipmentBatch->id,
                'previous_status' => $previous,
                'new_status' => $next,
                'location' => $shipmentBatch->origin,
                'note' => $note,
                'source' => $source,
                'changed_by' => $request->user()->id,
                'created_at' => now(),
            ]);

            $packageStatus = match ($next) {
                'scheduled' => null, // packages stay received, but importer should know shipment is scheduled
                'loading' => null,
                'loaded' => 'loaded_for_shipment',
                'departed_china' => 'departed_china',
                'in_transit' => 'in_transit',
                'arrived_ghana' => 'arrived_ghana',
                'customs_clearance' => 'customs_clearance',
                'released' => 'ready_for_collection',
                'closed' => null, // closed is admin final, packages already ready/delivered
                default => null,
            };

            $packages = $shipmentBatch->packages()->with('customer')
                ->whereNotIn('current_status', ['delivered', 'collected', 'cancelled'])->get();

            if ($packageStatus) {
                $packages->each(fn ($package) => $workflow->transition(
                    $package, $packageStatus, $shipmentBatch->destination, null, 'batch_status_update', false
                ));
            }

            // Always notify importers when batch moves, even if package status unchanged (scheduled/loading)
            // This ensures importer knows their cargo is being prepared
            if ($packages->isEmpty()) {
                // Still return 0 if no packages, but batch history is recorded
                return 0;
            }

            return $notifications->sendBatchStatus($shipmentBatch->fresh(), $packages);
        });
    }
}
