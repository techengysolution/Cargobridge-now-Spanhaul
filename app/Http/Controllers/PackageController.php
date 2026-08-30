<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ShipmentBatch;
use App\Models\Package;
use App\Models\Warehouse;
use App\Services\PackageWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    public function index(Request $request): Response
    {
        $packages = Package::query()->with(['customer:id,name,customer_code', 'warehouse:id,name,code', 'batch:id,reference'])
            ->when($request->string('search')->toString(), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('internal_package_id', 'like', "%{$search}%")
                        ->orWhere('courier_tracking_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('current_status', $status))
            ->when($request->string('method')->toString(), fn ($query, $method) => $query->where('shipping_method', $method))
            ->when($request->boolean('awaiting_owner'), fn ($query) => $query
                ->whereNull('customer_id')
                ->where('current_status', 'received_verified_china'))
            ->when($request->string('from')->toString(), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->string('to')->toString(), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->latest()->paginate(20)->withQueryString();

        $awaitingOwner = Package::whereNull('customer_id')->where('current_status', 'received_verified_china')->count();

        return Inertia::render('Packages/Index', [
            'packages' => $packages,
            'filters' => $request->only('search', 'status', 'method', 'awaiting_owner', 'from', 'to'),
            'awaitingOwner' => $awaitingOwner,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name', 'customer_code']),
            'batches' => ShipmentBatch::where('company_id', (int) $request->user()->company_id)->whereNotIn('status', ['closed'])->orderByDesc('id')->get(['id', 'reference']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Packages/Create', [
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name', 'customer_code', 'phone']),
        ]);
    }

    public function store(Request $request, PackageWorkflowService $workflow): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $data = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'courier_tracking_number' => ['required', 'string', 'max:100', Rule::unique('packages')->where('company_id', $companyId)],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'supplier' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'expected_quantity' => ['nullable', 'integer', 'min:1'],
            'quantity_unit' => ['nullable', 'string', 'max:30'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'declared_currency' => ['nullable', 'string', 'size:3'],
            'customer_notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $data['company_id'] = $companyId;
        $package = $workflow->createExpected($data);

        return redirect()->route('packages.index')->with('success', "Package {$package->internal_package_id} registered successfully.");
    }

    private const BULK_STATUSES = [
        'received_verified_china', 'loaded_for_shipment', 'departed_china', 'in_transit',
        'arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered',
    ];

    /**
     * Apply one action to a hand-picked group of packages.
     *
     * Staff tick the packages they mean, then either move just those to a
     * status (loaded, shipped, ready for collection, ...) — each change
     * queues the customer notification — or add just those to a shipment.
     */
    public function bulkAction(Request $request, PackageWorkflowService $workflow): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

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
        ]);

        $query = Package::where('company_id', $companyId);
        if (! empty($data['all_matching'])) {
            // Apply to every package matching the current filter, not just the
            // ticked page — companies receive thousands at a time.
            $query
                ->when($data['f_search'] ?? null, function ($q, $search) {
                    $q->where(function ($q) use ($search) {
                        $q->where('internal_package_id', 'like', "%{$search}%")
                            ->orWhere('courier_tracking_number', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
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
            $packages->each(fn (Package $package) => $package->update(['shipment_batch_id' => $batch->id]));

            return back()->with('success', $packages->count().' package(s) added to '.$batch->reference.'.');
        }

        $changed = 0;
        foreach ($packages as $package) {
            if ($package->current_status !== $data['status']) {
                $workflow->transition($package, $data['status'], null, 'Bulk update by staff', 'status_update', true);
                $changed++;
            }
        }

        return back()->with('success', $changed.' package(s) moved to '.str_replace('_', ' ', $data['status']).'. Customers queued for notification.');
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

    public function show(Package $package): Response
    {
        return Inertia::render('Packages/Show', [
            'package' => $package->load(['customer', 'warehouse', 'batch', 'histories', 'attachments']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'city']),
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name', 'customer_code']),
            'batches' => ShipmentBatch::where('company_id', (int) $request->user()->company_id)->whereNotIn('status', ['closed'])->orderByDesc('id')->get(['id', 'reference']),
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
            'condition' => ['nullable', Rule::in(['good', 'damaged', 'incomplete', 'prohibited_hold', 'unverified'])],
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'warehouse_location' => ['nullable', 'string', 'max:100'],
            'customer_notes' => ['nullable', 'string', 'max:3000'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $workflow->updateDetails($package, $data);

        return redirect()->route('packages.show', $package)->with('success', 'Package details saved.');
    }
}
