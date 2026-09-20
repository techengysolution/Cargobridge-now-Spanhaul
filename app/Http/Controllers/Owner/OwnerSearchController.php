<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform-wide search from the control-panel search box.
 *
 * The owner is usually phoned with a tracking number or an importer's name and
 * no idea which shipping company it belongs to, so every result is grouped by
 * company. All queries bypass the company global scope deliberately.
 */
class OwnerSearchController extends Controller
{
    private const LIMIT = 15;

    public function __invoke(Request $request): Response
    {
        $term = trim((string) $request->query('q'));

        $results = [
            'companies' => [],
            'staff' => [],
            'customers' => [],
            'packages' => [],
        ];

        if ($term !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
        $like = "%{$escaped}%";

            $companies = Company::query()
                ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                ->withCount(['users', 'customers', 'packages'])
                ->orderBy('name')
                ->limit(self::LIMIT)
                ->get(['id', 'name', 'slug', 'status', 'plan', 'paystack_connection_status']);

            // Enrich with SMS remaining for badge
            $gate = app(\App\Services\SmsMessagingGate::class);
            $companies->transform(function (Company $company) use ($gate): Company {
                $pilot = $gate->pilotInfo($company);
                $company->setAttribute('sms_pilot_remaining', $pilot['remaining'] ?? 0);
                return $company;
            });
            $results['companies'] = $companies;

            $results['staff'] = User::query()
                ->whereNotNull('company_id')
                ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->with('company:id,name')
                ->orderBy('name')
                ->limit(self::LIMIT)
                ->get(['id', 'name', 'email', 'role', 'is_active', 'company_id']);

            $results['customers'] = Customer::withoutGlobalScopes()
                ->where(fn ($q) => $q->where('name', 'like', $like)
                    ->orWhere('customer_code', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('shipping_mark', 'like', $like)
                    ->orWhere('email', 'like', $like))
                ->with('company:id,name')
                ->withCount('packages')
                ->orderBy('name')
                ->limit(self::LIMIT)
                ->get(['id', 'name', 'customer_code', 'phone', 'shipping_mark', 'company_id']);

            $results['packages'] = Package::withoutGlobalScopes()
                ->where(fn ($q) => $q->where('courier_tracking_number', 'like', $like)
                    ->orWhere('internal_package_id', 'like', $like)
                    ->orWhere('shipping_mark', 'like', $like)
                    ->orWhere('description', 'like', $like))
                ->with(['company:id,name', 'customer:id,name'])
                ->latest()
                ->limit(self::LIMIT)
                ->get(['id', 'internal_package_id', 'courier_tracking_number', 'shipping_mark',
                    'description', 'current_status', 'company_id', 'customer_id']);
        }

        return Inertia::render('Owner/Search', [
            'term' => $term,
            'results' => $results,
            'total' => collect($results)->sum(fn ($group) => count($group)),
        ]);
    }
}
