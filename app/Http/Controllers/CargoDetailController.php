<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\PackageAttachment;
use App\Services\PackageWorkflowService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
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

        /* How many cartons are in Ghana AT ALL — measured or not.
           The empty list has two very different meanings, and sending only the
           "waiting" count made the screen pick the wrong sentence for the common
           one. The owner, looking at his own account on 29 September 2026, was
           shown "Every arrived carton has its details recorded. Nothing is
           waiting." while in truth nothing had arrived yet: his nine cartons were
           three in the China warehouse and six loaded for shipment. This count is
           what tells the two apart. */
        $arrived = Package::query()
            ->where('company_id', $company->id)
            ->whereIn('current_status', $this->waitingStatuses())
            ->count();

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
            'arrived' => $arrived,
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
                /* The importer's price for this carton, beside the fields that
                   decide it (owner, 30 September 2026). Money on this screen is
                   the importer's price only — never a cost or a margin. */
                'price' => \App\Support\CartonPrice::for($package),
                'photos' => (int) $package->attachments()->where('type', self::PHOTO_TYPE)->count(),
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
            return back()->with('error', __('Nothing was entered for that carton.'));
        }

        // This screen exists for the office that measures on arrival.
        $workflow->updateDetails($package, $data, 'ghana');

        /* The carton has been measured and so leaves this worklist — it is no
           longer missing anything. Without the figure travelling with the
           confirmation, the person who typed the numbers would never see what
           they came to. The importer's price only; the panel says so. */
        return back()
            ->with('success', __(':package details saved.', ['package' => $package->internal_package_id]))
            ->with('just_measured', [
                'internal_package_id' => $package->internal_package_id,
                'price' => \App\Support\CartonPrice::for($package->fresh()),
            ]);
    }

    /** The attachment type used for cartons photographed in the warehouse. */
    private const PHOTO_TYPE = 'cargo_detail';

    /**
     * Photograph a carton as it is measured.
     *
     * A photo settles the arguments a tape measure cannot: which carton was
     * weighed, how it was packed, whether the corner was already dented. It is
     * stored against the package like the courier labels are, and like those it
     * is staff material — the importer's own photos are their supplier's job.
     */
    public function storePhoto(Request $request, Package $package): JsonResponse|RedirectResponse
    {
        $this->authorizeCompany($request, $package);

        $data = $request->validate([
            'photo' => ['required', 'string', 'max:14000000'],
        ]);

        $base64 = $data['photo'];
        if (str_contains($base64, ',')) {
            $base64 = explode(',', $base64, 2)[1];
        }

        $binary = base64_decode($base64, true);

        if ($binary === false || strlen($binary) < 100) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'That photo could not be read. Please take it again.'], 422);
            }

            return back()->with('error', __('That photo could not be read. Please take it again.'));
        }

        $path = self::PHOTO_TYPE.'/'.$package->id.'/cargo-'.now()->format('Ymd-His').'-'.Str::random(6).'.jpg';

        Storage::disk('public')->put($path, $binary);

        $attachment = PackageAttachment::create([
            'package_id' => $package->id,
            'disk' => 'public',
            'path' => $path,
            'type' => self::PHOTO_TYPE,
            'original_name' => 'cargo-photo-'.$package->internal_package_id.'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($binary),
            'customer_visible' => false,
            'uploaded_by' => $request->user()->id,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'package_id' => $package->id,
                'attachment' => ['id' => $attachment->id, 'url' => $attachment->safeUrl()],
                'photos' => $package->attachments()->where('type', self::PHOTO_TYPE)->count(),
            ]);
        }

        return back()->with('success', 'Photo saved for '.$package->internal_package_id.'.');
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
