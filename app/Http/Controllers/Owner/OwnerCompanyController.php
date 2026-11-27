<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\OwnerPurgeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OwnerCompanyController extends Controller
{
    public const PLANS = ['pilot', 'starter', 'growth', 'enterprise'];

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly OwnerPurgeService $purge,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $plan = (string) $request->query('plan');
        $status = (string) $request->query('status');

        $companies = Company::query()
            ->withCount(['users', 'customers', 'packages'])
            ->with('subscription:id,company_id,amount,currency,billing_cycle,renews_on,is_active')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('contact_email', 'like', $like)
                        ->orWhere('contact_name', 'like', $like);
                });
            })
            ->when(in_array($plan, self::PLANS, true), fn ($query) => $query->where('plan', $plan))
            ->when(in_array($status, ['active', 'suspended'], true), fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        // Enrich with SMS pilot remaining and Paystack status for quick triage (20 extra queries max, owner-only)
        $gate = app(\App\Services\SmsMessagingGate::class);
        $companies->getCollection()->transform(function (Company $company) use ($gate): Company {
            $pilot = $gate->pilotInfo($company);
            $company->setAttribute('sms_pilot_remaining', $pilot['remaining'] ?? 0);
            $company->setAttribute('sms_pilot_used', $pilot['used'] ?? 0);
            $company->setAttribute('sms_pilot_free_limit', $pilot['free_limit'] ?? 100);
            $company->setAttribute('sms_pilot_app_only', $pilot['app_only'] ?? false);
            $company->setAttribute('sms_pilot_upgraded', $pilot['upgraded'] ?? false);
            return $company;
        });

        return Inertia::render('Owner/Companies/Index', [
            'companies' => $companies,
            'filters' => ['search' => $search, 'plan' => $plan, 'status' => $status],
            'totals' => [
                'all' => Company::count(),
                'active' => Company::where('status', 'active')->count(),
                'suspended' => Company::where('status', 'suspended')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', 'unique:companies,name'],
            'contact_name' => ['required', 'string', 'max:191'],
            'contact_email' => ['required', 'email', 'max:191'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'plan' => ['required', Rule::in(self::PLANS)],
            'staff_limit' => ['required', 'integer', 'min:1', 'max:500'],
            'admin_name' => ['required', 'string', 'max:191'],
            'admin_email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'admin_password' => User::PASSWORD_RULES,
        ]);

        $company = DB::transaction(function () use ($data): Company {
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

            return $company;
        });

        $this->activity->record('company.created', $company, "Created {$company->name} on the {$company->plan} plan.", [
            'admin_email' => $data['admin_email'],
        ]);

        return back()->with('success', __('Shipping company and its first administrator were created.'));
    }

    public function edit(Company $company): Response
    {
        return Inertia::render('Owner/Companies/Edit', [
            'company' => $company->only([
                'id', 'name', 'slug', 'contact_name', 'contact_email', 'contact_phone',
                'support_email', 'support_phone', 'ghana_office_address', 'warehouse_receiver_prefix',
                'china_warehouse_address', 'china_warehouse_contact', 'china_warehouse_receiver', 'china_warehouse_region', 'china_warehouse_zip',
                'has_separate_sea_warehouse', 'china_sea_warehouse_address', 'china_sea_warehouse_contact',
                'china_sea_warehouse_receiver', 'china_sea_warehouse_region', 'china_sea_warehouse_zip',
                'timezone', 'status', 'plan', 'staff_limit', 'brand_color', 'logo_data',
            ]),
        ]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', Rule::unique('companies', 'name')->ignore($company->id)],
            'contact_name' => ['required', 'string', 'max:191'],
            'contact_email' => ['required', 'email', 'max:191'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'support_email' => ['nullable', 'email', 'max:191'],
            'support_phone' => ['nullable', 'string', 'max:40'],
            'ghana_office_address' => ['nullable', 'string', 'max:1000'],
            'warehouse_receiver_prefix' => ['sometimes', 'required', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'china_warehouse_address' => ['nullable', 'string', 'max:1000'],
            'china_warehouse_contact' => ['nullable', 'string', 'max:40'],
            'china_warehouse_receiver' => ['nullable', 'string', 'max:120'],
            'china_warehouse_region' => ['nullable', 'string', 'max:160'],
            'china_warehouse_zip' => ['nullable', 'string', 'max:20'],
            'has_separate_sea_warehouse' => ['sometimes', 'boolean'],
            'china_sea_warehouse_address' => ['nullable', 'string', 'max:1000', 'required_with:china_sea_warehouse_region,china_sea_warehouse_receiver,china_sea_warehouse_contact,china_sea_warehouse_zip'],
            'china_sea_warehouse_contact' => ['nullable', 'string', 'max:40'],
            'china_sea_warehouse_receiver' => ['nullable', 'string', 'max:120'],
            'china_sea_warehouse_region' => ['nullable', 'string', 'max:160'],
            'china_sea_warehouse_zip' => ['nullable', 'string', 'max:20'],
            'plan' => ['required', Rule::in(self::PLANS)],
            'staff_limit' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        $before = $company->only(['name', 'contact_name', 'contact_email', 'contact_phone', 'plan', 'staff_limit']);
        if (isset($data['warehouse_receiver_prefix'])) {
            $data['warehouse_receiver_prefix'] = strtoupper($data['warehouse_receiver_prefix']);
        }
        if (! array_key_exists('has_separate_sea_warehouse', $data) && filled($data['china_sea_warehouse_address'] ?? null)) {
            $data['has_separate_sea_warehouse'] = true;
        }
        $company->fill($data)->save();

        $changed = collect($data)
            ->only(array_keys($before))
            ->reject(fn ($value, $key) => (string) $before[$key] === (string) $value)
            ->keys()
            ->all();

        $this->activity->record('company.updated', $company,
            $changed
                ? 'Updated '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $changed))." for {$company->name}."
                : "Saved {$company->name} with no changes.",
            ['changed' => $changed],
        );

        return redirect()
            ->route('owner.companies.show', $company)
            ->with('success', $changed ? 'Company details saved.' : 'Nothing needed changing.');
    }

    public function show(Request $request, Company $company): Response
    {
        // The staff and importer lists paginate independently on one page, so
        // each needs its own page-name. Laravel's query builder slices results
        // using the DEFAULT page name regardless of the custom one passed to
        // paginate(), so without a resolver a custom-named page silently
        // returns page 1's rows while claiming to be on page 2.
        Paginator::currentPageResolver(fn (string $name) => $name === 'staff_page'
            ? max(1, (int) $request->query('staff_page', 1))
            : max(1, (int) $request->query('page', 1)));

        $customers = $company->customers()
            ->withCount('packages')
            ->latest()
            ->paginate(15)
            ->through(function (Customer $customer) use ($company): Customer {
                $customer->setAttribute('shipping_mark', $customer->currentShippingMark($company));

                return $customer;
            });

        $packageMetrics = Package::withoutGlobalScopes()->where('company_id', $company->id)
            ->selectRaw('current_status, count(*) as total')->groupBy('current_status')->pluck('total', 'current_status');

        // SMS pilot usage for this company
        $smsPilot = app(\App\Services\SmsMessagingGate::class)->pilotInfo($company);
        $notificationsSummary = [
            'total' => \App\Models\Notification::where('company_id', $company->id)->count(),
            'failed' => \App\Models\Notification::where('company_id', $company->id)->where('delivery_status', 'failed')->count(),
            'queued' => \App\Models\Notification::where('company_id', $company->id)->where('delivery_status', 'queued')->count(),
            'delivered_24h' => \App\Models\Notification::where('company_id', $company->id)->where('created_at', '>=', now()->subDay())->whereIn('delivery_status', ['delivered', 'read'])->count(),
        ];

        $recentPackages = Package::withoutGlobalScopes()->where('company_id', $company->id)
            ->with('customer:id,name')->latest()->limit(10)->get();

        $response = Inertia::render('Owner/Companies/Show', [
            'company' => [
                ...$company->loadCount(['users', 'customers', 'packages'])
                    ->load('subscription')
                    ->only([
                        'id', 'name', 'slug', 'status', 'plan', 'staff_limit', 'contact_name',
                        'contact_email', 'contact_phone', 'brand_color', 'logo_data',
                        'support_email', 'support_phone', 'paystack_connection_status', 'paystack_mode',
                        'users_count', 'customers_count', 'packages_count', 'subscription',
                    ]),
                'active_admins_count' => $company->users()
                    ->where('role', 'company_admin')
                    ->where('is_active', true)
                    ->count(),
            ],
            'staff' => $company->users()->orderBy('name')->paginate(15, ['*'], 'staff_page')->withQueryString(),
            'customers' => $customers,
            'recentPackages' => $recentPackages,
            'packageMetrics' => $packageMetrics,
            'allStatuses' => \App\Models\Package::STATUSES,
            'exceptionStatuses' => \App\Models\Package::EXCEPTION_STATUSES,
            'smsPilot' => $smsPilot,
            'notificationsSummary' => $notificationsSummary,
            'batchesSummary' => [
                'total' => \App\Models\ShipmentBatch::where('company_id', $company->id)->count(),
                'open' => \App\Models\ShipmentBatch::where('company_id', $company->id)->whereNotIn('status', ['closed', 'cancelled'])->count(),
            ],
            'recentActivity' => $company->activity()->with('user:id,name')->latest()->limit(8)->get(),
            // What deleting this company would remove, counted before anyone
            // presses anything. Shown on the page, so the decision is made with
            // the numbers in front of them rather than after.
            'companyPurge' => $this->purge->companyInventory($company),
            // And the same, per row, for the packages and importers listed here.
            'packagePurge' => $this->purge->packageInventories($recentPackages),
            'customerPurge' => $this->purge->customerInventories($customers->getCollection()),
        ]);

        // currentPageResolver() only accepts a Closure, so it cannot be unset.
        // Restore Laravel's normal behaviour instead of leaving the staff-page
        // resolver in place for anything else that runs in this request.
        Paginator::currentPageResolver(fn () => max(1, (int) $request->query('page', 1)));

        return $response;
    }

    public function toggle(Company $company): RedirectResponse
    {
        $active = $company->status !== 'active';
        $company->update([
            'status' => $active ? 'active' : 'suspended',
            'activated_at' => $active ? now() : $company->activated_at,
            'suspended_at' => $active ? null : now(),
        ]);

        $this->activity->record(
            $active ? 'company.activated' : 'company.suspended',
            $company,
            ($active ? 'Activated ' : 'Suspended ').$company->name.'.',
        );

        return back()->with('success', $active ? 'Shipping company activated.' : 'Shipping company suspended.');
    }
}
