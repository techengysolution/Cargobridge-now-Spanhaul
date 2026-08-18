<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class OwnerDashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Owner/Dashboard', [
            'metrics' => [
                'companies' => Company::count(),
                'active_companies' => Company::where('status', 'active')->count(),
                'staff' => User::whereNotNull('company_id')->count(),
                'customers' => Customer::withoutGlobalScopes()->count(),
                'packages' => Package::withoutGlobalScopes()->count(),
                'active_shipments' => ShipmentBatch::withoutGlobalScopes()->whereNotIn('status', ['closed', 'cancelled'])->count(),
            ],
            'companies' => Company::withCount(['users', 'customers', 'packages'])
                ->latest()->limit(8)->get(),
            'recentPackages' => Package::withoutGlobalScopes()->with(['company:id,name', 'customer:id,name'])
                ->latest()->limit(8)->get(),
        ]);
    }
}
