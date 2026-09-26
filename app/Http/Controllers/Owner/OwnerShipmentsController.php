<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Support\PackageTotals;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every shipment batch across every shipping company.
 *
 * The owner has no company_id, so the BelongsToCompany global scope does not
 * narrow these queries. withoutGlobalScopes() is used where a count must stay
 * platform-wide regardless of who happens to be authenticated.
 */
class OwnerShipmentsController extends Controller
{
    public const STATUSES = ShipmentBatch::STATUSES;

    public function __invoke(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $status = (string) $request->query('status');
        $method = (string) $request->query('method');

        $batches = ShipmentBatch::query()
            ->with('company:id,name,slug')
            ->withCount('packages')
            // Cartons as well as package rows: the owner reads this screen as
            // "how much cargo is on the shipment", and one record is often
            // several cartons (see PackageTotals::cartonsSql()).
            ->addSelect(['cartons_count' => Package::withoutGlobalScopes()
                ->selectRaw(PackageTotals::cartonsSql())
                ->whereColumn('packages.shipment_batch_id', 'shipment_batches.id')])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('reference', 'like', $like)
                        ->orWhere('vessel_reference', 'like', $like)
                        ->orWhere('flight_reference', 'like', $like)
                        ->orWhere('container_reference', 'like', $like);
                });
            })
            ->when(in_array($status, self::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when(in_array($method, ['air', 'sea'], true), fn ($query) => $query->where('shipping_method', $method))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Owner/Shipments/Index', [
            'batches' => $batches,
            'filters' => ['search' => $search, 'status' => $status, 'method' => $method],
            'totals' => [
                'all' => ShipmentBatch::withoutGlobalScopes()->count(),
                'open' => ShipmentBatch::withoutGlobalScopes()->whereNotIn('status', ['closed', 'cancelled'])->count(),
                'packages_in_open' => Package::withoutGlobalScopes()
                    ->whereNotNull('shipment_batch_id')
                    ->whereIn('shipment_batch_id', ShipmentBatch::withoutGlobalScopes()
                        ->whereNotIn('status', ['closed', 'cancelled'])->pluck('id'))
                    ->count(),
                'by_method' => ShipmentBatch::withoutGlobalScopes()
                    ->selectRaw('shipping_method, count(*) as total')
                    ->groupBy('shipping_method')
                    ->pluck('total', 'shipping_method'),
            ],
        ]);
    }
}
