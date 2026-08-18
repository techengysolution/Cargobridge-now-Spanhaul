<?php

namespace App\Http\Controllers;

use App\Models\Customer;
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
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Packages/Index', ['packages' => $packages, 'filters' => $request->only('search', 'status', 'method')]);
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

    public function show(Package $package): Response
    {
        return Inertia::render('Packages/Show', [
            'package' => $package->load(['customer', 'warehouse', 'batch', 'histories', 'attachments']),
        ]);
    }
}
