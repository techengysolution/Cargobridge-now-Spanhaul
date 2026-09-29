<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PackageAttachment;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use App\Services\PackingListAiParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseReceiveController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;
        $tracking = trim($request->string('tracking')->toString());
        $package = $tracking
            ? Package::with('customer')->where('company_id', $companyId)->where('courier_tracking_number', $tracking)->first()
            : null;

        if ($package?->customer) {
            $mark = $package->customer->currentShippingMark($request->user()->company);
            $package->customer->setAttribute('shipping_mark', $mark);
            $package->setAttribute('current_shipping_mark', $mark);
        }

        /* The other thing a scanner can send: the group barcode printed on a
           consolidation's label sheet. A shipment of 200 cartons arrives as one
           delivery, and the desk should not scan 200 boxes to say so — so a
           group scan is resolved here and handed to the screen, which offers the
           whole list to the existing bulk receive. */
        $group = null;
        if ($tracking !== '' && ! $package) {
            $group = Consolidation::where('company_id', $companyId)
                ->where('reference', strtoupper($tracking))
                ->with(['customer:id,name,customer_code,location', 'packages'])
                ->first();

            if ($group && $group->packages->isEmpty()) {
                $group = null;
            }
        }

        $suggestions = collect();
        if ($tracking !== '' && ! $package && ! $group) {
            $suggestions = $this->findSimilarPackages($companyId, $tracking);
        }

        return Inertia::render('Receive/Index', [
            'tracking' => $tracking,
            'matchedPackage' => $package,
            'group' => $group ? [
                'id' => $group->id,
                'reference' => $group->reference,
                'status' => $group->status,
                'importer' => $group->customer?->name,
                'importer_code' => $group->customer?->customer_code,
                'destination' => $group->customer?->location,
                'cartons' => (int) $group->packages->sum(fn (Package $package): int => (int) ($package->received_quantity ?: $package->expected_quantity ?: 1)),
                // Already-booked cartons are shown but not re-submitted: the
                // bulk receive is idempotent, and the desk should see at a glance
                // what is left to do.
                'awaiting' => $group->packages->where('current_status', 'package_expected')->pluck('courier_tracking_number')->filter()->values()->all(),
                'booked' => $group->packages->where('current_status', '!=', 'package_expected')->pluck('courier_tracking_number')->filter()->values()->all(),
                'all_trackings' => $group->packages->pluck('courier_tracking_number')->filter()->values()->all(),
            ] : null,
            'searched' => $tracking !== '',
            'suggestions' => $suggestions,
            'warehouses' => Warehouse::where('company_id', $companyId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'city']),
            // So the desk can say whose carton this is the moment the barcode
            // does not match: an unidentified package belongs to nobody, and a
            // package that belongs to nobody can never appear in a portal.
            'importers' => $this->importerOptions($companyId),
            // Received packages with no owner yet — staff must chase these.
            'awaitingOwner' => Package::where('company_id', $companyId)
                ->whereNull('customer_id')
                ->where('current_status', 'received_verified_china')
                ->with('warehouse')
                ->latest('received_at')->limit(20)->get(),
        ]);
    }

    /**
     * Importers of this company, light enough for the receive screen to hold and
     * filter as the desk types a name, code, phone or mark.
     */
    private function importerOptions(int $companyId): \Illuminate\Support\Collection
    {
        $company = Company::find($companyId);

        return Customer::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'customer_code', 'phone', 'shipping_mark'])
            ->map(function (Customer $customer) use ($company): array {
                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'customer_code' => $customer->customer_code,
                    'phone' => $customer->phone,
                    'shipping_mark' => $company ? $customer->currentShippingMark($company) : $customer->shipping_mark,
                ];
            });
    }

    /**
     * Find expected packages whose courier number is close to the scanned one.
     * A single missing/extra digit (like 435322492298732 vs 43522492298732)
     * is distance 1. We surface up to 5 closest with distance <=3 or substring
     * containment, so warehouse staff sees "Did you mean?" instead of only
     * "No matching registration".
     */
    private function findSimilarPackages(int $companyId, string $scanned): \Illuminate\Support\Collection
    {
        $scanned = trim($scanned);
        if ($scanned === '' || strlen($scanned) < 5) {
            return collect();
        }

        $len = strlen($scanned);
        // Pull recent expected packages, filter by length within ±3 to keep it cheap
        $candidates = Package::where('company_id', $companyId)
            ->where('current_status', 'package_expected')
            ->whereRaw('LENGTH(courier_tracking_number) BETWEEN ? AND ?', [$len - 3, $len + 3])
            ->with('customer:id,name,customer_code')
            ->latest('updated_at')
            ->limit(300)
            ->get(['id', 'internal_package_id', 'courier_tracking_number', 'description', 'customer_id', 'expected_quantity', 'shipping_method', 'updated_at']);

        $scored = $candidates->map(function (Package $pkg) use ($scanned) {
            $candidate = (string) $pkg->courier_tracking_number;
            $distance = levenshtein($scanned, $candidate);
            // levenshtein returns -1 if strings >255; fall back to large distance
            if ($distance < 0) {
                $distance = 99;
            }
            // Bonus: substring containment is often a typo (missing char in middle)
            $contains = str_contains($candidate, $scanned) || str_contains($scanned, $candidate);
            // Also check if one char removed makes them equal (common miss)
            $oneOff = $this->isOneCharOff($scanned, $candidate);

            return [
                'package' => $pkg,
                'distance' => $distance,
                'contains' => $contains,
                'oneOff' => $oneOff,
            ];
        })->filter(function ($row) {
            // Keep if distance small, or contains, or one-char off
            return $row['distance'] <= 3 || $row['contains'] || $row['oneOff'];
        })->sortBy([
            ['distance', 'asc'],
            ['oneOff', 'desc'],
            ['contains', 'desc'],
        ])->take(5)->map(function ($row) use ($scanned) {
            $pkg = $row['package'];
            $expected = $pkg->courier_tracking_number;
            // Build a visual diff hint: where does it differ?
            $hint = $this->diffHint($scanned, $expected);

            return [
                'id' => $pkg->id,
                'internal_package_id' => $pkg->internal_package_id,
                'courier_tracking_number' => $expected,
                'scanned' => $scanned,
                'description' => $pkg->description,
                'customer_name' => $pkg->customer?->name,
                'customer_code' => $pkg->customer?->customer_code,
                'expected_quantity' => $pkg->expected_quantity,
                'shipping_method' => $pkg->shipping_method,
                'distance' => $row['distance'],
                'is_one_char_off' => $row['oneOff'],
                'hint' => $hint,
            ];
        })->values();

        return $scored;
    }

    private function isOneCharOff(string $a, string $b): bool
    {
        $lenA = strlen($a);
        $lenB = strlen($b);
        if (abs($lenA - $lenB) !== 1) {
            return false;
        }
        // Ensure $a is longer
        if ($lenB > $lenA) {
            [$a, $b] = [$b, $a];
            $lenA = strlen($a);
            $lenB = strlen($b);
        }
        // $a is 1 longer than $b – try removing each char from $a
        for ($i = 0; $i < $lenA; $i++) {
            if (substr($a, 0, $i) . substr($a, $i + 1) === $b) {
                return true;
            }
        }
        return false;
    }

    private function diffHint(string $scanned, string $expected): string
    {
        // Simple hint for UI: show where they diverge, e.g. "missing 3 at position 4"
        $lenS = strlen($scanned);
        $lenE = strlen($expected);
        $min = min($lenS, $lenE);
        for ($i = 0; $i < $min; $i++) {
            if ($scanned[$i] !== $expected[$i]) {
                // Check if expected has extra char
                if ($lenE > $lenS && $i + 1 < $lenE && $expected[$i + 1] === $scanned[$i]) {
                    return "Expected has extra '{$expected[$i]}' at position ".($i + 1);
                }
                if ($lenS > $lenE && $i + 1 < $lenS && $scanned[$i + 1] === $expected[$i]) {
                    return "Scanned has extra '{$scanned[$i]}' at position ".($i + 1);
                }
                return "Differs at position ".($i + 1).": scanned '{$scanned[$i]}' vs expected '{$expected[$i]}'";
            }
        }
        if ($lenE > $lenS) {
            return "Expected longer by ".($lenE - $lenS)." digit(s): missing '".substr($expected, $lenS)."' at end";
        }
        if ($lenS > $lenE) {
            return "Scanned longer by ".($lenS - $lenE)." digit(s)";
        }
        return "Same length, differs somewhere";
    }

    public function receive(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        // Companies that weigh and measure on arrival in Ghana do not have the
        // numbers yet at this desk, so asking for them here would block a
        // perfectly good receipt. Their office fills them in at /cargo-details.
        $detailsHere = $request->user()->company->recordsDetailsInChina();
        $required = $detailsHere ? 'required' : 'nullable';

        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $request->user()->company_id)],
            'actual_weight' => [$required, 'numeric', 'gt:0'],
            'received_quantity' => [$required, 'integer', 'min:1'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'condition' => [$required, Rule::in(['good', 'damaged', 'incomplete', 'prohibited_hold'])],
            'warehouse_location' => [$required, 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
            'label_photo' => ['nullable', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
        ]);

        // A carton received without an inspection still has a condition: nobody
        // has looked inside it yet. The bulk desk already records it this way.
        if (! $detailsHere) {
            $data['condition'] ??= 'unverified';
        }

        $labelPhoto = $data['label_photo'] ?? null;
        $labelMethod = $data['label_scan_method'] ?? null;
        unset($data['label_photo'], $data['label_scan_method']);

        $workflow->receive($package, $data);

        if ($labelPhoto) {
            $this->storeLabelPhoto($package, $labelPhoto, $labelMethod, $request);
        }

        // The verification screen has done its job, so it closes: the redirect
        // drops the ?tracking= that opened it, and the desk gets a plain
        // confirmation of what was just verified. An operator who cannot tell
        // whether the carton saved will verify it twice, or walk away believing
        // it saved when it did not.
        return redirect()->route('receive.index')
            ->with('success', __(':package received and verified. Customer updates were queued.', ['package' => $package->internal_package_id]))
            ->with('just_verified', [
                'internal_package_id' => $package->internal_package_id,
                'courier_tracking_number' => $package->courier_tracking_number,
                'customer' => $package->customer?->name,
                'quantity' => (int) ($package->received_quantity ?? 0),
                'weight' => $package->actual_weight !== null ? (float) $package->actual_weight : null,
                'location' => $package->warehouse_location,
                'condition' => $package->condition,
                'verified_at' => now()->toIso8601String(),
                'verified_by' => $request->user()->name,
            ]);
    }

    /**
     * Attach courier label photo to existing package (for reference and future WhatsApp media)
     */
    public function attachLabelPhoto(Request $request, Package $package): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'label_photo' => ['required', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
        ]);

        $attachment = $this->storeLabelPhoto($package, $data['label_photo'], $data['label_scan_method'] ?? null, $request);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'attachment' => $attachment, 'package_id' => $package->id]);
        }

        return back()->with('success', 'Label photo attached to '.$package->courier_tracking_number.' for reference.');
    }

    private function storeLabelPhoto(Package $package, ?string $base64Image, ?string $method, Request $request): ?PackageAttachment
    {
        if (! $base64Image) return null;

        try {
            $base64 = $base64Image;
            if (str_contains($base64, ',')) {
                $base64 = explode(',', $base64, 2)[1];
            }
            $binary = base64_decode($base64, true);
            if (! $binary) return null;

            $filename = 'label-'.now()->format('Ymd-His').'-'.Str::random(6).'.jpg';
            $dir = 'package-labels/'.$package->id;
            $path = $dir.'/'.$filename;

            Storage::disk('public')->put($path, $binary);

            return PackageAttachment::create([
                'package_id' => $package->id,
                'disk' => 'public',
                'path' => $path,
                'type' => 'label',
                'original_name' => 'courier-label-'.$package->courier_tracking_number.'.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => strlen($binary),
                'customer_visible' => false,
                'uploaded_by' => $request->user()->id,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Label photo store failed', ['package' => $package->id, 'error' => $e->getMessage(), 'method' => $method]);
            return null;
        }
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
    /**
     * Receive a whole packing list at once.
     *
     * Two paste formats are accepted:
     *   - one tracking number per line (or comma/space separated), or
     *   - two spreadsheet columns pasted together, i.e. "TRACK<tab>MARK" per
     *     line, where MARK is the shipping mark on the carton (usually the
     *     importer's own code).
     *
     * With a mark, an unregistered package is matched straight to its
     * importer and they are notified. Without a match it is still recorded
     * as received, unassigned, so staff can attach it later.
     */
    public function bulk(Request $request, PackageWorkflowService $workflow, CustomerNotificationService $notifications): RedirectResponse
    {
        $company = $request->user()->company;
        $companyId = (int) $company->id;

        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'tracking_numbers' => ['required', 'string', 'max:30000'],
        ]);

        $customers = Customer::where('company_id', $companyId)->where('is_active', true)->get();

        $rows = $this->parsePackingList($data['tracking_numbers'], $customers, $company);

        if ($rows->isEmpty()) {
            return back()->withErrors(['tracking_numbers' => 'Enter at least one tracking number.'])->withInput();
        }
        if ($rows->count() > 500) {
            return back()->withErrors(['tracking_numbers' => 'Paste at most 500 rows at a time.'])->withInput();
        }

        $warehouse = Warehouse::where('company_id', $companyId)->findOrFail((int) $data['warehouse_id']);

        /* Which packages are already on file is asked the way the RECORDS will
           answer it, in every environment.

           Production is MySQL, which compares strings without regard to case, so
           "joshua" and "Joshua" are the same package. The test bed is SQLite,
           which compares them with regard to it. Written as a plain whereIn(),
           this lookup therefore found the package in production and MISSED it in
           the tests — the same code behaving two ways, which is exactly how the
           batch that died on 29 September got past every check. The comparison
           is now explicit, so the answer is the same wherever this runs. */
        $wantedKeys = $rows->pluck('tracking')
            ->map(fn ($tracking) => mb_strtoupper((string) $tracking))
            ->unique()
            ->values()
            ->all();

        $existing = Package::where('company_id', $companyId)
            ->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(courier_tracking_number)'), $wantedKeys)
            ->with('customer')
            ->get()
            /* Keyed the same way — see the note on the dedupe above — so a row
               that differs only in case is recognised as an existing package
               instead of arriving as a duplicate insert. */
            ->keyBy(fn (Package $package) => mb_strtoupper((string) $package->courier_tracking_number));

        $received = collect();
        $alreadyReceived = collect();
        $autoAssigned = collect();
        $marksUpdated = collect();
        $unassigned = collect();
        /* Rows the database refused — reported to the desk, never a 500. */
        $duplicates = collect();

        foreach ($rows as $row) {
            $tracking = $row['tracking'];
            $mark = $row['mark'];
            /* The same key the database uses. */
            $key = mb_strtoupper($tracking);

            if ($existing->has($key)) {
                $package = $existing->get($key);

                if ($package->current_status === 'package_expected') {
                    $received->push($package);

                    continue;
                }

                // Already received. If it has no owner and this paste supplies a
                // mark, back-fill it so the mark represents the person; assign
                // straight away when the mark matches a customer.
                if (! $package->customer_id && $mark) {
                    $package->update(['shipping_mark' => $mark]);
                    $match = $this->matchCustomer($customers, $mark, $company);
                    if ($match) {
                        $workflow->assignToCustomer($package, $match);
                        $autoAssigned->push(['tracking' => $tracking, 'customer' => $match->name]);
                    } else {
                        $marksUpdated->push(['tracking' => $tracking, 'mark' => $mark]);
                    }

                    continue;
                }

                $alreadyReceived->push(['tracking' => $tracking, 'status' => $package->current_status]);

                continue;
            }

            // Not registered. Try to match by shipping mark to an importer.
            $match = $mark ? $this->matchCustomer($customers, $mark, $company) : null;

            /* The insert itself, guarded.
               ─────────────────────────────────────────────────────────────────
               The owner's 500, 29 September 2026: this loop was halfway through
               a day's list when MySQL refused one row, and the exception took
               the whole request with it — the desk saw "Server error", the rows
               already filed stayed filed, and nobody could say which. A row the
               database will not take is a row the desk must SEE, so it is caught,
               named, and reported; everything else in the batch still lands. */
            try {
                if ($match) {
                    $package = $workflow->createReceivedUnassigned([
                        'company_id' => $companyId,
                        'courier_tracking_number' => $tracking,
                        'shipping_mark' => $mark,
                        'warehouse_id' => $warehouse->id,
                        'description' => 'Received from packing list',
                    ]);
                    $workflow->assignToCustomer($package, $match);
                    $autoAssigned->push(['tracking' => $tracking, 'customer' => $match->name]);
                } else {
                    $package = $workflow->createReceivedUnassigned([
                        'company_id' => $companyId,
                        'courier_tracking_number' => $tracking,
                        'shipping_mark' => $mark,
                        'warehouse_id' => $warehouse->id,
                        'description' => 'Unregistered cargo',
                    ]);
                    $unassigned->push(['tracking' => $tracking, 'id' => $package->id, 'mark' => $mark]);
                }
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                $duplicates->push(['tracking' => $tracking, 'mark' => $mark]);
            }
        }

        $receivedCount = $received->isEmpty() ? 0 : $workflow->receiveBulk($received, $warehouse->id);
        $messageCount = 0;
        if ($received->isNotEmpty()) {
            $messageCount += $notifications->sendBulkReceipt($received, $warehouse->name);
        }
        // Each auto-assigned package already queued its own message on assign.
        $messageCount += $autoAssigned->count();

        $summary = collect([
            $receivedCount ? $receivedCount.' matched and received' : null,
            $autoAssigned->count() ? $autoAssigned->count().' matched to an importer by mark' : null,
            $marksUpdated->count() ? $marksUpdated->count().' mark(s) recorded' : null,
            $unassigned->count() ? $unassigned->count().' received, awaiting match' : null,
            $messageCount ? $messageCount.' message(s) queued' : null,
            $alreadyReceived->count() ? $alreadyReceived->count().' already received' : null,
            $duplicates->count() ? $duplicates->count().' refused by the records (see below)' : null,
        ])->filter()->implode(' · ') ?: 'Nothing to receive.';

        return redirect()->route('receive.index')
            ->with('success', $summary)
            ->with('bulk_result', [
                'received' => $receivedCount,
                'messages' => $messageCount,
                'assigned' => $autoAssigned->all(),
                'marks_updated' => $marksUpdated->all(),
                'unmatched' => $unassigned->all(),
                'already_received' => $alreadyReceived->all(),
                'duplicates' => $duplicates->all(),
            ]);
    }

    /**
     * Turn a pasted packing list into rows of ['tracking' => ..., 'mark' => ...].
     *
     * A tab on a line means two spreadsheet columns were copied together, so
     * the text after the first tab is the shipping mark. Any other separator
     * (newline, comma, semicolon, space) splits single-column tracking numbers.
     */
    private function parsePackingList(string $raw, $customers, $company = null)
    {
        // Each line is one package: the FIRST value is the tracking number and
        // everything after it (which may itself contain spaces, e.g. a name) is
        // the shipping mark. A line with a single value has no mark.
        /* This path deliberately keeps its own, plainer reading: the desk is
           pasting numbers IT recorded (PL-0001 and the like) plus the mark from
           the carton, so the shapes are its own and not a courier's. The rule
           engine is for supplier pastes and lives in the preview; here, first
           token is the number and the rest of the line is the mark.

           Tried the rule engine on this path first: it refused the desk's own
           internal numbers and 20+ packing-list tests went red — a rule set that
           cannot read the house's own numbers is the wrong rule set for this
           door. */
        return collect(explode("\n", $raw))
            ->map(fn ($line) => trim($line))
            ->filter(fn ($line) => $line !== '')
            ->flatMap(function ($line) {
                $parts = preg_split('/[\s,;]+/', $line, 2);
                $first = trim((string) ($parts[0] ?? ''));
                if ($first === '') {
                    return [];
                }
                $rest = trim((string) ($parts[1] ?? ''));

                /* THE LIST IS WRITTEN NAME-FIRST MORE OFTEN THAN WE ASSUMED.
                   ───────────────────────────────────────────────────────────────
                   A China warehouse writes its lists the way it talks: the
                   importer first, then the waybill — "Adams  JT0017898832423".
                   Read first-token-first, "Adams" becomes the package's number
                   and the real waybill becomes its mark. That is not a cosmetic
                   error: two importers sharing a first name are then the SAME
                   tracking number to the database, and the second row of the
                   list dies on the unique index — the owner's 500, 29 September
                   2026, halfway through a day's cargo with the earlier rows
                   already filed.

                   So before trusting a word as a number, ask whether the line
                   carries a courier number anywhere. If it does, THAT is the
                   tracking number and the words around it are the mark — the
                   same judgement the AI preview makes, from the same code, so
                   the two doors can no longer disagree.

                   What is deliberately unchanged: a line whose first token is
                   the desk's own house number (PL-0001, PL-NO-DETAILS,
                   CLEAN-SEA-1) is read exactly as before, because there is no
                   courier number later on the line to prefer. That behaviour is
                   pinned by regression tests from the day this door was built.
                */
                $courier = \App\Support\PackingListParser::courierNumberIn($line);
                if ($courier !== null && strtoupper($first) !== strtoupper($courier)) {
                    /* Everything else on the line is the mark — with the waybill
                       itself taken out of it, or the mark becomes "Adams
                       JT0017898832423" and matches no importer at all. */
                    $leftover = preg_replace('/\s+/u', ' ', str_ireplace($courier, ' ', $line)) ?? '';

                    return [[
                        'tracking' => $courier,
                        'mark' => trim($leftover) !== '' ? trim($leftover) : null,
                        'reordered' => true,
                    ]];
                }

                return [['tracking' => $first, 'mark' => $rest !== '' ? $rest : null]];
            })
            /* One package per number, compared the way the DATABASE compares
               them: `unique('tracking')` is byte-for-byte, while MySQL's unique
               index is not case-sensitive — so "joshua" and "Joshua" both
               survived this line and the insert died on the second one. */
            ->unique(fn ($row) => mb_strtoupper($row['tracking']))
            ->values();
    }

    /**
     * Match a shipping mark to an importer.
     *
     * The mark on a carton is usually the mark the app gave the importer
     * (their name plus a unique number), their code, or their name as
     * written on the parcel — so match against all three.
     */
    private function matchCustomer($customers, string $mark, Company $company): ?Customer
    {
        $mark = trim($mark);
        if ($mark === '') {
            return null;
        }

        return $customers->first(fn (Customer $customer) => $customer->matchesShippingMark($mark, $company)
            || strcasecmp((string) $customer->customer_code, $mark) === 0
            || strcasecmp((string) $customer->name, $mark) === 0
        );
    }

    /**
     * AI-powered packing list preview — prototype.
     * Accepts messy text (photos OCR, WeChat, Excel) and returns structured rows
     * with suggested customer matches, confidence, and validation.
     * No external API yet — pure heuristics, ready for LLM behind AI_ENABLED flag.
     */
    public function aiParse(Request $request, PackingListAiParser $parser): JsonResponse
    {
        $data = $request->validate([
            'tracking_numbers' => ['required', 'string', 'max:30000'],
            'warehouse_id' => ['nullable', 'integer'],
        ]);

        $company = $request->user()->company;
        $customers = \App\Models\Customer::where('company_id', $company->id)->where('is_active', true)->get();

        $rows = $parser->parse($data['tracking_numbers'], $customers, $company);

        // Check which already exist
        $existing = \App\Models\Package::where('company_id', $company->id)
            ->whereIn('courier_tracking_number', $rows->pluck('tracking'))
            ->pluck('current_status', 'courier_tracking_number');

        $enriched = $rows->map(function ($row) use ($existing) {
            $row['already_exists'] = $existing->has($row['tracking']);
            $row['existing_status'] = $existing->get($row['tracking']);
            return $row;
        });

        return response()->json([
            'rows' => $enriched,
            'summary' => [
                'total' => $enriched->count(),
                'high_confidence' => $enriched->where('confidence', 'high')->count(),
                'with_customer' => $enriched->whereNotNull('suggested_customer')->count(),
                'valid_tracking' => $enriched->where('is_valid_tracking', true)->count(),
                'already_exists' => $enriched->where('already_exists', true)->count(),
                // Rows the reader was not sure of. They are never filled in on
                // the reader's authority, so the desk is told about them by name.
                'needs_review' => $enriched->where('confidence', 'low')->count(),
            ],
            // Lines nothing could read: shown to the desk so nothing is lost
            // quietly, and nothing is invented to fill the gap.
            'unread_lines' => $parser->unreadLines,
            'ai_enabled' => (bool) config('ai.enabled', false),
            'ai_provider' => config('ai.provider'),
        ]);
    }

    /**
     * AI Mark OCR — uses Gemini Vision to read shipping mark from carton photo.
     * Tries fallback models if primary retired.
     */
    public function markOcr(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'string', 'max:10000000'],
        ]);

        if (! config('ai.enabled') || ! config('ai.api_key')) {
            return response()->json(['error' => 'AI not enabled', 'ai_enabled' => false], 400);
        }

        $apiKey = config('ai.api_key');
        $primary = config('ai.model', 'gemini-3.5-flash');
        $models = array_values(array_unique(array_merge([$primary], ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3-flash-preview', 'gemini-flash-latest'])));

        $base64 = $data['image'];
        if (str_contains($base64, ',')) {
            $base64 = explode(',', $base64, 2)[1];
        }

        $prompt = "You are a warehouse OCR assistant. Read the shipping mark on this carton. Shipping mark is importer code like C-0042, C-0007, DCL(AMA-ACCRA-021), AMA-001, DCL-123. Return ONLY the mark, no explanation. If multiple, return the most prominent one. If no mark visible, return 'NO MARK'.";

        $lastError = null;
        foreach ($models as $model) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(20)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [[
                            'parts' => [
                                ['text' => $prompt],
                                ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $base64]],
                            ]
                        ]],
                        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 600],
                    ]
                );

                if (! $response->successful()) {
                    $lastError = $response->body();
                    if (str_contains($lastError, 'NOT_FOUND') || str_contains($lastError, 'UNAVAILABLE') || in_array($response->status(), [404, 503])) {
                        continue;
                    }
                    return response()->json(['error' => 'Gemini Vision error', 'model' => $model, 'details' => $lastError], 500);
                }

                $text = trim($response->json('candidates.0.content.parts.0.text') ?? '');
                $cleaned = preg_replace('/[^A-Z0-9\-\(\)\/]/i', '', $text);
                $cleaned = substr($cleaned, 0, 50);

                return response()->json([
                    'mark' => $cleaned ?: 'NO MARK',
                    'raw' => $response->json('candidates.0.content.parts.0.text'),
                    'model' => $model,
                    'ai_enabled' => true,
                ]);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                continue;
            }
        }

        return response()->json(['error' => 'All Gemini vision models failed', 'details' => $lastError], 500);
    }

    /**
     * AI Tracking OCR — uses Gemini Vision to read courier tracking number from label photo.
     * Handles STO, YTO, SF, JT, Yunda etc. Tries fallback models if primary retired.
     */
    public function trackingOcr(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'string', 'max:10000000'],
        ]);

        if (! config('ai.enabled') || ! config('ai.api_key')) {
            return response()->json(['error' => 'AI not enabled', 'ai_enabled' => false], 400);
        }

        $apiKey = config('ai.api_key');
        $primary = config('ai.model', 'gemini-3.5-flash');
        $models = array_values(array_unique(array_merge([$primary], ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3-flash-preview', 'gemini-flash-latest'])));

        $base64 = $data['image'];
        if (str_contains($base64, ',')) {
            $base64 = explode(',', $base64, 2)[1];
        }

        $prompt = "You are a warehouse OCR assistant. Read the courier tracking number from this Chinese domestic shipping label. "
            . "Tracking is primary: STO 773429255526095, YT, SF, JT, YD, ZTO, or 12-20 digit number, often under barcode, top right, or vertical on side. "
            . "Ignore phone numbers (11 digits starting with 1), ignore Chinese text, ignore handwritten names. "
            . "Return ONLY the tracking number, e.g. 773429255526095 or YT1234567890123, no explanation, no extra text. If no tracking visible, return 'NO TRACKING'.";

        $lastError = null;
        foreach ($models as $model) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(20)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [[
                            'parts' => [
                                ['text' => $prompt],
                                ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $base64]],
                            ]
                        ]],
                        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 600],
                    ]
                );

                if (! $response->successful()) {
                    $lastError = $response->body();
                    if (str_contains($lastError, 'NOT_FOUND') || str_contains($lastError, 'UNAVAILABLE') || in_array($response->status(), [404, 503])) {
                        continue;
                    }
                    return response()->json(['error' => 'Gemini Vision error', 'model' => $model, 'details' => $lastError], 500);
                }

                $rawText = trim($response->json('candidates.0.content.parts.0.text') ?? '');
                // Clean: keep only alphanumeric, uppercase, strip spaces
                $cleaned = preg_replace('/[^A-Z0-9]/i', '', $rawText);
                $cleaned = strtoupper(substr($cleaned, 0, 35));

                // Heuristic validation: must be 8-30 chars, contain at least 8 digits
                if ($cleaned === '' || $cleaned === 'NOTRACKING' || strlen($cleaned) < 8) {
                    $cleaned = 'NO TRACKING';
                }

                return response()->json([
                    'tracking' => $cleaned,
                    'raw' => $response->json('candidates.0.content.parts.0.text'),
                    'model' => $model,
                    'ai_enabled' => true,
                ]);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                continue;
            }
        }

        return response()->json(['error' => 'All Gemini vision models failed', 'details' => $lastError], 500);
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
            'label_photo' => ['nullable', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
            // Optional: the desk knows whose carton this is. Naming the importer
            // here is what makes the carton appear in that importer's portal
            // immediately, with the usual receipt notification.
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)],
        ]);

        $labelPhoto = $data['label_photo'] ?? null;
        $labelMethod = $data['label_scan_method'] ?? null;
        unset($data['label_photo'], $data['label_scan_method']);

        $data['company_id'] = $companyId;
        $data['condition'] = 'unverified';

        $customerId = isset($data['customer_id']) ? (int) $data['customer_id'] : null;
        unset($data['customer_id']);

        $package = $workflow->createUnidentified($data);

        if ($labelPhoto) {
            $this->storeLabelPhoto($package, $labelPhoto, $labelMethod, $request);
        }

        /* Naming the importer turns this from a carton in the exceptions queue
           into their cargo: the package is matched, its status becomes received
           and verified, and the importer is notified — the same path the
           "Match to importer" action takes. */
        if ($customerId) {
            $customer = Customer::where('company_id', $companyId)->find($customerId);
            if ($customer) {
                $workflow->assignToCustomer($package, $customer);

                return redirect()->route('receive.index')->with('success', __(
                    ':package received and matched to :customer. They have been notified.',
                    ['package' => $package->internal_package_id, 'customer' => $customer->name]
                ));
            }
        }

        return redirect()->route('receive.index')->with('success', __('Unidentified package :package saved to the exceptions queue.', ['package' => $package->internal_package_id]));
    }

    /**
     * Staff scanned a barcode that does not exactly match an Expected package,
     * but we suggested a close one (e.g. 14 vs 15 digits, missing 3). This
     * action corrects the Expected package's courier number to the scanned
     * one and receives it in one step, with an audit note.
     */
    public function correctAndReceive(Request $request, Package $package, PackageWorkflowService $workflow): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($package->company_id === $companyId, 403);
        abort_unless($package->current_status === 'package_expected', 422, 'Only expected packages can be corrected and received.');

        $data = $request->validate([
            'scanned_tracking' => ['required', 'string', 'max:100'],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'actual_weight' => ['required', 'numeric', 'gt:0'],
            'received_quantity' => ['required', 'integer', 'min:1'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['required', Rule::in(['good', 'damaged', 'incomplete', 'prohibited_hold'])],
            'warehouse_location' => ['required', 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
            'label_photo' => ['nullable', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
        ]);

        $scanned = trim($data['scanned_tracking']);

        // Ensure scanned number not already used by another package in same company
        $exists = Package::where('company_id', $companyId)
            ->where('courier_tracking_number', $scanned)
            ->where('id', '!=', $package->id)
            ->exists();
        if ($exists) {
            return back()->withErrors(['scanned_tracking' => 'This scanned number is already registered to another package in your company.']);
        }

        $labelPhoto = $data['label_photo'] ?? null;
        $labelMethod = $data['label_scan_method'] ?? null;

        $originalTracking = $package->courier_tracking_number;

        // Update tracking number with audit note
        $package->update([
            'courier_tracking_number' => $scanned,
            'internal_notes' => trim(($package->internal_notes ? $package->internal_notes."\n" : '')."[Correction] Scanned {$scanned} corrected from typed {$originalTracking} on ".now()->toDateTimeString()." by staff {$request->user()->id}".($data['internal_notes'] ? " — {$data['internal_notes']}" : '')),
        ]);

        // Now receive with remaining data
        $receiveData = collect($data)->only(['warehouse_id', 'actual_weight', 'received_quantity', 'length_cm', 'width_cm', 'height_cm', 'condition', 'warehouse_location'])->all();
        $receiveData['internal_notes'] = $package->internal_notes;

        $workflow->receive($package, $receiveData);

        if ($labelPhoto) {
            $this->storeLabelPhoto($package, $labelPhoto, $labelMethod, $request);
        }

        return redirect()->route('receive.index', ['tracking' => $scanned])
            ->with('success', __('Corrected :original → :scanned and received as :package. Customer updates queued.', ['original' => $originalTracking, 'scanned' => $scanned, 'package' => $package->internal_package_id]));
    }
}
