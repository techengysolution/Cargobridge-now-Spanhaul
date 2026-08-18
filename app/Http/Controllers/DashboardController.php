<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->isPlatformOwner()) {
            return redirect()->route('owner.dashboard');
        }

        $attentionStatuses = ['unidentified_package', 'discrepancy_reported', 'damaged_package'];
        $common = [
            'metrics' => [
                'expected' => Package::where('current_status', 'package_expected')->count(),
                'received_today' => Package::whereDate('received_at', today())->count(),
                'awaiting_shipment' => Package::whereIn('current_status', ['received_verified_china', 'awaiting_consolidation'])->count(),
                'needs_attention' => Package::whereIn('current_status', $attentionStatuses)->count(),
                'arrived_ghana' => Package::where('current_status', 'arrived_ghana')->count(),
                'customs' => Package::where('current_status', 'customs_clearance')->count(),
                'ready' => Package::where('current_status', 'ready_for_collection')->count(),
                'failed_notifications' => Notification::where('delivery_status', 'failed')->count(),
            ],
            'recentPackages' => Package::with('customer:id,name,customer_code')
                ->latest('updated_at')->limit(8)->get()
                ->map(fn (Package $package) => [
                    'id' => $package->id,
                    'internal_id' => $package->internal_package_id,
                    'tracking' => $package->courier_tracking_number,
                    'customer' => $package->customer?->name ?? 'Unidentified',
                    'description' => $package->description,
                    'method' => $package->shipping_method,
                    'status' => $package->current_status,
                    'weight' => $package->actual_weight,
                    'updated_at' => $package->updated_at->diffForHumans(),
                ]),
            'activeBatches' => ShipmentBatch::withCount('packages')
                ->whereNotIn('status', ['closed', 'cancelled'])->latest()->limit(4)->get(),
        ];

        if ($user->isChinaWarehouseStaff()) {
            return Inertia::render('Staff/ChinaDashboard', $common);
        }
        if ($user->isGhanaOperationsStaff()) {
            return Inertia::render('Staff/GhanaDashboard', $common);
        }
        return Inertia::render('Dashboard', $common);
    }
}
