<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Package;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The importer's own cargo, in full — the "Batch 1" work the owner picked on
 * 26 September 2026, from notes/importer-portal-whats-missing-20260926.txt:
 *
 *   A · "See everything they own" — every package, searchable across the whole
 *       history, with the collected cargo in its own archive.
 *   B · "Pre-alert in bulk" — a supplier's list pasted in once, with a clear
 *       report of what was taken and what was not.
 *   C · "Where is my cargo, at a glance" — the journey of each package, with
 *       the date it reached each stage.
 *
 * The dashboard is unchanged and still shows the newest twelve: it is a
 * summary. This is where an importer with two hundred cartons goes to find one.
 *
 * Every query below is scoped to the customer ids this session's phone proved
 * it owns (see CustomerPortalController::customersForPhone) — the portal signs
 * importers in by phone, so there is no user for the company scope to work on.
 */
class ImporterPackageController extends Controller
{
    /** How many packages one page of the list holds. */
    private const PER_PAGE = 25;

    /** The most numbers one paste may carry. The owner's own case was 200. */
    private const MAX_BULK_LINES = 200;

    /**
     * The statuses an importer thinks in, mapped to the statuses we store.
     * Kept identical to PACKAGE_FILTER_GROUPS in resources/js/lib/packageList.js
     * — a test checks the two lists against each other so a new status cannot
     * land in one and not the other.
     */
    public const FILTER_GROUPS = [
        'at_warehouse' => ['package_expected', 'received_verified_china', 'unidentified_package', 'discrepancy_reported', 'damaged_package'],
        'in_transit' => ['loaded_for_shipment', 'departed_china', 'in_transit'],
        'ghana' => ['arrived_ghana', 'customs_clearance'],
        'ready' => ['ready_for_collection'],
    ];

    /** Cargo that is finished: collected, or written off. */
    public const ARCHIVE_STATUSES = ['delivered', 'collected', 'cancelled'];

    public function index(Request $request): Response
    {
        $customers = $this->portalCustomers($request);

        $ids = $customers->pluck('id')->all();

        $filters = [
            'q' => trim((string) $request->query('q')),
            'status' => (string) $request->query('status'),
            'company' => (string) $request->query('company'),
            'from' => (string) $request->query('from'),
            'to' => (string) $request->query('to'),
            'view' => $request->query('view') === 'archive' ? 'archive' : 'active',
        ];

        $query = Package::withoutGlobalScopes()
            ->whereIn('customer_id', $ids)
            ->with([
                'company:id,name',
                'batch:id,reference,shipping_method,estimated_arrival_at',
                'consolidation:id,reference',
                'histories' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
            ]);

        // Active by default, finished cargo behind the Archive tab.
        $view = $filters['view'];
        $query->when($view === 'archive',
            fn ($q) => $q->whereIn('current_status', self::ARCHIVE_STATUSES),
            fn ($q) => $q->whereNotIn('current_status', self::ARCHIVE_STATUSES));

        if ($filters['status'] !== '' && isset(self::FILTER_GROUPS[$filters['status']])) {
            $query->whereIn('current_status', self::FILTER_GROUPS[$filters['status']]);
        }

        if ($filters['company'] !== '' && $customers->contains('company_id', (int) $filters['company'])) {
            $query->whereIn('customer_id', $customers->where('company_id', (int) $filters['company'])->pluck('id'));
        }

        // "Registered between" — the day the importer told us about the carton.
        if ($filters['from'] !== '') {
            $query->whereDate(DB::raw('COALESCE(packages.expected_at, packages.created_at)'), '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate(DB::raw('COALESCE(packages.expected_at, packages.created_at)'), '<=', $filters['to']);
        }

        $this->applySearch($query, $filters['q']);

        $paginated = $query->orderByDesc(DB::raw('COALESCE(packages.expected_at, packages.created_at)'))
            ->orderByDesc('packages.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('Customer/Packages', [
            'packages' => [
                'data' => collect($paginated->items())->map(fn (Package $package): array => $this->row($package))->all(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
            ],
            'filters' => $filters,
            'facets' => [
                // What the tabs and the filters can offer, counted from the
                // importer's own rows so a filter that can only return nothing
                // is never shown.
                'active' => Package::withoutGlobalScopes()->whereIn('customer_id', $ids)
                    ->whereNotIn('current_status', self::ARCHIVE_STATUSES)->count(),
                'archive' => Package::withoutGlobalScopes()->whereIn('customer_id', $ids)
                    ->whereIn('current_status', self::ARCHIVE_STATUSES)->count(),
                'companies' => $customers->map(fn (Customer $customer): array => [
                    'company_id' => $customer->company_id,
                    'name' => $customer->company?->name,
                    'customer_code' => $customer->customer_code,
                ])->unique('company_id')->values()->all(),
            ],
            // A bulk pre-alert just handled, so the screen can show what was
            // taken and what was not instead of a one-line toast.
            'report' => $request->session()->pull('bulk_report'),
        ]);
    }

    /**
     * Every field an importer might have in front of them. The same list the
     * dashboard's search uses, so searching means one thing in this product —
     * the number the supplier gave them, our reference, the mark on the carton,
     * what the goods are, the company, the shipment.
     */
    private function applySearch($query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $digits = preg_replace('/[^0-9]/', '', $search);
        $digitsTerm = $digits !== '' ? '%'.$digits.'%' : null;

        $query->where(function ($inner) use ($term, $digitsTerm): void {
            $inner->where('packages.courier_tracking_number', 'like', $term)
                ->orWhere('packages.internal_package_id', 'like', $term)
                ->orWhere('packages.description', 'like', $term)
                ->orWhere('packages.shipping_mark', 'like', $term)
                ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $term))
                ->orWhereHas('batch', fn ($b) => $b->where('reference', 'like', $term))
                ->orWhereHas('consolidation', fn ($g) => $g->where('reference', 'like', $term));

            // People type the number off a carton with spaces or dashes in it.
            if ($digitsTerm !== null) {
                $inner->orWhere('packages.courier_tracking_number', 'like', $digitsTerm)
                    ->orWhere('packages.internal_package_id', 'like', $digitsTerm);
            }
        });
    }

    /** One row, as the list and the journey need it. */
    private function row(Package $package): array
    {
        return [
            'id' => $package->id,
            'secure_token' => $package->secure_token,
            'internal_package_id' => $package->internal_package_id,
            'courier_tracking_number' => $package->courier_tracking_number,
            'description' => $package->description,
            'shipping_method' => $package->shipping_method,
            'current_status' => $package->current_status,
            'expected_quantity' => $package->expected_quantity,
            'received_quantity' => $package->received_quantity,
            'actual_weight' => $package->actual_weight,
            'warehouse_location' => $package->warehouse_location,
            'expected_at' => optional($package->expected_at ?? $package->created_at)->toIso8601String(),
            'received_at' => optional($package->received_at)->toIso8601String(),
            'completed_at' => optional($package->completed_at)->toIso8601String(),
            'updated_at' => optional($package->updated_at)->toIso8601String(),
            'company' => $package->company ? ['name' => $package->company->name] : null,
            'batch' => $package->batch ? [
                'reference' => $package->batch->reference,
                'estimated_arrival_at' => optional($package->batch->estimated_arrival_at)->toIso8601String(),
            ] : null,
            'consolidation' => $package->consolidation ? ['reference' => $package->consolidation->reference] : null,
            'journey' => $this->journey($package),
        ];
    }

    /**
     * The journey, in one line: every stage this carton has actually reached,
     * with the date it got there, in the order the stages happen.
     *
     * Built from the package's own status history, so it is a record of what
     * happened rather than a re-reading of the current status — the two can
     * differ (a backward correction is recorded, not hidden), and the importer
     * is entitled to the same timeline the office sees. Duplicate entries for
     * one stage collapse to the first time it was reached, because "in transit"
     * twice is one fact about the carton, not two.
     *
     * The next stage is not invented here: the list shows what happened, and
     * the shipment's own arrival estimate where the company published one.
     *
     * @return array<int, array{status: string, at: ?string, location: ?string}>
     */
    private function journey(Package $package): array
    {
        $order = array_flip(Package::STATUSES);
        $seen = [];

        foreach ($package->histories as $history) {
            $status = (string) $history->new_status;
            if (isset($seen[$status])) {
                continue;
            }

            $seen[$status] = [
                'status' => $status,
                'at' => optional($history->created_at)->toIso8601String(),
                'location' => $history->location,
            ];
        }

        $journey = array_values($seen);
        usort($journey, fn (array $a, array $b): int => ($order[$a['status']] ?? 99) <=> ($order[$b['status']] ?? 99));

        return $journey;
    }

    /**
     * Pre-alert a supplier's list in one action.
     *
     * Every line is answered: accepted (registered, or claimed because the
     * warehouse already had that carton), or refused with the reason. Nothing
     * is silently dropped — an importer who pastes forty numbers and sees
     * "38 added" has to know about the other two.
     */
    public function bulkStore(Request $request, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        $customers = $this->portalCustomers($request);

        // The importer sees this sentence when the company is missing or is not
        // theirs — not "The customer id field is invalid", which tells a phone
        // user nothing, and nothing about what to do next.
        $companyMessage = __('Select a shipping company to pre-alert your list.');

        $data = $request->validate([
            'customer_id' => ['required', Rule::in($customers->pluck('id')->all())],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'numbers' => ['required', 'string', 'max:20000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'expected_quantity' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ], [
            'customer_id.required' => $companyMessage,
            'customer_id.in' => $companyMessage,
        ]);

        $customer = $customers->firstWhere('id', (int) $data['customer_id']);
        abort_unless($customer, 422, 'Selected shipping company is not linked to your account.');

        // One number per line, but a pasted column with commas, tabs, spaces or
        // a stray "TRACKING NO:" header should not become a hundred refusals.
        $lines = preg_split('/[\r\n,;\t]+/', (string) $data['numbers']) ?: [];
        $lines = collect($lines)->map(fn ($line) => trim((string) $line))->filter()->values();

        if ($lines->count() > self::MAX_BULK_LINES) {
            return back()->withErrors([
                'numbers' => __('That is :count numbers — please send them in batches of :max or fewer.', [
                    'count' => $lines->count(),
                    'max' => self::MAX_BULK_LINES,
                ]),
            ])->withInput();
        }

        $accepted = [];
        $rejected = [];
        $created = collect();
        $seenInPaste = [];

        foreach ($lines as $line) {
            $number = $this->normaliseNumber($line);

            if ($number === '') {
                continue; // a header row or a blank line is not an error to report
            }

            if (! preg_match('/\d{6,}/', $number)) {
                $rejected[] = ['number' => $number, 'reason' => __('This does not look like a tracking number — at least six digits, please.')];
                continue;
            }

            if (isset($seenInPaste[$number])) {
                $rejected[] = ['number' => $number, 'reason' => __('Listed twice in what you pasted — taken once.')];
                continue;
            }
            $seenInPaste[$number] = true;

            $existing = Package::withoutGlobalScopes()
                ->where('company_id', $customer->company_id)
                ->where('courier_tracking_number', $number)
                ->first();

            if ($existing) {
                if ($existing->customer_id === null) {
                    // The warehouse already has this carton and could not tell
                    // whose it was. Registering it is the claim.
                    $workflow->claimUnowned($existing, $customer, 'registered the tracking number in their account');
                    $accepted[] = [
                        'number' => $number,
                        'reference' => $existing->internal_package_id ?: $number,
                        'state' => 'claimed',
                    ];
                } elseif ((int) $existing->customer_id === (int) $customer->id) {
                    $accepted[] = [
                        'number' => $number,
                        'reference' => $existing->internal_package_id ?: $number,
                        'state' => 'already_mine',
                    ];
                } else {
                    $rejected[] = [
                        'number' => $number,
                        'reason' => __('Already registered with :company. Check the number, or contact your shipping company if it is not yours.', ['company' => $customer->company?->name]),
                    ];
                }

                continue;
            }

            $package = $workflow->createExpected([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'courier_tracking_number' => $number,
                'shipping_method' => $data['shipping_method'],
                'description' => $data['description'] ?? null,
                'expected_quantity' => $data['expected_quantity'] ?? 1,
                'shipping_mark' => $customer->currentShippingMark($customer->company),
                'quantity_unit' => 'cartons',
            ], notify: false);

            $created->push($package);
            $accepted[] = [
                'number' => $number,
                'reference' => $package->internal_package_id,
                'state' => 'registered',
            ];
        }

        // One message for the paste, never one per carton.
        $notified = 0;
        if ($created->isNotEmpty()) {
            $notified = $notifications->sendBulkPreAlert($created->map->fresh(['customer', 'company']));
        }

        return redirect()->route('customer.packages.index')->with('bulk_report', [
            'accepted' => $accepted,
            'rejected' => $rejected,
            'notified' => $notified,
            'company' => $customer->company?->name,
            // Plain sentences, one per case: each is translated on its own, so
            // the Chinese reader gets a Chinese sentence rather than a translation
            // of a plural rule written for English.
            'message' => match (true) {
                count($accepted) === 0 => __('Nothing was added — every number needs your attention.'),
                count($accepted) === 1 => __('One expected package added.'),
                default => __(':count expected packages added.', ['count' => count($accepted)]),
            },
        ]);
    }

    /**
     * A number as it should be stored and compared: the digits and letters of
     * the tracking number, without the spaces and dashes people type around it.
     * A supplier's list often arrives as "1Z 999 AA1 01 2345 6784".
     */
    private function normaliseNumber(string $line): string
    {
        $line = trim($line);
        if ($line === '') {
            return '';
        }

        // Keep the shape of a tracking number, drop the decoration.
        $clean = preg_replace('/[^A-Za-z0-9-]/', '', $line) ?? '';

        return strtoupper($clean);
    }

    /**
     * Whose cargo this session may see: the customers the signed-in phone
     * belongs to, by the one rule in Customer::forPortalPhone(). The session
     * value is written by the portal's own sign-in (see CustomerPortalController).
     */
    private function portalCustomers(Request $request)
    {
        $phone = (string) $request->session()->get('customer_phone_digits');

        return Customer::forPortalPhone($phone)->get();
    }
}
