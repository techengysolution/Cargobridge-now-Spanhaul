<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ConsolidationAiService
{
    /**
     * Suggest consolidations: group packages ready to ship by customer + method
     * Heuristic + optional Gemini explanation
     */
    public function suggest(Company $company, int $limitCustomers = 20): Collection
    {
        $packages = Package::where('company_id', $company->id)
            ->whereNull('consolidation_id')
            ->whereNotNull('customer_id')
            ->where('current_status', 'received_verified_china')
            ->with(['customer:id,name,customer_code,shipping_mark'])
            ->orderBy('customer_id')
            ->get();

        if ($packages->isEmpty()) {
            return collect();
        }

        $grouped = $packages->groupBy(fn(Package $p) => $p->customer_id.'_'.$p->shipping_method);

        $suggestions = collect();

        foreach ($grouped as $key => $items) {
            if ($items->count() < 2) {
                continue; // Need at least 2 to consolidate
            }

            $customer = $items->first()->customer;
            if (! $customer) continue;

            $totalCbm = round($items->sum(fn(Package $p) => $p->cbm), 3);
            $totalWeight = round($items->sum(fn(Package $p) => (float)($p->actual_weight ?: 0)), 2);
            $methods = $items->pluck('shipping_method')->unique()->values();
            $tracking = $items->pluck('courier_tracking_number')->filter()->values();

            // Simple optimization: if CBM > 0, suggest grouping; if mixed method, flag
            $confidence = 'high';
            $reason = 'Same importer, same method, ready to ship';

            if ($methods->count() > 1) {
                $confidence = 'low';
                $reason = 'Mixed air/sea — consider separating';
            } elseif ($totalCbm == 0) {
                $confidence = 'medium';
                $reason = 'Dimensions not yet recorded — CBM estimated as 0, record details for accurate billing';
            } elseif ($items->count() >= 5) {
                $confidence = 'high';
                $reason = $items->count().' packages ready — consolidating saves billing and shipment space';
            }

            $suggestions->push([
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'shipping_mark' => $customer->shipping_mark,
                'shipping_method' => $items->first()->shipping_method,
                'package_ids' => $items->pluck('id')->values(),
                'tracking_numbers' => $tracking,
                'count' => $items->count(),
                'total_cbm' => $totalCbm,
                'total_weight' => $totalWeight,
                'confidence' => $confidence,
                'reason' => $reason,
                'packages' => $items->map(fn(Package $p) => [
                    'id' => $p->id,
                    'tracking' => $p->courier_tracking_number,
                    'description' => $p->description,
                    'weight' => $p->actual_weight,
                    'cbm' => $p->cbm,
                    'location' => $p->warehouse_location,
                ])->values(),
            ]);

            if ($suggestions->count() >= $limitCustomers) {
                break;
            }
        }

        // Sort by count desc, high confidence first
        return $suggestions->sortByDesc(fn($s) => ($s['confidence'] === 'high' ? 100 : ($s['confidence'] === 'medium' ? 10 : 0)) + $s['count'])->values();
    }

    /**
     * Optional Gemini explanation for a suggestion group
     */
    public function explainWithGemini(array $suggestion): ?string
    {
        if (! config('ai.enabled') || ! config('ai.api_key')) {
            return null;
        }

        $apiKey = config('ai.api_key');
        $model = config('ai.model', 'gemini-3.5-flash');
        $prompt = "You are a China-Ghana cargo consolidation expert. Explain in 1 sentence why these packages should be consolidated: Customer {$suggestion['customer_name']} ({$suggestion['customer_code']}), {$suggestion['count']} packages, method {$suggestion['shipping_method']}, total CBM {$suggestion['total_cbm']}, total weight {$suggestion['total_weight']}kg, tracking ".implode(', ', array_slice($suggestion['tracking_numbers']->toArray() ?? $suggestion['tracking_numbers'], 0, 5)).". Reason: {$suggestion['reason']}. Be concise, business-friendly, no markdown.";

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(10)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 200],
                ]
            );

            if ($response->successful()) {
                return trim($response->json('candidates.0.content.parts.0.text') ?? '');
            }
        } catch (\Throwable $e) {
            Log::warning('Gemini consolidation explain failed', ['error' => $e->getMessage()]);
        }

        return null;
    }
}
