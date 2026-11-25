<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Services\EtaPredictionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TrackingController extends Controller
{
    public function show(Request $request, ?string $token = null, EtaPredictionService $etaService = null): Response
    {
        return $this->renderTracking($request, $token, $etaService);
    }

    /**
     * Slice 8: the embeddable "Track My Cargo" widget — the tracking
     * experience inside an <iframe> on the shipping company's own website.
     * Same resolution, same confidentiality baseline as the tracking page;
     * the page drops the site chrome (house header, sales surfaces, footer)
     * via the `embed` prop and keeps everything a customer needs.
     */
    public function widget(Request $request, ?string $token = null, EtaPredictionService $etaService = null): Response
    {
        return $this->renderTracking($request, $token, $etaService, true);
    }

    /**
     * Slice 8: the one line a shipping company pastes into its website —
     * the same snippet the owner console and the partner docs display, so
     * the three places can never drift apart.
     */
    public static function widgetSnippet(): string
    {
        $url = 'https://'.config('portals.customer_domain').'/widget';

        return "<iframe\n  src=\"{$url}\"\n  title=\"Track your cargo\"\n  width=\"100%\"\n  height=\"640\"\n  loading=\"lazy\"\n  style=\"border:0; border-radius:12px; max-width:520px\">\n</iframe>";
    }

    private function renderTracking(Request $request, ?string $token = null, EtaPredictionService $etaService = null, bool $embed = false): Response
    {
        $raw = $token ?: trim($request->string('q')->toString());
        // Security: limit length, trim, min 4 chars to prevent enumeration of tiny queries (approved)
        $query = mb_substr(trim($raw), 0, 100);
        $package = null;
        $eta = null;

        if ($query !== '' && mb_strlen($query) >= 4) {
            // Secure token first (unguessable), then courier tracking number — avoids collision if token equals another package's tracking number
            $package = Package::withoutGlobalScopes()
                ->with(['company:id,name,support_email,support_phone,brand_color,logo_data,logo_path', 'histories' => fn ($q) => $q->latest('created_at'), 'batch:id,reference,estimated_arrival_at'])
                ->where('secure_token', $query)
                ->first();

            if (! $package) {
                $package = Package::withoutGlobalScopes()
                    ->with(['company:id,name,support_email,support_phone,brand_color,logo_data,logo_path', 'histories' => fn ($q) => $q->latest('created_at'), 'batch:id,reference,estimated_arrival_at'])
                    ->where('courier_tracking_number', $query)
                    ->first();
            }

            if ($package && $etaService) {
                $eta = $etaService->predictArrival($package);
            }
        }

        return Inertia::render('Tracking/Show', [
            'query' => $query,
            'searched' => (bool) $query,
            'eta' => $eta,
            'package' => $package ? [
                'internal_id' => $package->internal_package_id,
                'description' => $package->description,
                'shipping_method' => $package->shipping_method,
                'current_status' => $package->current_status,
                'current_shipping_mark' => $package->shipping_mark,
                'actual_weight' => $package->actual_weight,
                'received_at' => $package->received_at?->toIso8601String(),
                'batch' => $package->batch,
                'warehouse' => $package->warehouse ? ['name' => $package->warehouse->name] : null,
                'histories' => $package->histories->map(fn ($history) => [
                    'status' => $history->new_status,
                    'location' => $history->location,
                    'note' => $history->note,
                    'date' => $history->created_at?->toIso8601String(),
                ]),
                'company' => $package->company,
            ] : null,
            'embed' => $embed,
        ]);
    }

    /**
     * AI Tracking Assistant — uses Gemini to answer customer questions
     * about their package using real tracking context.
     * Tries fallback models if primary retired.
     */
    public function chat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'package_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\\-_.]+$/'],
            'current_status' => ['nullable', 'string', 'max:100'],
            'shipping_method' => ['nullable', 'in:air,sea'],
            'eta' => ['nullable', 'string', 'max:100'],
        ]);

        // Sanitize question: strip control chars, newlines collapsed, trim
        $data['question'] = preg_replace('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]+/u', '', $data['question']);
        $data['question'] = trim(preg_replace('/\\s+/', ' ', $data['question']));

        // Validate status against known list to prevent prompt injection via fake status
        if (! empty($data['current_status']) && ! in_array($data['current_status'], Package::STATUSES, true)) {
            $data['current_status'] = null;
        }

        if (! config('ai.enabled') || ! config('ai.api_key') || config('ai.provider') !== 'gemini') {
            return response()->json(['answer' => null, 'ai_enabled' => false]);
        }

        $apiKey = config('ai.api_key');
        $primary = config('ai.model', 'gemini-3.5-flash-lite');
        $models = array_values(array_unique(array_merge([$primary], ['gemini-3.5-flash-lite', 'gemini-flash-lite-latest', 'gemini-3.1-flash-lite', 'gemini-flash-latest'])));

        $packageContext = '';
        if ($data['package_id'] ?? null) {
            $packageContext = "Package {$data['package_id']}, status {$data['current_status']}, method {$data['shipping_method']}, ETA {$data['eta']}. ";
        }

        $prompt = <<<PROMPT
You are Spanhaul tracking assistant for China-Ghana cargo. Answer customer question in same language they asked (English, Chinese, etc.). Be concise, friendly, accurate, no hallucination.

Context: {$packageContext}
Statuses: Expected (registered, not yet received), Received (verified China warehouse, waiting next shipment), Ready to ship (batch loading), In transit (China→Ghana), Arrived Ghana (customs), Ready for collection (bring tracking + shipping mark), Collected (the importer took the goods — say "collected", never "delivered"; "delivered" in this app means a message reached a phone).

Guide: Tracking number is primary ID. Bills in customer portal. SMS needs consent. Share tracking link read-only for others to collect. Courier "delivered" ≠ warehouse verified. Shipping marks like DCL(AMA-ACCRA-021) work in customer portal login, not public tracking.

Question: {$data['question']}

Answer in 2-3 sentences, helpful, no markdown:
PROMPT;

        $lastError = null;
        foreach ($models as $model) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(15)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 600],
                    ]
                );

                if (! $response->successful()) {
                    $lastError = $response->body();
                    if (str_contains($lastError, 'NOT_FOUND') || str_contains($lastError, 'UNAVAILABLE') || in_array($response->status(), [404, 429, 503], true)) {
                        continue;
                    }
                    // Do not leak raw Gemini body in production — generic error
                    \Illuminate\Support\Facades\Log::warning('tracking.chat gemini error', ['model' => $model, 'status' => $response->status(), 'body' => mb_substr($lastError, 0, 500)]);
                    return response()->json(['error' => 'AI temporarily unavailable, try heuristic answers'], 500);
                }

                $answer = trim($response->json('candidates.0.content.parts.0.text') ?? '');

                return response()->json([
                    'answer' => $answer,
                    'ai_enabled' => true,
                    'provider' => 'gemini',
                    'model' => $model,
                ]);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                \Illuminate\Support\Facades\Log::warning('tracking.chat exception', ['model' => $model, 'error' => $lastError]);
                continue;
            }
        }

        return response()->json(['error' => 'AI temporarily unavailable'], 500);
    }
}
