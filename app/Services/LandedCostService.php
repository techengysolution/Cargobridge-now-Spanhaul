<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a carton will cost to land — before it is bought.
 *
 * Owner's item G (26 September 2026): *"A duty-and-fee estimate before
 * shipping, so an importer can work out what a carton will cost to land before
 * they buy."*
 *
 * The hard rule for this feature is that **we invent no number**. Every figure
 * here comes from something the shipping company itself published:
 *
 *   · sea freight  — the company's own `usd_rate_per_cbm`, the exact number its
 *                    bills are built from (ConsolidationController reads the
 *                    same field), priced per CBM;
 *   · air freight  — an air rate per kg the office enters in company settings;
 *   · the cedi rate — `ghs_per_usd`, frozen per bill elsewhere and the same
 *                    number here;
 *   · chargeable weight — the divisors the market already works to (air 167
 *                    kg/m³, sea 1000 kg/m³, from config/marketing.php), the
 *                    same basis the public calculator shows;
 *   · duties and levies — percentages the office enters, because the office
 *                    clears cargo and knows what it pays. Customs assesses the
 *                    real figure at the port; this is an estimate and says so.
 *
 * When a rate has not been published the answer is `null` and the reason is
 * listed in `missing` — a blank the office can fill, never a guess dressed as
 * a quotation.
 */
class LandedCostService
{
    /** The lane definitions the public calculator uses, so the two agree. */
    public static function lanes(): array
    {
        return (array) config('marketing.lanes', [
            'air' => ['volumetric_divisor' => 167],
            'sea' => ['volumetric_divisor' => 1000],
        ]);
    }

    /** The duty lines this system knows how to estimate, in the order customs adds them. */
    public const DUTY_LINES = [
        'import_duty' => 'Import duty',
        'vat' => 'VAT',
        'nhil' => 'NHIL',
        'getfund' => 'GETFund levy',
        'covid' => 'COVID-19 levy',
        'exam' => 'Examination & handling',
    ];

    /**
     * The office's published numbers, or nulls where nothing is published.
     *
     * @return array{air_rate_per_kg_usd: ?float, duty: array<string, ?float>, updated_at: ?Carbon}
     */
    public static function settingsFor(?Company $company): array
    {
        $published = (array) (($company?->settings ?? [])['estimate'] ?? []);

        $duty = [];
        foreach (array_keys(self::DUTY_LINES) as $key) {
            $value = $published['duty'][$key] ?? null;
            $duty[$key] = is_numeric($value) ? (float) $value : null;
        }

        return [
            'air_rate_per_kg_usd' => is_numeric($published['air_rate_per_kg_usd'] ?? null)
                ? (float) $published['air_rate_per_kg_usd']
                : null,
            'duty' => $duty,
            'updated_at' => ! empty($published['updated_at']) ? Carbon::parse($published['updated_at']) : null,
        ];
    }

    /**
     * The estimate itself.
     *
     * @param  string  $method  'air' or 'sea'
     * @param  float  $cbm  cubic metres the importer expects to ship
     * @param  float  $weightKg  actual weight, when known
     * @param  float  $goodsValue  what the goods cost, in `$currency`
     * @param  string  $currency  'GHS' or 'USD'
     * @return array<string, mixed>
     */
    public function estimate(Company $company, string $method, float $cbm, float $weightKg, float $goodsValue, string $currency = 'GHS'): array
    {
        $method = $method === 'air' ? 'air' : 'sea';
        $lanes = self::lanes();
        $divisor = (float) ($lanes[$method]['volumetric_divisor'] ?? ($method === 'air' ? 167 : 1000));

        $published = self::settingsFor($company);
        $cedisPerUsd = (float) ($company->ghs_per_usd ?? 0);

        $volumetric = round($cbm * $divisor, 2);
        $chargeable = max($volumetric, round($weightKg, 2));
        $byVolume = $volumetric >= $weightKg;

        $missing = [];

        // ── freight ─────────────────────────────────────────────────────────
        if ($method === 'sea') {
            $ratePerCbm = (float) ($company->usd_rate_per_cbm ?? 0);

            if ($ratePerCbm <= 0) {
                $missing[] = 'sea_rate';
                $freightUsd = null;
            } else {
                // Priced per CBM, exactly as a bill is — not per chargeable kilo,
                // because that is the basis this company already bills on.
                $freightUsd = round($cbm * $ratePerCbm, 2);
            }
            $freightBasis = 'cbm';
        } else {
            $airRate = $published['air_rate_per_kg_usd'];

            if ($airRate === null || $airRate <= 0) {
                $missing[] = 'air_rate';
                $freightUsd = null;
            } else {
                $freightUsd = round($chargeable * $airRate, 2);
            }
            $freightBasis = 'kg';
        }

        if ($cedisPerUsd <= 0) {
            $missing[] = 'cedi_rate';
        }

        $freightGhs = ($freightUsd !== null && $cedisPerUsd > 0) ? round($freightUsd * $cedisPerUsd, 2) : null;

        // ── duties ──────────────────────────────────────────────────────────
        // Customs works on the CIF value: what the goods cost plus what it cost
        // to bring them. Converted to cedis at the company's published rate,
        // which is the only exchange rate in this system.
        $goodsUsd = match (strtoupper($currency)) {
            'USD' => round($goodsValue, 2),
            default => $cedisPerUsd > 0 ? round($goodsValue / $cedisPerUsd, 2) : null,
        };

        $publishedDuty = array_filter($published['duty'], fn ($value) => $value !== null);
        if ($publishedDuty === []) {
            $missing[] = 'duty_rates';
        }

        $cifUsd = $goodsUsd !== null ? round($goodsUsd + ($freightUsd ?? 0), 2) : null;
        $cifGhs = ($cifUsd !== null && $cedisPerUsd > 0) ? round($cifUsd * $cedisPerUsd, 2) : null;

        $dutyLines = [];
        $dutyGhs = 0.0;

        foreach (self::DUTY_LINES as $key => $label) {
            $percent = $published['duty'][$key] ?? null;
            $amount = ($percent !== null && $cifGhs !== null) ? round($cifGhs * $percent / 100, 2) : null;

            if ($amount !== null) {
                $dutyGhs += $amount;
            }

            $dutyLines[$key] = ['label' => $label, 'percent' => $percent, 'amount' => $amount];
        }

        $landingGhs = ($freightGhs !== null && $cifGhs !== null && $publishedDuty !== [])
            ? round($freightGhs + $dutyGhs, 2)
            : null;

        return [
            'method' => $method,
            'divisor' => $divisor,
            'cbm' => round($cbm, 3),
            'weight_kg' => round($weightKg, 2),
            'volumetric_kg' => $volumetric,
            'chargeable_kg' => $chargeable,
            'charged_by' => $byVolume ? 'volume' : 'weight',
            'goods_value' => round($goodsValue, 2),
            'currency' => strtoupper($currency),
            'goods_usd' => $goodsUsd,
            'cedis_per_usd' => $cedisPerUsd > 0 ? $cedisPerUsd : null,
            'freight' => [
                'basis' => $freightBasis,
                'rate_usd' => $method === 'sea' ? (float) ($company->usd_rate_per_cbm ?? 0) : $published['air_rate_per_kg_usd'],
                'usd' => $freightUsd,
                'ghs' => $freightGhs,
            ],
            'cif_usd' => $cifUsd,
            'cif_ghs' => $cifGhs,
            'duty_lines' => $dutyLines,
            'duty_ghs' => $publishedDuty === [] ? null : round($dutyGhs, 2),
            'landing_ghs' => $landingGhs,
            'rates_published_at' => $published['updated_at'],
            'missing' => array_values(array_unique($missing)),
        ];
    }

    /**
     * The published rates as the portal and the office settings screen both
     * read them — one payload, one meaning.
     *
     * @return array<string, mixed>
     */
    public static function publishedRates(?Company $company): array
    {
        $settings = self::settingsFor($company);

        return [
            'sea_rate_per_cbm_usd' => $company?->usd_rate_per_cbm !== null ? (float) $company->usd_rate_per_cbm : null,
            'air_rate_per_kg_usd' => $settings['air_rate_per_kg_usd'],
            'cedis_per_usd' => $company?->ghs_per_usd !== null ? (float) $company->ghs_per_usd : null,
            'bills_in_dollars' => (bool) $company?->billsInDollars(),
            'duty' => $settings['duty'],
            'updated_at' => $settings['updated_at'],
            'any_duty_published' => (new Collection($settings['duty']))->filter(fn ($value) => $value !== null)->isNotEmpty(),
        ];
    }
}
