<?php

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\Notification;
use App\Models\Package;
use App\Models\StatusHistory;
use App\Models\ShipmentBatch;
use App\Http\Middleware\UsePortalIdentity;
use App\Services\EtaPredictionService;
use App\Services\MoneySafetyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly EtaPredictionService $etaService,
        private readonly MoneySafetyService $moneySafety,
    ) {}
    /**
     * Shipments that have left China and are headed to the Ghana receiving
     * warehouse, with their computed arrival date. Batches arriving within two
     * days are flagged so the desk prepares to receive them.
     */
    private function expectedArrivals(): array
    {
        $now = now();

        return ShipmentBatch::withCount('packages')
            ->addSelect(ShipmentBatchController::cartonCountSelect())
            ->whereIn('status', ['departed_china', 'in_transit'])
            ->whereNotNull('estimated_arrival_at')
            ->orderBy('estimated_arrival_at')
            ->get()
            ->map(function (ShipmentBatch $batch) use ($now): array {
                $arrival = $batch->estimated_arrival_at;
                $hours = $arrival ? (int) floor(($arrival->getTimestamp() - $now->getTimestamp()) / 3600) : null;

                return [
                    'id' => $batch->id,
                    'reference' => $batch->reference,
                    'origin' => $batch->origin,
                    'destination' => $batch->destination,
                    'method' => $batch->shipping_method,
                    'status' => $batch->status,
                    'packages_count' => $batch->packages_count,
                    'cartons_count' => (int) $batch->cartons_count,
                    'arrival_at' => $arrival?->toDateTimeString(),
                    'arrival_date' => $arrival?->format('d M Y'),
                    'days_until' => $hours !== null ? (int) ceil(max(0, $hours) / 24) : null,
                    'arriving_soon' => $hours !== null && $hours >= 0 && $hours <= 48,
                    // Delayed: the promised arrival has passed and the batch has not arrived.
                    // This list only holds batches not yet arrived, so the status check is implicit.
                    'delayed' => $arrival !== null && $arrival->lt($now),
                    // The one quick action on the desk: a departed batch can be marked arrived.
                    'can_mark_arrived' => $batch->status === 'departed_china',
                ];
            })->all();
    }

    /**
     * Figures for the China desk's bento tiles. Stored counts and sums only.
     */
    private function chinaBento(int $companyId): array
    {
        return [
            'loaded_today' => StatusHistory::where('company_id', $companyId)
                ->where('new_status', 'loaded_for_shipment')
                ->whereDate('created_at', today())->count(),
            'pending_weight_kg' => round((float) Package::where('company_id', $companyId)
                ->where('current_status', 'received_verified_china')
                ->sum('actual_weight'), 1),
        ];
    }

    /**
     * Figures for the Ghana desk's bento tiles. Each is a count or a sum over
     * stored data; nothing is estimated.
     */
    private function ghanaBento(int $companyId): array
    {
        return [
            'loaded_today' => StatusHistory::where('company_id', $companyId)
                ->where('new_status', 'loaded_for_shipment')
                ->whereDate('created_at', today())->count(),
            'in_transit_weight_kg' => round((float) Package::where('company_id', $companyId)
                ->whereHas('batch', fn ($q) => $q->whereIn('status', ['departed_china', 'in_transit']))
                ->sum('actual_weight'), 1),
            'awaiting_action' => Package::where('company_id', $companyId)
                ->whereIn('current_status', ['unidentified_package', 'discrepancy_reported', 'damaged_package'])
                ->count(),
        ];
    }

    /**
     * Money still owed to the company, per currency: the same sum the Reports
     * page shows as "Outstanding now" (charge minus paid, on every bill that
     * is not a draft). Only shown to company administrators.
     */
    private function outstandingBalances(int $companyId): array
    {
        return Consolidation::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', 'draft')
            ->selectRaw('currency, coalesce(sum(coalesce(charge_amount, total_cbm * coalesce(rate_per_cbm, 0)) - amount_paid), 0) as total')
            ->selectRaw('count(distinct case when coalesce(charge_amount, total_cbm * coalesce(rate_per_cbm, 0)) - amount_paid > 0.009 then customer_id end) as importers')
            ->groupBy('currency')
            ->get()
            ->map(fn ($row) => ['currency' => $row->currency, 'amount' => round((float) $row->total, 2), 'importers' => (int) $row->importers])
            ->filter(fn (array $row) => $row['amount'] > 0.009)
            ->values()
            ->all();
    }

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        /* An account that belongs to the control panel is not the staff portal's
           to sign in — and, decisively, not its to send anywhere either. This
           line used to be `redirect()->route('owner.dashboard')`, which is how
           the freight address became a door to control (owner, 29 September
           2026: *"it rather open the control portal … Fix this once and for
           all"*). It now hands back THIS address's own sign-in page. */
        if ($user->isPlatformOwner()) {
            return UsePortalIdentity::stepAside(__('That account belongs to the platform console, not the staff portal. Sign in here with a staff account.'));
        }

        $companyId = $user->company_id;
        $company = $user->company;
        $attentionStatuses = ['unidentified_package', 'discrepancy_reported', 'damaged_package'];
        $etaStats = $company ? $this->etaService->getAllMethodStats($company) : collect();
        $common = [
            'metrics' => [
                'expected' => Package::where('company_id', $companyId)->where('current_status', 'package_expected')->count(),
                'received_today' => Package::where('company_id', $companyId)->whereDate('received_at', today())->count(),
                'awaiting_shipment' => Package::where('company_id', $companyId)->whereIn('current_status', ['received_verified_china'])->count(),
                'needs_attention' => Package::where('company_id', $companyId)->whereIn('current_status', $attentionStatuses)->count(),
                'arrived_ghana' => Package::where('company_id', $companyId)->where('current_status', 'arrived_ghana')->count(),
                'customs' => Package::where('company_id', $companyId)->where('current_status', 'customs_clearance')->count(),
                'ready' => Package::where('company_id', $companyId)->where('current_status', 'ready_for_collection')->count(),
                'failed_notifications' => Notification::where('company_id', $companyId)->where('delivery_status', 'failed')->count(),
                'queued_notifications' => Notification::where('company_id', $companyId)->where('delivery_status', 'queued')->count(),
            ],
            // Money-safety warnings are for the people who can act on them:
            // company administrators. Operations staff get an empty list and
            // never see a banner they cannot do anything about.
            'warnings' => $user->isCompanyAdmin() && $company ? $this->moneySafety->warnings($company) : [],
            'etaStats' => $etaStats,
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
                ->addSelect(ShipmentBatchController::cartonCountSelect())
                ->whereNotIn('status', ['closed', 'cancelled'])->latest()->limit(4)->get(),
        ];

        $common['outstanding'] = $user->isCompanyAdmin() && $company ? $this->outstandingBalances($companyId) : null;

        if ($user->isChinaWarehouseStaff()) {
            $common['bento'] = $this->chinaBento($companyId);
            return Inertia::render('Staff/ChinaDashboard', $common);
        }
        if ($user->isGhanaOperationsStaff()) {
            $common['expectedArrivals'] = $this->expectedArrivals();
            $common['bento'] = $this->ghanaBento($companyId);
            return Inertia::render('Staff/GhanaDashboard', $common);
        }
        return Inertia::render('Dashboard', $common);
    }
}
