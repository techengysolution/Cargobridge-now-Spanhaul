<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Package;
use App\Services\PackageWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cargo details recorded on arrival in Ghana.
 *
 * Some shipping companies weigh and measure a carton in China the day it lands
 * in the warehouse; others do it when the cargo reaches Ghana, and until now
 * there was nowhere to do that second way — the details were asked for at the
 * China receiving desk and nowhere else. This is the desk for the companies that
 * work that way: the cargo that has arrived but has no weight or measurements
 * yet, in one list, with the fields right there to fill in.
 *
 * Nothing here changes a package's status: recording a weight does not move
 * cargo, it only says what the carton is, so billing and the importer's record
 * can be complete.
 */
class CargoDetailController extends Controller
{
    /** How many packages one page of the worklist shows. */
    private const PAGE_SIZE = 40;

    public function index(Request $request): Response
    {
        $company = $request->user()->company;

        $rows = Package::query()
            ->where('company_id', $company->id)
            ->whereIn('current_status', $this->waitingStatuses())
            ->where(function ($query): void {
                // Anything missing a weight, or any of the three measurements.
                $query->whereNull('actual_weight')
                    ->orWhereNull('length_cm')
                    ->orWhereNull('width_cm')
                    ->orWhereNull('height_cm');
            })
            ->with('customer:id,name,customer_code,shipping_mark')
            ->orderBy('received_at')
            ->orderBy('id')
            ->limit(self::PAGE_SIZE)
            ->get();

        $waiting = Package::query()
            ->where('company_id', $company->id)
            ->whereIn('current_status', $this->waitingStatuses())
            ->where(function ($query): void {
                $query->whereNull('actual_weight')
                    ->orWhereNull('length_cm')
                    ->orWhereNull('width_cm')
                    ->orWhereNull('height_cm');
            })
            ->count();

        return Inertia::render('Packages/Details', [
            'company' => $company->only(['id', 'name', 'cargo_detail_stage']),
            'waiting' => $waiting,
            'rows' => $rows->map(fn (Package $package): array => [
                'id' => $package->id,
                'internal_package_id' => $package->internal_package_id,
                'courier_tracking_number' => $package->courier_tracking_number,
                'shipping_mark' => $package->shipping_mark,
                'importer' => $package->customer?->name,
                'customer_code' => $package->customer?->customer_code,
                'status' => $package->current_status,
                'cartons' => $package->received_quantity,
                'expected_cartons' => $package->expected_quantity,
                'actual_weight' => $package->actual_weight,
                'length_cm' => $package->length_cm,
                'width_cm' => $package->width_cm,
                'height_cm' => $package->height_cm,
                'warehouse_location' => $package->warehouse_location,
                'arrived_days_ago' => $package->received_at
                    ? (int) $package->received_at->startOfDay()->diffInDays(now()->startOfDay())
                    : null,
                'volume_hint' => $package->cbm > 0 ? round($package->cbm, 3) : null,
            ])->all(),
        ]);
    }

    /**
     * Record what a carton weighs and measures.
     *
     * Cartons, weight and measurements in one action, because the person with
     * the tape measure has all three in front of them. The volume the system
     * will bill for is recomputed from the measurements straight away.
     */
    public function store(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        $this->authorizeCompany($request, $package);

        $data = $request->validate([
            'received_quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'actual_weight' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'length_cm' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'width_cm' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'height_cm' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'warehouse_location' => ['nullable', 'string', 'max:100'],
        ]);

        if (collect($data)->filter(fn ($value) => $value !== null && $value !== '')->isEmpty()) {
            return back()->with('error', 'Nothing was entered for that carton.');
        }

        $workflow->updateDetails($package, $data);

        return back()->with('success', "{$package->internal_package_id} details saved.");
    }

    /** Statuses where a carton is physically in Ghana and can be measured. */
    private function waitingStatuses(): array
    {
        return ['arrived_ghana', 'customs_clearance', 'ready_for_collection'];
    }

    private function authorizeCompany(Request $request, Package $package): void
    {
        abort_unless((int) $package->company_id === (int) $request->user()->company_id, 403);
    }
}
