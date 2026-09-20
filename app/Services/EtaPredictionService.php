<?php

namespace App\Services;

use App\Models\Package;
use App\Models\StatusHistory;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

class EtaPredictionService
{
    // Default transit days from config/marketing.php norms
    private const TRANSIT_DAYS = [
        'air' => ['min' => 5, 'max' => 9, 'avg' => 7],
        'sea' => ['min' => 32, 'max' => 42, 'avg' => 37],
    ];

    public function predictArrival(Package $package): ?array
    {
        try {
            $method = $package->shipping_method ?: 'sea';
            $config = self::TRANSIT_DAYS[$method] ?? self::TRANSIT_DAYS['sea'];

            // Find departed China date from history
            $departedAt = $this->findDepartedDate($package);

            // If not departed yet, use received date + buffer before departure
            $baseDate = $departedAt;
            $stage = 'in_transit';
            if (! $baseDate) {
                $baseDate = $package->received_at;
                $stage = 'pre_departure';
                if (! $baseDate) {
                    return null;
                }
                // Add 2-3 days for China handling before departure
                $baseDate = $baseDate->copy()->addDays($method === 'air' ? 2 : 4);
            }

            $avgArrival = $baseDate->copy()->addDays($config['avg']);
            $minArrival = $baseDate->copy()->addDays($config['min']);
            $maxArrival = $baseDate->copy()->addDays($config['max']);

            $isDelayed = now()->greaterThan($maxArrival) && ! in_array($package->current_status, ['arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered']);

            $daysInTransit = $departedAt ? (int) $departedAt->diffInDays(now()) : null;
            $daysUntilAvg = (int) now()->diffInDays($avgArrival, false);

            return [
                'method' => $method,
                'departed_at' => $departedAt?->toIso8601String(),
                'base_date' => $baseDate->toIso8601String(),
                'stage' => $stage,
                'min_arrival' => $minArrival->toIso8601String(),
                'avg_arrival' => $avgArrival->toIso8601String(),
                'max_arrival' => $maxArrival->toIso8601String(),
                'min_date' => $minArrival->format('d M Y'),
                'avg_date' => $avgArrival->format('d M Y'),
                'max_date' => $maxArrival->format('d M Y'),
                'is_delayed' => $isDelayed,
                'days_in_transit' => $daysInTransit,
                'days_until_avg' => $daysUntilAvg,
                'confidence' => $departedAt ? 'high' : 'medium',
            ];
        } catch (\Throwable $e) {
            Log::warning('ETA prediction failed', ['package' => $package->id, 'error' => $e->getMessage()]);
            return null;
        }
    }

    private function findDepartedDate(Package $package): ?CarbonInterface
    {
        // Try status history first
        $history = StatusHistory::where('package_id', $package->id)
            ->where('new_status', 'departed_china')
            ->latest('created_at')
            ->first();

        if ($history?->created_at) {
            return $history->created_at;
        }

        // Fallback: if package status is beyond departed, use updated_at as approx
        if (in_array($package->current_status, ['in_transit', 'arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered'])) {
            return $package->updated_at;
        }

        return null;
    }

    public function isDelayed(Package $package, ?array $eta = null): bool
    {
        $eta = $eta ?: $this->predictArrival($package);
        return $eta ? (bool) $eta['is_delayed'] : false;
    }

    /**
     * Optional Gemini explanation for delay
     */
    public function explainDelayWithGemini(Package $package, array $eta): ?string
    {
        if (! config('ai.enabled') || ! config('ai.api_key')) {
            return null;
        }

        $apiKey = config('ai.api_key');
        $model = config('ai.model', 'gemini-3.5-flash');
        $prompt = "You are a China-Ghana cargo ETA expert. Package {$package->courier_tracking_number} method {$eta['method']}, departed {$eta['departed_at']}, predicted arrival {$eta['avg_date']} (range {$eta['min_date']} - {$eta['max_date']}), now ".now()->format('d M Y').", days in transit {$eta['days_in_transit']}. Status {$package->current_status}. Explain delay in 1 sentence, friendly, no markdown, mention sea takes 32-42 days, air 5-9 days.";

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
            Log::warning('Gemini ETA explain failed', ['error' => $e->getMessage()]);
        }

        return null;
    }
}
