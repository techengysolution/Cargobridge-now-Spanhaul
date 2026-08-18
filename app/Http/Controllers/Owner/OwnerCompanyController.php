<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OwnerCompanyController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Owner/Companies/Index', [
            'companies' => Company::withCount(['users', 'customers', 'packages'])
                ->when($request->string('search')->toString(), fn ($q, $search) => $q->where('name', 'like', "%{$search}%")->orWhere('contact_email', 'like', "%{$search}%"))
                ->latest()->paginate(20)->withQueryString(),
            'filters' => $request->only('search'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', 'unique:companies,name'],
            'contact_name' => ['required', 'string', 'max:191'],
            'contact_email' => ['required', 'email', 'max:191'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'plan' => ['required', Rule::in(['pilot', 'starter', 'growth', 'enterprise'])],
            'staff_limit' => ['required', 'integer', 'min:1', 'max:500'],
            'admin_name' => ['required', 'string', 'max:191'],
            'admin_email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'admin_password' => ['required', 'string', 'min:12'],
        ]);

        DB::transaction(function () use ($data): void {
            $company = Company::create([
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
                'contact_name' => $data['contact_name'],
                'contact_email' => $data['contact_email'],
                'contact_phone' => $data['contact_phone'],
                'support_email' => $data['contact_email'],
                'support_phone' => $data['contact_phone'],
                'status' => 'active',
                'plan' => $data['plan'],
                'staff_limit' => $data['staff_limit'],
                'activated_at' => now(),
            ]);
            User::create([
                'company_id' => $company->id,
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'role' => 'company_admin',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make($data['admin_password']),
            ]);
            Warehouse::create([
                'company_id' => $company->id,
                'name' => 'China Warehouse',
                'code' => 'CN-01',
                'country_code' => 'CN',
                'city' => 'Guangzhou',
                'timezone' => 'Asia/Shanghai',
            ]);
        });

        return back()->with('success', 'Shipping company and its first administrator were created.');
    }

    public function show(Company $company): Response
    {
        return Inertia::render('Owner/Companies/Show', [
            'company' => $company->loadCount(['users', 'customers', 'packages'])->load([
                'users' => fn ($q) => $q->latest()->limit(20),
                'customers' => fn ($q) => $q->latest()->limit(12),
            ]),
            'packageMetrics' => Package::withoutGlobalScopes()->where('company_id', $company->id)
                ->selectRaw('current_status, count(*) as total')->groupBy('current_status')->pluck('total', 'current_status'),
            'recentPackages' => Package::withoutGlobalScopes()->where('company_id', $company->id)
                ->with('customer:id,name')->latest()->limit(10)->get(),
        ]);
    }

    public function toggle(Company $company): RedirectResponse
    {
        $active = $company->status !== 'active';
        $company->update([
            'status' => $active ? 'active' : 'suspended',
            'activated_at' => $active ? now() : $company->activated_at,
            'suspended_at' => $active ? null : now(),
        ]);
        return back()->with('success', $active ? 'Shipping company activated.' : 'Shipping company suspended.');
    }
}
