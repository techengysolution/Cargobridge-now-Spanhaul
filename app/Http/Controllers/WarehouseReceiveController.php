<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\Warehouse;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseReceiveController extends Controller
{
    public function index(Request $request): Response
    {
        $tracking = trim($request->string('tracking')->toString());
        $package = $tracking ? Package::with('customer')->where('courier_tracking_number', $tracking)->first() : null;

        return Inertia::render('Receive/Index', [
            'tracking' => $tracking,
            'matchedPackage' => $package,
            'searched' => $tracking !== '',
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'city']),
        ]);
    }

    public function receive(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $request->user()->company_id)],
            'actual_weight' => ['required', 'numeric', 'gt:0'],
            'received_quantity' => ['required', 'integer', 'min:1'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['required', Rule::in(['good', 'damaged', 'incomplete', 'prohibited_hold'])],
            'warehouse_location' => ['required', 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $workflow->receive($package, $data);
        return redirect()->route('receive.index')->with('success', "{$package->internal_package_id} received and verified. Customer updates were queued.");
    }

    /**
     * Receive a whole packing list at once.
     *
     * Staff paste the tracking numbers they have written down (one per line,
     * or straight out of a spreadsheet). Every number that matches a package
     * an importer registered is marked received, and each importer gets one
     * WhatsApp message listing their own numbers. Anything unmatched is
     * reported back so staff can chase it.
     */
    public function bulk(Request $request, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'tracking_numbers' => ['required', 'string', 'max:20000'],
        ]);

        // Accept newlines, commas, semicolons, tabs or spaces as separators so
        // a copy straight from Excel or a notes app works unchanged.
        $numbers = collect(preg_split('/[\s,;]+/', $data['tracking_numbers']))
            ->map(fn ($number) => trim((string) $number))
            ->filter(fn ($number) => $number !== '')
            ->unique()
            ->values();

        if ($numbers->isEmpty()) {
            return back()->withErrors(['tracking_numbers' => 'Enter at least one tracking number.'])->withInput();
        }

        if ($numbers->count() > 500) {
            return back()->withErrors(['tracking_numbers' => 'Paste at most 500 tracking numbers at a time.'])->withInput();
        }

        $existing = Package::where('company_id', $companyId)
            ->whereIn('courier_tracking_number', $numbers)
            ->with('customer')
            ->get()
            ->keyBy('courier_tracking_number');

        $receivable = $existing->filter(fn (Package $package) => $package->current_status === 'package_expected')->values();

        $alreadyReceived = $existing
            ->reject(fn (Package $package) => $package->current_status === 'package_expected')
            ->map(fn (Package $package) => ['tracking' => $package->courier_tracking_number, 'status' => $package->current_status])
            ->values()
            ->all();

        $unmatchedNumbers = $numbers->reject(fn ($number) => $existing->has($number))->values();

        $warehouse = Warehouse::where('company_id', $companyId)->findOrFail((int) $data['warehouse_id']);

        $receivedCount = $receivable->isEmpty() ? 0 : $workflow->receiveBulk($receivable, $warehouse->id);
        $messageCount = $receivable->isEmpty() ? 0 : $notifications->sendBulkReceipt($receivable, $warehouse->name);

        // Nothing that lands in the warehouse goes unrecorded: every pasted
        // number with no matching registration is still saved as received,
        // without a customer, so staff can match it to its owner afterwards.
        $unassigned = $unmatchedNumbers->map(fn ($number) => $workflow->createReceivedUnassigned([
            'company_id' => $companyId,
            'courier_tracking_number' => $number,
            'warehouse_id' => $warehouse->id,
            'description' => 'Unregistered cargo',
        ]))->map(fn (Package $package) => ['tracking' => $package->courier_tracking_number, 'id' => $package->id])->all();

        $summary = collect([
            $receivedCount.' package(s) matched and received',
            $messageCount.' customer message(s) queued',
            count($unassigned) ? count($unassigned).' received, awaiting importer match' : null,
            count($alreadyReceived) ? count($alreadyReceived).' already received' : null,
        ])->filter()->implode(' · ');

        return redirect()->route('receive.index')
            ->with('success', $summary)
            ->with('bulk_result', [
                'received' => $receivedCount,
                'messages' => $messageCount,
                'already_received' => $alreadyReceived,
                'unmatched' => $unassigned,
            ]);
    }

    public function unidentified(Request $request, PackageWorkflowService $workflow): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $data = $request->validate([
            'courier_tracking_number' => ['required', 'string', 'max:100', Rule::unique('packages')->where('company_id', $companyId)],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'actual_weight' => ['nullable', 'numeric', 'gt:0'],
            'received_quantity' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:2000'],
            'shipping_mark' => ['nullable', 'string', 'max:100'],
            'warehouse_location' => ['required', 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $data['company_id'] = $companyId;
        $data['condition'] = 'unverified';

        $package = $workflow->createUnidentified($data);
        return redirect()->route('receive.index')->with('success', "Unidentified package {$package->internal_package_id} saved to the exceptions queue.");
    }
}
