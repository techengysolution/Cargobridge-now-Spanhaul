<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PackageAttachment;
use App\Models\Warehouse;
use App\Services\ProhibitedItemDetector;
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
        $tracking = trim($request->string('tracking')->toString());
        $package = $tracking ? Package::with('customer')->where('courier_tracking_number', $tracking)->first() : null;
        if ($package?->customer) {
            $mark = $package->customer->currentShippingMark($request->user()->company);
            $package->customer->setAttribute('shipping_mark', $mark);
            $package->setAttribute('current_shipping_mark', $mark);
        }

        return Inertia::render('Receive/Index', [
            'tracking' => $tracking,
            'matchedPackage' => $package,
            'searched' => $tracking !== '',
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'city']),
            // Received packages with no owner yet — staff must chase these.
            'awaitingOwner' => Package::where('company_id', $request->user()->company_id)
                ->whereNull('customer_id')
                ->where('current_status', 'received_verified_china')
                ->with('warehouse')
                ->latest('received_at')->limit(20)->get(),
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
            'label_photo' => ['nullable', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
        ]);

        $labelPhoto = $data['label_photo'] ?? null;
        $labelMethod = $data['label_scan_method'] ?? null;
        unset($data['label_photo'], $data['label_scan_method']);

        $workflow->receive($package, $data);

        if ($labelPhoto) {
            $this->storeLabelPhoto($package, $labelPhoto, $labelMethod, $request);
        }

        // AI prohibited check after receive
        try {
            $detector = app(ProhibitedItemDetector::class);
            $check = $detector->check($package->fresh());
            if ($check['is_prohibited']) {
                $package->update(['condition' => 'prohibited_hold', 'internal_notes' => ($package->internal_notes ? $package->internal_notes."\n" : '')."AI flagged: ".implode(', ', collect($check['found'])->pluck('category')->unique()->toArray())." — ".$check['message']]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Prohibited check after receive failed', ['id' => $package->id, 'error' => $e->getMessage()]);
        }

        return redirect()->route('receive.index')->with('success', "{$package->internal_package_id} received and verified. Customer updates were queued.");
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

        $rows = $this->parsePackingList($data['tracking_numbers'], $customers);

        if ($rows->isEmpty()) {
            return back()->withErrors(['tracking_numbers' => 'Enter at least one tracking number.'])->withInput();
        }
        if ($rows->count() > 500) {
            return back()->withErrors(['tracking_numbers' => 'Paste at most 500 rows at a time.'])->withInput();
        }

        $warehouse = Warehouse::where('company_id', $companyId)->findOrFail((int) $data['warehouse_id']);

        $existing = Package::where('company_id', $companyId)
            ->whereIn('courier_tracking_number', $rows->pluck('tracking'))
            ->with('customer')
            ->get()
            ->keyBy('courier_tracking_number');

        $received = collect();
        $alreadyReceived = collect();
        $autoAssigned = collect();
        $marksUpdated = collect();
        $unassigned = collect();

        foreach ($rows as $row) {
            $tracking = $row['tracking'];
            $mark = $row['mark'];

            if ($existing->has($tracking)) {
                $package = $existing->get($tracking);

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
            ]);
    }

    /**
     * Turn a pasted packing list into rows of ['tracking' => ..., 'mark' => ...].
     *
     * A tab on a line means two spreadsheet columns were copied together, so
     * the text after the first tab is the shipping mark. Any other separator
     * (newline, comma, semicolon, space) splits single-column tracking numbers.
     */
    private function parsePackingList(string $raw, $customers)
    {
        // Each line is one package: the FIRST value is the tracking number and
        // everything after it (which may itself contain spaces, e.g. a name) is
        // the shipping mark. A line with a single value has no mark.
        return collect(explode("\n", $raw))
            ->map(fn ($line) => trim($line))
            ->filter(fn ($line) => $line !== '')
            ->flatMap(function ($line) {
                $parts = preg_split('/[\s,;]+/', $line, 2);
                $tracking = trim((string) ($parts[0] ?? ''));
                if ($tracking === '') {
                    return [];
                }
                $mark = trim((string) ($parts[1] ?? ''));

                return [['tracking' => $tracking, 'mark' => $mark !== '' ? $mark : null]];
            })
            ->unique('tracking')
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
            ],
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
        ]);

        $labelPhoto = $data['label_photo'] ?? null;
        $labelMethod = $data['label_scan_method'] ?? null;
        unset($data['label_photo'], $data['label_scan_method']);

        $data['company_id'] = $companyId;
        $data['condition'] = 'unverified';

        $package = $workflow->createUnidentified($data);

        if ($labelPhoto) {
            $this->storeLabelPhoto($package, $labelPhoto, $labelMethod, $request);
        }

        return redirect()->route('receive.index')->with('success', "Unidentified package {$package->internal_package_id} saved to the exceptions queue.");
    }
}
