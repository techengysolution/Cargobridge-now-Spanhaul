<?php

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Services\ActivityLogger;
use App\Support\BatchCargo;
use App\Services\ConsolidationAiService;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consolidations: one importer's packages grouped into a single chargeable
 * unit, priced by cubic metre (CBM).
 *
 * The company decides whether to consolidate at all. When it does, several
 * tracking numbers travel and are billed as one big package.
 */
class ConsolidationController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status');
        $shipment = (string) $request->query('shipment');

        /* The owner, 30 September 2026: "I still can't see how to add those groups
           to a batch or shipment." He was right — this list said nothing about
           where a group was travelling, so the only way to load one was to open
           it and scroll past the money. The list now carries that state per row,
           offers the action itself, and can be filtered down to the groups still
           waiting for a shipment: the worklist a desk actually needs. */
        $waitingForShipment = fn ($query) => $query->whereHas(
            'packages',
            fn ($packages) => $packages->whereNull('shipment_batch_id')
        );

        return Inertia::render('Consolidations/Index', [
            'consolidations' => Consolidation::query()
                ->with([
                    'customer:id,name,customer_code',
                    'creator:id,name',
                    /* Only the three columns the row needs, so a page of groups
                       stays two queries and not twenty. */
                    'packages' => fn ($query) => $query->select('id', 'consolidation_id', 'shipment_batch_id'),
                    'packages.batch:id,reference,shipping_method',
                ])
                ->withCount('packages')
                ->when(in_array($status, Consolidation::STATUSES, true), fn ($q) => $q->where('status', $status))
                ->when($shipment === 'unassigned', $waitingForShipment)
                ->latest()
                ->paginate(20)
                ->withQueryString()
                ->through(function (Consolidation $consolidation): Consolidation {
                    $consolidation->setAttribute('settlement_status', $consolidation->settlementStatus());
                    $consolidation->setAttribute('outstanding_amount', $consolidation->outstandingAmount());
                    $consolidation->setAttribute('bill_status', $consolidation->billStatus());

                    /* Where this group is: on one shipment, on several, or
                       nowhere yet — and how many of its cartons are still to be
                       loaded. The same facts the group's own page reads, from
                       the same records, computed in one place. */
                    $onShipments = $consolidation->packages
                        ->filter(fn ($package) => $package->shipment_batch_id !== null)
                        ->map(fn ($package) => $package->batch)
                        ->filter()
                        ->unique('id')
                        ->map(fn (ShipmentBatch $batch) => [
                            'id' => $batch->id,
                            'reference' => $batch->reference,
                            'shipping_method' => $batch->shipping_method,
                        ])
                        ->values()
                        ->all();

                    $unchosen = $consolidation->packages->whereNull('shipment_batch_id')->count();

                    $consolidation->setAttribute('on_shipments', $onShipments);
                    $consolidation->setAttribute('unchosen_count', $unchosen);
                    $consolidation->setAttribute('shipment_state', $unchosen === 0 && $onShipments !== []
                        ? 'all'
                        : ($unchosen === $consolidation->packages->count() ? 'none' : 'partly'));

                    return $consolidation;
                }),
            'filters' => ['status' => $status, 'shipment' => $shipment],
            /* The strip at the top of the list: how many groups are still waiting
               for a shipment, across the whole book and not just this page. */
            'unassignedCount' => Consolidation::query()->where($waitingForShipment)->count(),
            'canAssign' => in_array($request->user()->role, ['company_admin', 'china_warehouse'], true),
        ]);
    }

    /**
     * The shipments a group could go on whole, as JSON — for the pickers that
     * open over a list instead of on the group's own page.
     *
     * One reading of the rule (BatchCargo), so a group loaded from the Bills
     * list, from its own page, or from a shipment cannot disagree about what is
     * allowed or about what the importer stated.
     */
    public function shipmentOptions(Request $request, Consolidation $consolidation): JsonResponse
    {
        abort_unless($consolidation->company_id === $request->user()->company_id, 403);

        $packages = $consolidation->packages;

        return response()->json([
            'group' => [
                'id' => $consolidation->id,
                'reference' => $consolidation->reference,
                'customer' => $consolidation->customer?->name,
            ],
            'unchosen' => $packages->whereNull('shipment_batch_id')->count(),
            'can_assign' => in_array($request->user()->role, ['company_admin', 'china_warehouse'], true),
            'choices' => $this->shipmentChoices($consolidation),
        ]);
    }

    /**
     * Created from the Packages page bulk bar. Every selected package must
     * belong to this company, to one importer, and to no other consolidation.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $packages = Package::with('customer')
            ->whereIn('id', $data['ids'])
            ->get();

        if ($packages->count() !== count(array_unique($data['ids']))) {
            return back()->with('error', __('Some of the selected packages could not be found.'));
        }

        if ($packages->contains(fn (Package $package) => $package->consolidation_id)) {
            return back()->with('error', __('A selected package is already grouped. Remove it from its consolidation first.'));
        }

        // A consolidation is one physical movement, so its members must be
        // at the same stage. Different statuses means different journeys.
        if ($packages->pluck('current_status')->unique()->count() !== 1) {
            return back()->with('error', __('Packages must be at the same status to form one consolidation.'));
        }

        $customers = $packages->pluck('customer_id')->unique()->values();

        if ($customers->count() !== 1 || $customers->first() === null) {
            return back()->with('error', __('Select packages of one importer — a consolidation is charged to a single importer.'));
        }

        $consolidation = DB::transaction(function () use ($packages, $customers, $request): Consolidation {
            // A company that prices in dollars gets its own rate on the bill
            // straight away, so the office is not retyping two figures every
            // time. Both stay editable on the bill itself.
            $company = $request->user()->company;

            $consolidation = Consolidation::create([
                'company_id' => $company->id,
                'customer_id' => $customers->first(),
                'reference' => 'CONS-'.strtolower(Str::random(6)),
                'total_cbm' => 0,
                'status' => 'draft',
                'created_by' => $request->user()->id,
                'rate_currency' => $company->billsInDollars() ? 'USD' : 'GHS',
                'rate_per_cbm' => $company->billsInDollars() ? $company->usd_rate_per_cbm : null,
                'fx_rate' => $company->billsInDollars() ? $company->ghs_per_usd : null,
            ]);

            $consolidation->update(['reference' => sprintf('CONS-%05d', $consolidation->id)]);

            $packages->each(fn (Package $package) => $package->update(['consolidation_id' => $consolidation->id]));

            $consolidation->update(['total_cbm' => $consolidation->computedCbm()]);

            return $consolidation;
        });

        $this->activity->record('consolidation.created', $consolidation,
            "Grouped {$packages->count()} packages of {$consolidation->customer?->name} as {$consolidation->reference}.",
            companyId: $consolidation->company_id);

        return redirect()
            ->route('consolidations.show', $consolidation)
            ->with('success', __(':count packages grouped as :reference.', ['count' => $packages->count(), 'reference' => $consolidation->reference]));
    }

    public function show(Request $request, Consolidation $consolidation): Response
    {
        $canManageFinance = in_array($request->user()->role, ['company_admin', 'ghana_operations'], true);

        return Inertia::render('Consolidations/Show', [
            'consolidation' => $consolidation->load(['customer:id,name,customer_code,phone,email', 'creator:id,name', 'billSender:id,name']),
            'packages' => $consolidation->packages()->orderBy('courier_tracking_number')->get()->each->append('cbm'),
            'computedCbm' => $consolidation->computedCbm(),
            'computedCharge' => $consolidation->computedCharge(),
            'settlement' => [
                'charge' => $consolidation->finalCharge(),
                'paid' => (float) $consolidation->amount_paid,
                'outstanding' => $consolidation->outstandingAmount(),
                'status' => $consolidation->settlementStatus(),
                'bill_status' => $consolidation->billStatus(),
                'due_at' => $consolidation->bill_due_at,
                'sent_at' => $consolidation->bill_sent_at,
                'sent_by' => $consolidation->billSender?->name,
                'last_reminder_at' => $consolidation->last_payment_reminder_at,
            ],
            'payments' => $consolidation->importerPayments()
                ->latest()->limit(20)->get(['id', 'reference', 'amount', 'currency', 'status', 'channel', 'paid_at', 'refunded_amount', 'refunded_at', 'created_at']),
            // The owner asked how a group advances. Two journeys share this
            // page, so both are handed to the screen explicitly: the bill's
            // steps, and where the cartons have actually got to.
            /* Where this group is: on one shipment, on several, or nowhere yet
               — plus the shipments it could go on whole (the owner's
               "assign a consolidated goods to a shipment batch", 29 Sep 2026). */
            'shipment' => [
                'batches' => $consolidation->packages()
                    ->whereNotNull('shipment_batch_id')
                    ->with('batch:id,reference,shipping_method,status')
                    ->get()
                    ->pluck('batch')
                    ->filter()
                    ->unique('id')
                    ->map(fn (ShipmentBatch $batch) => [
                        'id' => $batch->id,
                        'reference' => $batch->reference,
                        'shipping_method' => $batch->shipping_method,
                        'status' => $batch->status,
                    ])
                    ->values()
                    ->all(),
                'unchosen' => $consolidation->packages()->whereNull('shipment_batch_id')->count(),
                'choices' => $this->shipmentChoices($consolidation),
                'can_assign' => in_array($request->user()->role, ['company_admin', 'china_warehouse'], true),
            ],
            'progress' => $consolidation->billingProgress(),
            'cargo' => $consolidation->cargoProgress(),
            'canManageFinance' => $canManageFinance,
            'paystack' => [
                'enabled' => app(PaystackService::class)->configured(),
                'company_connected' => $consolidation->company?->paystack_connection_status === 'connected'
                    && $consolidation->company?->paystack_mode === app(PaystackService::class)->mode(),
                'mode' => app(PaystackService::class)->mode(),
            ],
        ]);
    }

    public function update(Request $request, Consolidation $consolidation): RedirectResponse
    {
        $data = $request->validate([
            'rate_per_cbm' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rate_currency' => ['nullable', Rule::in(['GHS', 'USD'])],
            // A dollar quote is meaningless without the rate that turns it
            // into what the importer owes, so it is required with one.
            'fx_rate' => ['nullable', 'numeric', 'gt:0', 'max:1000', 'required_if:rate_currency,USD'],
            'charge_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'total_cbm' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'currency' => ['nullable', Rule::in(['GHS', 'USD'])],
            'amount_paid' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'payment_note' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $role = $request->user()->role;
        $pricingKeys = ['rate_per_cbm', 'rate_currency', 'fx_rate', 'charge_amount', 'total_cbm', 'currency', 'notes'];
        $financeKeys = ['amount_paid', 'payment_note'];
        $pricingTouched = collect($pricingKeys)->contains(fn (string $key) => array_key_exists($key, $data));
        $financeTouched = collect($financeKeys)->contains(fn (string $key) => array_key_exists($key, $data));
        abort_if($pricingTouched && ! in_array($role, ['company_admin', 'china_warehouse'], true), 403);
        if ($pricingTouched && $consolidation->status === 'confirmed') {
            throw ValidationException::withMessages([
                'charge_amount' => 'This bill is confirmed and its customer charge is frozen. Create an authorised correction workflow rather than changing the issued amount.',
            ]);
        }
        abort_if($financeTouched && ! in_array($role, ['company_admin', 'ghana_operations'], true), 403);
        if ($financeTouched && $consolidation->importerPayments()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages([
                'amount_paid' => 'A Paystack checkout is still pending. Verify its result before recording a manual payment, to prevent duplicate collection.',
            ]);
        }

        $consolidation->fill([
            'rate_per_cbm' => $data['rate_per_cbm'] ?? $consolidation->rate_per_cbm,
            'rate_currency' => $data['rate_currency'] ?? $consolidation->rate_currency,
            'fx_rate' => $data['fx_rate'] ?? $consolidation->fx_rate,
            'charge_amount' => $data['charge_amount'] ?? $consolidation->charge_amount,
            'currency' => $data['currency'] ?? $consolidation->currency,
            'amount_paid' => $data['amount_paid'] ?? $consolidation->amount_paid,
            'payment_note' => array_key_exists('payment_note', $data) ? $data['payment_note'] : $consolidation->payment_note,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $consolidation->notes,
        ]);

        // A manual CBM wins over the carton math until the operator asks to
        // recompute from dimensions.
        if (array_key_exists('total_cbm', $data) && $data['total_cbm'] !== null) {
            $consolidation->total_cbm = round((float) $data['total_cbm'], 3);
            $consolidation->cbm_overridden = abs((float) $data['total_cbm'] - $consolidation->computedCbm()) > 0.0005;
        }

        $paid = (float) $consolidation->amount_paid;
        $charge = $consolidation->finalCharge();
        if (array_key_exists('amount_paid', $data)
            && $paid !== (float) $consolidation->getOriginal('amount_paid')
            && blank($data['payment_note'] ?? $consolidation->payment_note)) {
            throw ValidationException::withMessages([
                'payment_note' => 'Add the verified receipt or correction reason whenever the recorded payment changes.',
            ]);
        }
        $gatewayPaid = (float) $consolidation->importerPayments()
            ->whereIn('status', ['success', 'part_refunded', 'refunded'])
            ->get()
            ->sum(fn ($payment) => (float) $payment->amount - (float) $payment->refunded_amount);
        if ($paid < $gatewayPaid) {
            throw ValidationException::withMessages([
                'amount_paid' => 'The total cannot be lower than payments Paystack has already confirmed.',
            ]);
        }
        if ($paid > 0 && $consolidation->status !== 'confirmed') {
            throw ValidationException::withMessages([
                'amount_paid' => 'Confirm the consolidation for billing before recording a payment.',
            ]);
        }
        if ($paid > 0 && $charge === null) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Set the customer charge before recording a payment.',
            ]);
        }
        if ($charge !== null && $paid > $charge) {
            throw ValidationException::withMessages([
                'amount_paid' => 'The recorded payment cannot exceed the confirmed charge.',
            ]);
        }

        $consolidation->paid_at = $charge !== null && ($charge <= 0 || $paid >= $charge) ? now() : null;
        if (array_key_exists('amount_paid', $data) && $paid !== (float) $consolidation->getOriginal('amount_paid')) {
            // Cash, mobile money or a transfer keyed in at the counter: this is
            // the day that money arrived, whether or not it cleared the bill.
            $consolidation->last_payment_at = now();
        }
        $consolidation->save();

        $this->activity->record(
            array_key_exists('amount_paid', $data) ? 'consolidation.settlement_updated' : 'consolidation.updated',
            $consolidation,
            array_key_exists('amount_paid', $data)
                ? "Updated payment status for {$consolidation->reference} to {$consolidation->settlementStatus()}."
                : "Updated pricing for {$consolidation->reference}.",
            [
                'charge' => $consolidation->finalCharge(),
                'amount_paid' => (float) $consolidation->amount_paid,
                'outstanding' => $consolidation->outstandingAmount(),
            ],
            companyId: $consolidation->company_id,
        );

        return back()->with('success', __('Consolidation pricing and settlement saved.'));
    }

    /** Recompute the volume from the members' carton dimensions. */
    /**
     * Put a whole consolidated group on a shipment, in one action.
     *
     * The owner, 29 September 2026: *"we should be able to assign a consolidated
     * goods to a shipment batch"* — and, when one carton of the group is not
     * ready, *"refuse the whole group and name the carton."*
     *
     * So this asks BatchCargo::refusalsFor() first and, if anything is wrong,
     * moves NOTHING and says which carton and why — never a partial move that
     * leaves two screens disagreeing about where a box is.
     */
    public function attachToBatch(Request $request, Consolidation $consolidation): RedirectResponse
    {
        abort_unless($consolidation->company_id === $request->user()->company_id, 403);

        $data = $request->validate([
            'shipment_batch_id' => ['required', 'integer'],
        ]);

        $batch = ShipmentBatch::where('company_id', $consolidation->company_id)
            ->find($data['shipment_batch_id']);

        if (! $batch) {
            return back()->withErrors(['shipment_batch_id' => __('That shipment could not be found.')]);
        }

        $packages = $consolidation->packages()->get();

        if ($packages->isEmpty()) {
            return back()->withErrors(['shipment_batch_id' => __('This group has no cartons in it yet.')]);
        }

        /* The same rule from the group's own end (see ShipmentBatchController):
           the importer's stated method leads, the warehouse may insist after
           being warned, and if it does, the cartons' records follow the
           shipment. */
        $insisting = $request->boolean('insist');
        $mismatches = BatchCargo::methodMismatches($batch, $packages);

        /* What does not bend is named FIRST. A carton that is not ready, or one
           that is already on another shipment, is a different answer from the
           method question — and the method prompt must never hide it. */
        $refusals = BatchCargo::refusalsFor($batch, $packages, true);

        if ($refusals !== []) {
            return back()->withErrors([
                'shipment_batch_id' => __('Nothing was moved. :reasons', ['reasons' => implode(' ', $refusals)]),
            ]);
        }

        if ($mismatches->isNotEmpty() && ! $insisting) {
            return back()->withErrors([
                'shipment_batch_id' => __('Nothing was moved. :reason Load the group anyway if the warehouse decides it travels with this shipment — its cartons will follow it.', [
                    'reason' => BatchCargo::groupMethodSentence($batch, $consolidation, $mismatches),
                ]),
            ]);
        }

        $changed = [];

        DB::transaction(function () use ($packages, $batch, $mismatches, &$changed): void {
            $packages->each(fn (Package $package) => $package->update(['shipment_batch_id' => $batch->id]));

            /* Asked what the records should say after an override, the owner
               chose: the carton follows the shipment. The carton really is
               travelling this way now; a record that says otherwise lies to the
               documents, so it changes and the change is written down. */
            foreach ($mismatches as $package) {
                $changed[] = $package->internal_package_id ?: $package->courier_tracking_number;
                $package->update(['shipping_method' => $batch->shipping_method]);
            }
        });

        $this->activity->record('consolidation.attached_to_shipment', $consolidation,
            "Added group {$consolidation->reference} ({$packages->count()} package(s)) to shipment {$batch->reference}."
                .($changed === [] ? '' : ' Method changed to '.strtoupper((string) $batch->shipping_method).' on '.count($changed).' carton(s) the importer had stated differently: '.implode(', ', $changed).'.'),
            companyId: $consolidation->company_id);

        return back()->with('success', __(':count package(s) of :group added to :reference.', [
            'count' => $packages->count(),
            'group' => $consolidation->reference,
            'reference' => $batch->reference,
        ]));
    }

    /**
     * The shipments this group could go on whole — for the picker on the group's page.
     *
     * @return array<int, array<string, mixed>>
     */
    private function shipmentChoices(Consolidation $consolidation): array
    {
        $packages = $consolidation->packages;

        return ShipmentBatch::query()
            ->where('company_id', $consolidation->company_id)
            ->where('status', '!=', 'closed')
            ->latest()
            ->limit(50)
            ->get()
            ->map(function (ShipmentBatch $batch) use ($packages, $consolidation): array {
                /* Two questions, and the owner's 30 September 2026 rule keeps
                   them apart: does this shipment fit the group in every way that
                   does not bend (received, free, open)? — and does the method
                   agree? A method that does not agree is no longer a "no": it is
                   a warning the desk may override, so the shipment is still
                   offered, marked, and sorted behind the ones that agree. */
                $refusals = BatchCargo::refusalsFor($batch, $packages, true);
                $mismatches = BatchCargo::methodMismatches($batch, $packages);

                return [
                    'id' => $batch->id,
                    'reference' => $batch->reference,
                    'shipping_method' => $batch->shipping_method,
                    'status' => $batch->status,
                    'origin' => $batch->origin,
                    'destination' => $batch->destination,
                    // Fit is decided by the same rule that will run on submit.
                    'can_take_this_group' => $refusals === [],
                    'why_not' => $refusals,
                    'agrees' => $mismatches->isEmpty(),
                    /* What the importer stated, so the row can SAY whose method
                       this is instead of marking the row and leaving the reader
                       to guess. Absent groups state nothing. */
                    'declared_method' => strtolower((string) $packages->first()?->shipping_method),
                    'against_method' => $mismatches->count(),
                    'against_sentence' => $mismatches->isEmpty()
                        ? null
                        : BatchCargo::groupMethodSentence($batch, $consolidation, $mismatches),
                ];
            })
            ->values()
            /* The importer's word first: shipments that agree come before the
               ones the desk would have to overrule. */
            ->sortBy(fn (array $choice) => [$choice['can_take_this_group'] ? 0 : 1, $choice['agrees'] ? 0 : 1])
            ->values()
            ->all();
    }

    public function recompute(Consolidation $consolidation): RedirectResponse
    {
        $consolidation->update([
            'total_cbm' => $consolidation->computedCbm(),
            'cbm_overridden' => false,
        ]);

        return back()->with('success', __('Volume recomputed from the packages\' dimensions.'));
    }

    public function confirm(Consolidation $consolidation): RedirectResponse
    {
        $charge = $consolidation->finalCharge();
        if ($charge === null) {
            throw ValidationException::withMessages([
                'charge_amount' => 'Set a rate or final charge before confirming this consolidation for billing.',
            ]);
        }

        $consolidation->update([
            'status' => 'confirmed',
            // Freeze the customer-facing amount, even when it originated
            // from CBM × rate. Issued bills cannot be silently recalculated.
            'charge_amount' => $charge,
            'confirmed_at' => now(),
            'bill_due_at' => $consolidation->bill_due_at ?? now()->addDays(7)->toDateString(),
            'paid_at' => $charge <= 0 ? now() : null,
        ]);

        $this->activity->record('consolidation.confirmed', $consolidation,
            "Confirmed {$consolidation->reference} for billing.",
            companyId: $consolidation->company_id);

        return back()->with('success', $consolidation->reference.' confirmed.');
    }

    public function removePackage(Consolidation $consolidation, Package $package): RedirectResponse
    {
        if ($consolidation->status !== 'draft') {
            throw ValidationException::withMessages(['consolidation' => 'Packages cannot be removed after the customer bill is confirmed.']);
        }
        abort_unless($package->consolidation_id === $consolidation->id, 422, 'That package is not in this consolidation.');

        $package->update(['consolidation_id' => null]);

        if (! $consolidation->cbm_overridden) {
            $consolidation->update(['total_cbm' => $consolidation->computedCbm()]);
        }

        return back()->with('success', $package->courier_tracking_number.' removed from the group.');
    }

    public function aiSuggest(Request $request, ConsolidationAiService $ai): JsonResponse
    {
        $company = $request->user()->company;
        $suggestions = $ai->suggest($company, 30);

        // Optionally enrich first few with Gemini explanation if enabled
        if (config('ai.enabled') && $request->boolean('explain')) {
            $suggestions = $suggestions->map(function ($s) use ($ai) {
                $s['ai_explanation'] = $ai->explainWithGemini($s);
                return $s;
            });
        }

        return response()->json([
            'suggestions' => $suggestions,
            'count' => $suggestions->count(),
            'total_packages_ready' => \App\Models\Package::where('company_id', $company->id)->whereNull('consolidation_id')->whereNotNull('customer_id')->where('current_status', 'received_verified_china')->count(),
            'ai_enabled' => (bool) config('ai.enabled'),
        ]);
    }

    /** Ungrouping deletes the consolidation and frees every member package. */
    public function destroy(Consolidation $consolidation): RedirectResponse
    {
        if ($consolidation->status === 'confirmed') {
            throw ValidationException::withMessages([
                'consolidation' => 'A confirmed customer bill cannot be ungrouped. Preserve it for the shared China–Ghana finance record.',
            ]);
        }
        if ((float) $consolidation->amount_paid > 0) {
            throw ValidationException::withMessages([
                'consolidation' => 'This consolidation has a recorded payment and cannot be ungrouped. Correct the payment first.',
            ]);
        }

        $reference = $consolidation->reference;

        DB::transaction(function () use ($consolidation): void {
            $consolidation->packages()->update(['consolidation_id' => null]);
            $consolidation->delete();
        });

        return redirect()
            ->route('consolidations.index')
            ->with('success', $reference.' deleted. Its packages are separate again.');
    }
}
