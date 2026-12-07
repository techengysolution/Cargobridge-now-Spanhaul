<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Package;
use App\Models\StatusHistory;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EtaPredictionService
{
    private const TRANSIT_DAYS = [
        'air' => ['min' => 7, 'max' => 12, 'avg' => 9],
        'sea' => ['min' => 45, 'max' => 50, 'avg' => 47],
    ];

    public function getHistoricalStats(?Company $company = null, ?string $method = null, int $limit = 100): ?array
    {
        try {
            // Find packages with both departed and arrived history
            $query = StatusHistory::query()
                ->select('package_id')
                ->where('new_status', 'departed_china')
                ->whereNotNull('package_id');

            if ($company) {
                $query->where('company_id', $company->id);
            }

            $departedPackageIds = $query->pluck('package_id')->unique()->values();

            if ($departedPackageIds->isEmpty()) {
                return null;
            }

            $histories = StatusHistory::whereIn('package_id', $departedPackageIds)
                ->whereIn('new_status', ['departed_china', 'arrived_ghana'])
                ->orderBy('package_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('package_id');

            $transitDays = collect();

            foreach ($histories as $packageId => $events) {
                $departed = $events->where('new_status', 'departed_china')->first();
                $arrived = $events->where('new_status', 'arrived_ghana')->first();

                if (! $departed?->created_at || ! $arrived?->created_at) continue;

                $days = (int) $departed->created_at->diffInDays($arrived->created_at);
                if ($days < 1 || $days > 120) continue; // filter outliers

                // Filter by method if requested
                if ($method) {
                    $pkg = Package::withoutGlobalScopes()->find($packageId);
                    if ($pkg && $pkg->shipping_method !== $method) continue;
                }

                $transitDays->push($days);
                if ($transitDays->count() >= $limit) break;
            }

            if ($transitDays->count() < 3) {
                return null; // Not enough data
            }

            $sorted = $transitDays->sort()->values();
            $count = $sorted->count();
            $avg = round($sorted->avg(), 1);
            $min = $sorted->min();
            $max = $sorted->max();
            $median = $sorted->get((int) floor($count / 2));

            // p90
            $p90Index = (int) ceil($count * 0.9) - 1;
            $p90 = $sorted->get(max(0, min($p90Index, $count - 1)));

            return [
                'count' => $count,
                'avg' => $avg,
                'min' => $min,
                'max' => $max,
                'median' => $median,
                'p90' => $p90,
                'method' => $method,
                'source' => 'historical',
            ];
        } catch (\Throwable $e) {
            Log::warning('Historical ETA stats failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    public function getAllMethodStats(?Company $company = null): Collection
    {
        $methods = ['air', 'sea'];
        $result = collect();
        foreach ($methods as $method) {
            $stats = $this->getHistoricalStats($company, $method, 200);
            if ($stats) {
                $result->push($stats);
            } else {
                // Fallback to defaults
                $def = self::TRANSIT_DAYS[$method];
                $result->push([
                    'count' => 0,
                    'avg' => $def['avg'],
                    'min' => $def['min'],
                    'max' => $def['max'],
                    'median' => $def['avg'],
                    'p90' => $def['max'],
                    'method' => $method,
                    'source' => 'default',
                ]);
            }
        }
        return $result;
    }

    public function predictArrival(Package $package): ?array
    {
        try {
            $method = $package->shipping_method ?: 'sea';
            $defaultConfig = self::TRANSIT_DAYS[$method] ?? self::TRANSIT_DAYS['sea'];

            // Try historical stats for this company + method
            $company = $package->company;
            $historical = $company ? $this->getHistoricalStats($company, $method, 100) : null;

            $config = $defaultConfig;
            $source = 'default';
            $historicalCount = 0;

            if ($historical && $historical['count'] >= 5) {
                $config = [
                    'min' => $historical['min'],
                    'max' => $historical['p90'], // Use p90 as max to avoid outliers
                    'avg' => $historical['avg'],
                ];
                $source = 'historical';
                $historicalCount = $historical['count'];
            }

            $departedAt = $this->findDepartedDate($package);
            $baseDate = $departedAt;
            $stage = 'in_transit';
            if (! $baseDate) {
                $baseDate = $package->received_at;
                $stage = 'pre_departure';
                if (! $baseDate) {
                    return null;
                }
                $baseDate = $baseDate->copy()->addDays($method === 'air' ? 2 : 4);
            }

            $avgArrival = $baseDate->copy()->addDays((int) $config['avg']);
            $minArrival = $baseDate->copy()->addDays((int) $config['min']);
            $maxArrival = $baseDate->copy()->addDays((int) $config['max']);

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
                'confidence' => $departedAt ? ($source === 'historical' ? 'very_high' : 'high') : 'medium',
                'source' => $source,
                'historical_count' => $historicalCount,
                'historical_avg' => $historical['avg'] ?? null,
                'default_avg' => $defaultConfig['avg'],
            ];
        } catch (\Throwable $e) {
            Log::warning('ETA prediction failed', ['package' => $package->id, 'error' => $e->getMessage()]);
            return null;
        }
    }

    private function findDepartedDate(Package $package): ?CarbonInterface
    {
        $history = StatusHistory::where('package_id', $package->id)
            ->where('new_status', 'departed_china')
            ->latest('created_at')
            ->first();

        if ($history?->created_at) {
            return $history->created_at;
        }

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

    public function explainDelayWithGemini(Package $package, array $eta): ?string
    {
        if (! config('ai.enabled') || ! config('ai.api_key')) {
            return null;
        }

        $apiKey = config('ai.api_key');
        $model = config('ai.model', 'gemini-3.5-flash');
        $sourceNote = $eta['source'] === 'historical' ? "based on your last {$eta['historical_count']} {$eta['method']} shipments averaging {$eta['historical_avg']} days" : "based on industry norms";
        $prompt = "You are a China-Ghana cargo ETA expert. Package {$package->courier_tracking_number} method {$eta['method']}, departed {$eta['departed_at']}, predicted arrival {$eta['avg_date']} (range {$eta['min_date']} - {$eta['max_date']}) {$sourceNote}, now ".now()->format('d M Y').", days in transit {$eta['days_in_transit']}. Status {$package->current_status}. Explain delay in 1 sentence, friendly, no markdown.";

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
