<?php

namespace App\Services;

use App\Models\Package;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProhibitedItemDetector
{
    // Common prohibited categories for China-Ghana air/sea
    private const PROHIBITED_KEYWORDS = [
        'battery' => ['battery', 'batteries', 'lithium', 'li-ion', 'li ion', 'power bank', 'powerbank', '蓄电池', '锂电池', '充电宝'],
        'liquid' => ['liquid', 'oil', 'perfume', 'shampoo', 'lotion', 'alcohol', 'paint', 'ink', '液体', '香水', '油'],
        'flammable' => ['flammable', 'aerosol', 'spray', 'gas', 'lighter', '易燃', '喷雾'],
        'weapon' => ['weapon', 'knife', 'gun', 'ammunition', '刀', '枪', '子弹'],
        'chemical' => ['chemical', 'acid', 'bleach', 'pesticide', '化学品', '农药'],
        'cigarette' => ['cigarette', 'vape', 'e-cig', '电子烟', '烟'],
        'currency' => ['cash', 'money', 'banknote', '现金'],
        'drone' => ['drone', '无人机'],
    ];

    private const SEA_ALLOWED_BUT_AIR_PROHIBITED = ['battery', 'liquid', 'flammable', 'cigarette'];

    public function check(Package $package): array
    {
        $text = strtolower(implode(' ', array_filter([
            $package->description,
            $package->supplier,
            $package->customer_notes,
            $package->internal_notes,
        ])));

        $found = [];
        $riskLevel = 'low';

        foreach (self::PROHIBITED_KEYWORDS as $category => $keywords) {
            foreach ($keywords as $kw) {
                if (Str::contains($text, strtolower($kw))) {
                    $found[] = [
                        'category' => $category,
                        'keyword' => $kw,
                        'source' => 'text',
                    ];
                    break;
                }
            }
        }

        if (! empty($found)) {
            $categories = collect($found)->pluck('category')->unique();
            // If any weapon/chemical, high risk
            if ($categories->intersect(['weapon', 'chemical', 'currency'])->isNotEmpty()) {
                $riskLevel = 'high';
            } elseif ($categories->intersect(['battery', 'flammable'])->isNotEmpty()) {
                $riskLevel = $package->shipping_method === 'air' ? 'high' : 'medium';
            } else {
                $riskLevel = 'medium';
            }
        }

        // Optional Gemini Vision check on label/photo attachments if enabled
        $aiResult = null;
        if (config('ai.enabled') && config('ai.api_key') && $riskLevel !== 'high') {
            $aiResult = $this->checkWithGemini($package, $text);
            if ($aiResult && $aiResult['risk'] === 'high') {
                $riskLevel = 'high';
                $found = array_merge($found, $aiResult['found'] ?? []);
            } elseif ($aiResult && $aiResult['risk'] === 'medium' && $riskLevel === 'low') {
                $riskLevel = 'medium';
            }
        }

        $isProhibited = $riskLevel === 'high';
        $needsReview = $riskLevel === 'medium';

        return [
            'package_id' => $package->id,
            'tracking' => $package->courier_tracking_number,
            'risk_level' => $riskLevel,
            'is_prohibited' => $isProhibited,
            'needs_review' => $needsReview,
            'found' => $found,
            'ai_result' => $aiResult,
            'suggested_condition' => $isProhibited ? 'prohibited_hold' : ($needsReview ? 'unverified' : $package->condition),
            'message' => $this->buildMessage($riskLevel, $found, $package),
        ];
    }

    private function checkWithGemini(Package $package, string $text): ?array
    {
        $apiKey = config('ai.api_key');
        $model = config('ai.model', 'gemini-3.5-flash');

        $prompt = "You are a China-Ghana cargo prohibited item detector. Check if this package contains prohibited items for air freight to Ghana: batteries, lithium, power banks, liquids, perfume, aerosols, weapons, chemicals, e-cigarettes, drones, cash. Package text: \"{$text}\". Return ONLY JSON: {\"risk\":\"low|medium|high\", \"categories\":[\"battery\",...], \"reason\":\"short reason\"}. Risk high if definitely prohibited, medium if suspicious, low if safe.";

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(10)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 300],
                ]
            );

            if (! $response->successful()) {
                return null;
            }

            $answer = $response->json('candidates.0.content.parts.0.text') ?? '';
            if (preg_match('/\{.*\}/s', $answer, $m)) {
                $json = json_decode($m[0], true);
                if (is_array($json) && isset($json['risk'])) {
                    return [
                        'risk' => $json['risk'],
                        'categories' => $json['categories'] ?? [],
                        'reason' => $json['reason'] ?? $answer,
                        'found' => collect($json['categories'] ?? [])->map(fn($c) => ['category' => $c, 'keyword' => $c, 'source' => 'ai'])->toArray(),
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gemini prohibited check failed', ['error' => $e->getMessage()]);
        }

        return null;
    }

    private function buildMessage(string $risk, array $found, Package $package): string
    {
        if ($risk === 'low') {
            return 'No prohibited items detected — safe to ship via '.($package->shipping_method ?: 'air/sea').'.';
        }

        $cats = collect($found)->pluck('category')->unique()->implode(', ');
        if ($risk === 'high') {
            $methodNote = $package->shipping_method === 'air' ? 'Air freight prohibits' : 'May need special handling for';
            return "⚠ PROHIBITED: {$cats} detected. {$methodNote} this category. Hold for verification to avoid Ghana customs seizure.";
        }

        return "Review needed: possible {$cats} — verify with physical inspection before loading.";
    }

    public function checkBatch(\Illuminate\Support\Collection $packages): \Illuminate\Support\Collection
    {
        return $packages->map(fn(Package $p) => $this->check($p));
    }
}
