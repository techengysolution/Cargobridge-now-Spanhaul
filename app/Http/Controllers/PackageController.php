<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PackageAttachment;
use App\Services\ActivityLogger;
use App\Services\EtaPredictionService;
use App\Models\ShipmentBatch;
use App\Models\Warehouse;
use App\Services\PackageWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PackageController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(Request $request): Response
    {
        $company = $request->user()->company;
        $packages = $this->filteredPackages($request)
            ->with(['customer:id,company_id,name,customer_code,shipping_mark', 'warehouse:id,name,code', 'batch:id,reference'])
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Package $package): Package => $this->withCurrentShippingMark($package, $company));

        $awaitingOwner = Package::whereNull('customer_id')->whereIn('current_status', ['received_verified_china', 'unidentified_package'])->count();

        // One grouped count feeds every status tab so staff see the totals
        // up front, the same way the awaiting-owner badge always has.
        $perStatus = Package::query()
            ->selectRaw('current_status, count(*) as aggregate')
            ->groupBy('current_status')
            ->pluck('aggregate', 'current_status');

        $tabCounts = [
            'all' => (int) $perStatus->sum(),
            'package_expected' => (int) $perStatus->get('package_expected', 0),
            'received_verified_china' => (int) $perStatus->get('received_verified_china', 0),
            'in_transit' => (int) $perStatus->get('in_transit', 0),
            'arrived_ghana' => (int) $perStatus->get('arrived_ghana', 0),
            'delivered' => (int) $perStatus->get('delivered', 0),
        ];

        return Inertia::render('Packages/Index', [
            'packages' => $packages,
            'filters' => $request->only('search', 'status', 'method', 'awaiting_owner', 'from', 'to'),
            'awaitingOwner' => $awaitingOwner,
            'tabCounts' => $tabCounts,
            'customers' => $this->customerOptions($company),
            'batches' => ShipmentBatch::where('company_id', (int) $request->user()->company_id)->whereNotIn('status', ['closed'])->orderByDesc('id')->get(['id', 'reference']),
        ]);
    }

    /** Download every package matching the visible list filters as an Excel-friendly CSV. */
    public function export(Request $request): StreamedResponse
    {
        $company = $request->user()->company;
        $query = $this->filteredPackages($request)
            ->with(['customer:id,company_id,name,customer_code,shipping_mark', 'warehouse:id,name,code', 'batch:id,reference']);

        $filename = 'spanhaul-packages-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query, $company): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }

            // UTF-8 BOM keeps names and symbols readable when staff open the file in Excel.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Internal package ID', 'Courier tracking number', 'Importer', 'Customer code',
                'Shipping mark', 'Description', 'Method', 'Status', 'Expected quantity',
                'Received quantity', 'Weight (kg)', 'Length (cm)', 'Width (cm)', 'Height (cm)',
                'Volume (CBM)', 'Warehouse', 'Storage location', 'Shipment', 'Condition',
                'Registered at', 'Received at', 'Completed at',
            ], ',', '"', '', "\n");

            $safe = static function (mixed $value): string {
                $value = (string) ($value ?? '');

                // Prevent spreadsheet formula execution from user-entered text.
                return preg_match('/^\s*[=+\-@]/u', $value) ? "'".$value : $value;
            };

            $query->orderBy('id')->chunkById(500, function ($packages) use ($output, $safe, $company): void {
                foreach ($packages as $package) {
                    $operationalMark = $package->customer
                        ? $package->customer->currentShippingMark($company)
                        : $package->shipping_mark;

                    fputcsv($output, [
                        $safe($package->internal_package_id),
                        $safe($package->courier_tracking_number),
                        $safe($package->customer?->name),
                        $safe($package->customer?->customer_code),
                        $safe($operationalMark),
                        $safe($package->description),
                        $safe($package->shipping_method),
                        $safe($package->current_status),
                        $package->expected_quantity,
                        $package->received_quantity,
                        $package->actual_weight,
                        $package->length_cm,
                        $package->width_cm,
                        $package->height_cm,
                        $package->cbm,
                        $safe($package->warehouse?->name),
                        $safe($package->warehouse_location),
                        $safe($package->batch?->reference),
                        $safe($package->condition),
                        $package->created_at?->format('Y-m-d H:i:s'),
                        $package->received_at?->format('Y-m-d H:i:s'),
                        $package->completed_at?->format('Y-m-d H:i:s'),
                    ], ',', '"', '', "\n");
                }
            });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Keep the on-screen list, bulk actions and exported file on one filter definition. */
    private function filteredPackages(Request $request): Builder
    {
        $search = $request->string('search')->trim()->toString();
        $company = $request->user()->company;
        $markSearch = $search;
        foreach ([$company->warehouse_receiver_prefix, ...$company->warehouseReceiverPrefixAliases()] as $prefix) {
            if ($prefix !== '' && str_starts_with(strtoupper($search), strtoupper($prefix).'(')) {
                $markSearch = substr($search, strlen($prefix));
                break;
            }
        }

        $markNumber = Customer::shippingMarkSuffix($search) !== null
            ? Customer::shippingMarkUniqueNumber($search)
            : null;

        return Package::query()
            ->when($search, function ($query) use ($search, $markSearch, $markNumber) {
                $query->where(function ($query) use ($search, $markSearch, $markNumber) {
                    $query->where('internal_package_id', 'like', "%{$search}%")
                        ->orWhere('courier_tracking_number', 'like', "%{$search}%")
                        ->orWhere('shipping_mark', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('customer_code', 'like', "%{$search}%")
                            ->orWhere('shipping_mark', 'like', "%{$search}%")
                            ->when($markSearch !== $search, fn ($q) => $q->orWhere('shipping_mark', 'like', "%{$markSearch}%"))
                            ->when($markNumber !== null, fn ($q) => $q
                                ->orWhere('shipping_mark', 'like', '%-'.$markNumber)
                                ->orWhere('id', (int) $markNumber)));
                });
            })
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('current_status', $status))
            ->when($request->string('method')->toString(), fn ($query, $method) => $query->where('shipping_method', $method))
            ->when($request->boolean('awaiting_owner'), fn ($query) => $query
                ->whereNull('customer_id')
                ->whereIn('current_status', ['received_verified_china', 'unidentified_package']))
            ->when($request->string('from')->toString(), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->string('to')->toString(), fn ($query, $to) => $query->whereDate('created_at', '<=', $to));
    }

    private const BULK_STATUSES = [
        'received_verified_china', 'loaded_for_shipment', 'departed_china', 'in_transit',
        'arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered',
    ];

    /**
     * The status a collection writes. The interface says "Collected" and the
     * importer reads "Collected"; the stored value has been `delivered` since
     * the first migration, and "delivered" in Spanhaul means a message reached
     * a phone, never that cargo was handed over. Both are true at once because
     * the customer-facing copy is what people read — see the collected word
     * check in the guardrails.
     */
    private const COLLECTED_STATUS = 'delivered';

    /**
     * Apply one action to a hand-picked group of packages.
     *
     * Staff tick the packages they mean, then either move just those to a
     * status (loaded, shipped, ready for collection, ...) — each change
     * queues the customer notification — or add just those to a shipment.
     */
    public function bulkAction(Request $request, PackageWorkflowService $workflow): RedirectResponse
    {
        $company = $request->user()->company;
        $companyId = (int) $company->id;

        /* A collection is the one status change that must name a person: the
           POD answers "who took this carton?" months later, and a package
           marked collected with nobody recorded is a shrug. The three fields
           are required exactly when the chosen status is a collection, and
           ignored otherwise. */
        $collecting = $request->input('action') === 'status' && $request->input('status') === self::COLLECTED_STATUS;

        $data = $request->validate([
            'ids' => ['required_without_all:all_matching', 'nullable', 'array'],
            'ids.*' => ['integer'],
            'all_matching' => ['nullable', 'boolean'],
            'f_search' => ['nullable', 'string', 'max:100'],
            'f_status' => ['nullable', 'string', 'max:50'],
            'f_method' => ['nullable', Rule::in(['air', 'sea'])],
            'f_awaiting' => ['nullable', 'boolean'],
            'action' => ['required', Rule::in(['status', 'assign_batch', 'assign_customer'])],
            'status' => ['required_if:action,status', Rule::in(self::BULK_STATUSES)],
            'shipment_batch_id' => ['required_if:action,assign_batch', 'integer'],
            'customer_id' => ['required_if:action,assign_customer', 'integer'],
            'collected_by_name' => [$collecting ? 'required' : 'nullable', 'string', 'max:120'],
            'collected_by_phone' => [$collecting ? 'required' : 'nullable', 'string', 'max:40'],
            'collected_by_relation' => ['nullable', 'string', 'max:60'],
        ]);

        $search = trim((string) ($data['f_search'] ?? ''));
        $markSearch = $search;
        foreach ([$company->warehouse_receiver_prefix, ...$company->warehouseReceiverPrefixAliases()] as $prefix) {
            if ($prefix !== '' && str_starts_with(strtoupper($search), strtoupper($prefix).'(')) {
                $markSearch = substr($search, strlen($prefix));
                break;
            }
        }

        $markNumber = Customer::shippingMarkSuffix($search) !== null
            ? Customer::shippingMarkUniqueNumber($search)
            : null;
        $query = Package::where('company_id', $companyId);
        if (! empty($data['all_matching'])) {
            // Apply to every package matching the current filter, not just the
            // ticked page — companies receive thousands at a time.
            $query
                ->when($search, function ($q) use ($search, $markSearch, $markNumber) {
                    $q->where(function ($q) use ($search, $markSearch, $markNumber) {
                        $q->where('internal_package_id', 'like', "%{$search}%")
                            ->orWhere('courier_tracking_number', 'like', "%{$search}%")
                            ->orWhere('shipping_mark', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn ($c) => $c
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%")
                                ->orWhere('customer_code', 'like', "%{$search}%")
                                ->orWhere('shipping_mark', 'like', "%{$search}%")
                                ->when($markSearch !== $search, fn ($c) => $c->orWhere('shipping_mark', 'like', "%{$markSearch}%"))
                                ->when($markNumber !== null, fn ($c) => $c
                                    ->orWhere('shipping_mark', 'like', '%-'.$markNumber)
                                    ->orWhere('id', (int) $markNumber)));
                    });
                })
                ->when($data['f_status'] ?? null, fn ($q, $status) => $q->where('current_status', $status))
                ->when($data['f_method'] ?? null, fn ($q, $method) => $q->where('shipping_method', $method))
                ->when($data['f_awaiting'] ?? false, fn ($q) => $q->whereNull('customer_id')->where('current_status', 'received_verified_china'));
            $packages = $query->get();
        } else {
            $packages = $query->whereIn('id', $data['ids'] ?? [])->get();
        }
        abort_if($packages->isEmpty(), 404);

        if ($data['action'] === 'assign_customer') {
            $customer = Customer::where('company_id', $companyId)->findOrFail((int) $data['customer_id']);
            $count = 0;
            foreach ($packages as $package) {
                if ($package->customer_id !== $customer->id) {
                    $workflow->assignToCustomer($package, $customer);
                    $count++;
                }
            }

            return back()->with('success', $count.' package(s) assigned to '.$customer->name.'. They have been notified.');
        }

        if ($data['action'] === 'assign_batch') {
            $batch = ShipmentBatch::where('company_id', $companyId)->findOrFail((int) $data['shipment_batch_id']);
            if ($batch->status === 'closed') {
                throw ValidationException::withMessages(['shipment_batch_id' => 'A closed shipment cannot take more packages.']);
            }
            if ($packages->contains(fn (Package $package) => $package->current_status !== 'received_verified_china')) {
                throw ValidationException::withMessages(['ids' => 'Only packages received and verified in China can be added to a shipment.']);
            }
            if ($packages->contains(fn (Package $package) => $package->shipment_batch_id !== null)) {
                throw ValidationException::withMessages(['ids' => 'A selected package is already assigned to a shipment.']);
            }
            if ($packages->contains(fn (Package $package) => $package->shipping_method !== $batch->shipping_method)) {
                throw ValidationException::withMessages(['shipment_batch_id' => 'The selected packages and shipment must use the same shipping method.']);
            }

            $packages->each(fn (Package $package) => $package->update(['shipment_batch_id' => $batch->id]));

            return back()->with('success', $packages->count().' package(s) added to '.$batch->reference.'.');
        }

        if ($request->user()->isChinaWarehouseStaff()
            && ! in_array($data['status'], ['received_verified_china', 'loaded_for_shipment', 'departed_china', 'in_transit'], true)) {
            abort(403, 'Ghana operations must handle the remaining package stages.');
        }

        $changed = 0;
        foreach ($packages as $package) {
            if ($collecting) {
                $this->recordCollection($package, $data, $workflow);
                $changed++;

                continue;
            }
            if ($package->current_status !== $data['status']) {
                $workflow->transition($package, $data['status'], null, 'Bulk update by staff', 'status_update', true);
                $changed++;
            }
        }

        if ($collecting) {
            return back()->with('success', $changed.' package(s) collected by '.$data['collected_by_name'].'. The POD is ready on the shipment.');
        }

        return back()->with('success', $changed.' package(s) moved to '.str_replace('_', ' ', $data['status']).'. Customers queued for notification.');
    }

    /**
     * Record one collection at the counter.
     *
     * The same door as the bulk path — same fields, same rules — for the case
     * it exists for: an importer walks in with their tracking number, takes
     * their carton, and the desk records who they are. Returns with a success
     * message naming the person, and the shipment screen offers the POD.
     */
    public function collect(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate([
            'collected_by_name' => ['required', 'string', 'max:120'],
            'collected_by_phone' => ['required', 'string', 'max:40'],
            'collected_by_relation' => ['nullable', 'string', 'max:60'],
        ]);

        abort_unless((int) $package->company_id === (int) $request->user()->company_id, 404);

        $this->recordCollection($package, $data, $workflow);

        return back()->with('success', $package->internal_package_id.' collected by '.$data['collected_by_name'].'. The POD is ready.');
    }

    /**
     * A collection, written once, from either door.
     *
     * Cargo is often booked out in two visits, so the collector is recorded on
     * the CARTON and a second visit overwrites nothing historical: the package
     * history keeps the story, and the POD reads the columns for the visit
     * that actually took the goods.
     *
     * @param  array<string, mixed>  $data
     */
    private function recordCollection(Package $package, array $data, PackageWorkflowService $workflow): void
    {
        $relation = trim((string) ($data['collected_by_relation'] ?? ''));

        $package->update([
            'collected_by_name' => $data['collected_by_name'],
            'collected_by_phone' => $data['collected_by_phone'],
            'collected_by_relation' => $relation !== '' ? $relation : null,
            'collected_at' => now(),
        ]);

        $workflow->transition(
            $package,
            self::COLLECTED_STATUS,
            null,
            'Collected by '.$data['collected_by_name']
                .($relation !== '' ? ' ('.$relation.')' : '')
                .' · '.$data['collected_by_phone'],
            'collection',
            true,
        );
    }

    /**
     * Match an unregistered, received package to its importer.
     *
     * Receiving staff read the shipping mark on the carton (often the
     * importer's own code) and attach the package to that customer, which
     * flips it to received-and-verified and notifies the importer.
     */
    public function assign(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($package->company_id === $companyId, 403);

        $data = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'shipping_mark' => ['nullable', 'string', 'max:100'],
        ]);

        if (! empty($data['shipping_mark'])) {
            $package->update(['shipping_mark' => $data['shipping_mark']]);
        }

        $customer = Customer::where('company_id', $companyId)->findOrFail((int) $data['customer_id']);
        $workflow->assignToCustomer($package, $customer);

        return redirect()->route('packages.show', $package)
            ->with('success', 'Matched to '.$customer->name.'. They have been notified their cargo was received.');
    }

    /**
     * Share a photo with the importer, or take it back.
     *
     * The customer_visible flag has existed on attachments since the beginning and
     * nothing ever set it, so no importer has ever seen a photo of their own carton.
     * Staff decide photo by photo — a picture of a courier label, or of a pallet
     * carrying other people's marks, is not something to publish by accident.
     */
    public function updateAttachmentVisibility(Request $request, Package $package, PackageAttachment $attachment): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        abort_unless($package->company_id === $user->company_id, 404);
        abort_unless((int) $attachment->package_id === (int) $package->id, 404);

        $data = $request->validate(['customer_visible' => ['required', 'boolean']]);

        $attachment->update([
            'customer_visible' => (bool) $data['customer_visible'],
        ]);

        $this->activity->record(
            $data['customer_visible'] ? 'package.photo_shared' : 'package.photo_hidden',
            $package,
            ($data['customer_visible'] ? 'Shared' : 'Hid').' a photo of '
                .$package->courier_tracking_number.' with the importer',
            companyId: $package->company_id,
        );

        if ($request->wantsJson()) {
            return response()->json(['customer_visible' => (bool) $attachment->customer_visible]);
        }

        return back()->with('success', $data['customer_visible']
            ? 'The importer can now see this photo.'
            : 'This photo is hidden from the importer again.');
    }

    public function show(Request $request, Package $package, EtaPredictionService $etaService): Response
    {
        $company = $request->user()->company;
        try {
            $package->load(['customer', 'warehouse', 'batch', 'histories', 'attachments', 'detailsCompletedBy:id,name']);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Package show load failed', ['id' => $package->id, 'error' => $e->getMessage()]);
            $package->load(['customer', 'warehouse', 'batch', 'histories']);
            $package->setRelation('attachments', collect());
        }
        // The page names the person who completed the measurements; the raw id
        // is of no use to anyone reading the screen.
        $package->setAttribute('details_completed_by_name', $package->detailsCompletedBy?->name);

        $this->withCurrentShippingMark($package, $company);

        try {
            $attachments = $package->attachments->map(function ($att) {
                try {
                    $att->setAttribute('url', $att->url);
                } catch (\Throwable $e) {
                    $att->setAttribute('url', null);
                }
                return $att;
            });
            $package->setRelation('attachments', $attachments);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Attachment URL mapping failed', ['package' => $package->id, 'error' => $e->getMessage()]);
        }

        $eta = $etaService->predictArrival($package);

        return Inertia::render('Packages/Show', [
            'package' => $package,
            'eta' => $eta,
            /* What this package costs the platform: its share of the shipment
               unit and the messages sent about it. Company admins and the
               platform owner only — the owner's rule of 28 September 2026:
               "Only shipping company admin and me." Other staff roles get
               nothing here rather than a half-explained number. */
            'platformCost' => $request->user()->isCompanyAdmin()
                ? app(\App\Services\PlatformCostService::class)->packageCost($package)
                : null,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'city']),
            'customers' => $this->customerOptions($company),
            'batches' => ShipmentBatch::where('company_id', (int) $company->id)->whereNotIn('status', ['closed'])->orderByDesc('id')->get(['id', 'reference']),
        ]);
    }

    /** Add the current operational mark without overwriting the carton audit value. */
    private function withCurrentShippingMark(Package $package, Company $company): Package
    {
        if ($package->customer) {
            $mark = $package->customer->currentShippingMark($company);
            $package->customer->setAttribute('shipping_mark', $mark);
            $package->setAttribute('current_shipping_mark', $mark);
        } else {
            $package->setAttribute('current_shipping_mark', $package->shipping_mark);
        }

        return $package;
    }

    private function customerOptions(Company $company)
    {
        return Customer::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'company_id', 'name', 'customer_code', 'shipping_mark'])
            ->map(function (Customer $customer) use ($company): Customer {
                $customer->setAttribute('shipping_mark', $customer->currentShippingMark($company));

                return $customer;
            });
    }

    public function etaStats(\Illuminate\Http\Request $request, \App\Services\EtaPredictionService $etaService): \Illuminate\Http\JsonResponse
    {
        $company = $request->user()->company;
        $stats = $etaService->getAllMethodStats($company);
        return response()->json([
            'stats' => $stats,
            'ai_enabled' => (bool) config('ai.enabled'),
        ]);
    }

    /**
     * Add or correct a package's details after the fact.
     *
     * A packing list is received with tracking numbers only, so weight,
     * dimensions, condition and shelf location are filled in here once the
     * carton has been physically inspected. Status is never changed by this
     * action — use the shipment or receiving flows for that.
     */
    public function update(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $data = $request->validate([
            'supplier' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'shipping_method' => ['nullable', Rule::in(['air', 'sea'])],
            'expected_quantity' => ['nullable', 'integer', 'min:1'],
            'received_quantity' => ['nullable', 'integer', 'min:1'],
            'quantity_unit' => ['nullable', 'string', 'max:30'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'declared_currency' => ['nullable', 'string', 'size:3'],
            'actual_weight' => ['nullable', 'numeric', 'gt:0'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['nullable', Rule::in(['good', 'damaged', 'wet', 'incomplete', 'prohibited_hold', 'unverified'])],
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'warehouse_location' => ['nullable', 'string', 'max:100'],
            'customer_notes' => ['nullable', 'string', 'max:3000'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        // This screen is the registering desk's, so it names China when the China
        // warehouse typed the numbers in. A company administrator entering them
        // from somewhere else still gets the person and the date stamped, with
        // the desk left blank rather than guessed at.
        $workflow->updateDetails($package, $data, $request->user()->isChinaWarehouseStaff() ? 'china' : null);

        return redirect()->route('packages.show', $package)->with('success', __('Package details saved.'));
    }
}
