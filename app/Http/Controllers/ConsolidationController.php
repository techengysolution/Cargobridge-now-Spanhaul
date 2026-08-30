<?php

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\Package;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consolidations: one importer's packages grouped into a single chargeable
 * unit, priced by cubic metre (CBM).
 *
 * The company decides whether to consolidate at all. When it does, several
 * tracking numbers travel and are billed as one big package.
 */
class ConsolidationController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status');

        return Inertia::render('Consolidations/Index', [
            'consolidations' => Consolidation::query()
                ->with(['customer:id,name,customer_code', 'creator:id,name'])
                ->withCount('packages')
                ->when(in_array($status, Consolidation::STATUSES, true), fn ($q) => $q->where('status', $status))
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'filters' => ['status' => $status],
        ]);
    }

    /**
     * Created from the Packages page bulk bar. Every selected package must
     * belong to this company, to one importer, and to no other consolidation.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $packages = Package::with('customer')
            ->whereIn('id', $data['ids'])
            ->get();

        if ($packages->count() !== count(array_unique($data['ids']))) {
            return back()->with('error', 'Some of the selected packages could not be found.');
        }

        if ($packages->contains(fn (Package $package) => $package->consolidation_id)) {
            return back()->with('error', 'A selected package is already grouped. Remove it from its consolidation first.');
        }

        // A consolidation is one physical movement, so its members must be
        // at the same stage. Different statuses means different journeys.
        if ($packages->pluck('current_status')->unique()->count() !== 1) {
            return back()->with('error', 'Packages must be at the same status to form one consolidation.');
        }

        $customers = $packages->pluck('customer_id')->unique()->values();

        if ($customers->count() !== 1 || $customers->first() === null) {
            return back()->with('error', 'Select packages of one importer — a consolidation is charged to a single importer.');
        }

        $consolidation = DB::transaction(function () use ($packages, $customers, $request): Consolidation {
            $consolidation = Consolidation::create([
                'company_id' => $request->user()->company_id,
                'customer_id' => $customers->first(),
                'reference' => 'CONS-'.strtolower(\Illuminate\Support\Str::random(6)),
                'total_cbm' => 0,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            $consolidation->update(['reference' => sprintf('CONS-%05d', $consolidation->id)]);

            $packages->each(fn (Package $package) => $package->update(['consolidation_id' => $consolidation->id]));

            $consolidation->update(['total_cbm' => $consolidation->computedCbm()]);

            return $consolidation;
        });

        $this->activity->record('consolidation.created', $consolidation,
            "Grouped {$packages->count()} packages of {$consolidation->customer?->name} as {$consolidation->reference}.",
            companyId: $consolidation->company_id);

        return redirect()
            ->route('consolidations.show', $consolidation)
            ->with('success', "{$packages->count()} packages grouped as {$consolidation->reference}.");
    }

    public function show(Consolidation $consolidation): Response
    {
        return Inertia::render('Consolidations/Show', [
            'consolidation' => $consolidation->load(['customer:id,name,customer_code,phone', 'creator:id,name']),
            'packages' => $consolidation->packages()->orderBy('courier_tracking_number')->get(),
            'computedCbm' => $consolidation->computedCbm(),
            'computedCharge' => $consolidation->computedCharge(),
        ]);
    }

    public function update(Request $request, Consolidation $consolidation): RedirectResponse
    {
        $data = $request->validate([
            'rate_per_cbm' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'charge_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'total_cbm' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'currency' => ['nullable', Rule::in(['GHS', 'USD'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $consolidation->fill([
            'rate_per_cbm' => $data['rate_per_cbm'] ?? $consolidation->rate_per_cbm,
            'charge_amount' => $data['charge_amount'] ?? $consolidation->charge_amount,
            'currency' => $data['currency'] ?? $consolidation->currency,
            'notes' => $data['notes'] ?? $consolidation->notes,
        ]);

        // A manual CBM wins over the carton math until the operator asks to
        // recompute from dimensions.
        if (array_key_exists('total_cbm', $data) && $data['total_cbm'] !== null) {
            $consolidation->total_cbm = round((float) $data['total_cbm'], 3);
            $consolidation->cbm_overridden = abs((float) $data['total_cbm'] - $consolidation->computedCbm()) > 0.0005;
        }

        $consolidation->save();

        $this->activity->record('consolidation.updated', $consolidation,
            "Updated pricing for {$consolidation->reference}.",
            companyId: $consolidation->company_id);

        return back()->with('success', 'Consolidation saved.');
    }

    /** Recompute the volume from the members' carton dimensions. */
    public function recompute(Consolidation $consolidation): RedirectResponse
    {
        $consolidation->update([
            'total_cbm' => $consolidation->computedCbm(),
            'cbm_overridden' => false,
        ]);

        return back()->with('success', 'Volume recomputed from the packages\' dimensions.');
    }

    public function confirm(Consolidation $consolidation): RedirectResponse
    {
        $consolidation->update(['status' => 'confirmed']);

        $this->activity->record('consolidation.confirmed', $consolidation,
            "Confirmed {$consolidation->reference} for billing.",
            companyId: $consolidation->company_id);

        return back()->with('success', $consolidation->reference.' confirmed.');
    }

    public function removePackage(Consolidation $consolidation, Package $package): RedirectResponse
    {
        abort_unless($package->consolidation_id === $consolidation->id, 422, 'That package is not in this consolidation.');

        $package->update(['consolidation_id' => null]);

        if (! $consolidation->cbm_overridden) {
            $consolidation->update(['total_cbm' => $consolidation->computedCbm()]);
        }

        return back()->with('success', $package->courier_tracking_number.' removed from the group.');
    }

    /** Ungrouping deletes the consolidation and frees every member package. */
    public function destroy(Consolidation $consolidation): RedirectResponse
    {
        $reference = $consolidation->reference;

        DB::transaction(function () use ($consolidation): void {
            $consolidation->packages()->update(['consolidation_id' => null]);
            $consolidation->delete();
        });

        return redirect()
            ->route('consolidations.index')
            ->with('success', $reference.' deleted. Its packages are separate again.');
    }
}
