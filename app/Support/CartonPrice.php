<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Consolidation;
use App\Models\Package;

/**
 * What one carton costs the importer, worked out the way the bill works it out.
 *
 * The owner, 30 September 2026: *"where even a cargo or package details are
 * recorded… that can display the bill for that package wherever that package
 * details like weight and cbm was measured at."* The China warehouse types the
 * weight and the measurements, and Ghana does the same on arrival for the
 * companies that measure here — and until now neither desk saw a figure, so a
 * wrong measurement was discovered only when somebody opened the bill later,
 * often after the cargo had left.
 *
 * WHAT THIS IS, AND WHAT IT DELIBERATELY IS NOT
 *
 * It is the IMPORTER'S price: the number that will appear on their bill, on the
 * same arithmetic the bill itself uses (volume × the rate the group is billed
 * at, converted at the rate fixed when the group was priced). It is not the
 * company's cost, not the platform's fee, and not a margin — those are not in
 * this file, are not fetched, and cannot leak through it. An office desk that
 * types measurements needs to check its own work; it does not need to know what
 * the company paid, and the owner's rule is that only administrators see that.
 *
 * The two arithmetic paths mirror Consolidation::freightCharge():
 *
 *   · a rate per CBM     → this carton's volume × the rate (the ordinary bill);
 *   · an agreed flat sum → this carton's share of it, by volume (an override the
 *                          office negotiated, which the bill also honours).
 *
 * A carton with no volume, no group, or a group with no price yet is not an
 * error: it is a fact the desk should be told, in words, beside the fields it
 * is typing into. "Not priced yet" is information; a blank is a doubt.
 */
final class CartonPrice
{
    /** No measurements on the carton yet — nothing to price. */
    public const NO_MEASURE = 'no_measure';

    /** The carton is not part of any bill yet. */
    public const NO_GROUP = 'no_group';

    /** The group exists but the office has not set its rate (or a dollar rate is missing its conversion). */
    public const NO_RATE = 'no_rate';

    /**
     * @return array{
     *     priced: bool, amount: ?float, currency: string, cbm: float, weight: ?float,
     *     group: ?string, rate: ?float, rate_currency: ?string, rate_in_cedis: ?float,
     *     group_charge: ?float, reason: ?string
     * }
     */
    public static function for(Package $package): array
    {
        $package->loadMissing(['consolidation']);

        $group = $package->consolidation;
        $cbm = round((float) $package->cbm, 3);

        $answer = [
            'priced' => false,
            'amount' => null,
            'currency' => Consolidation::CUSTOMER_CURRENCY,
            'cbm' => $cbm,
            'weight' => $package->actual_weight !== null ? round((float) $package->actual_weight, 2) : null,
            'group' => $group?->reference,
            'rate' => null,
            'rate_currency' => null,
            'rate_in_cedis' => null,
            'group_charge' => $group?->freightCharge(),
            'reason' => null,
        ];

        if ($cbm <= 0.0) {
            return [...$answer, 'reason' => self::NO_MEASURE];
        }

        if (! $group) {
            return [...$answer, 'reason' => self::NO_GROUP];
        }

        $rate = $group->rate_per_cbm !== null ? round((float) $group->rate_per_cbm, 2) : null;
        $rateCurrency = strtoupper((string) ($group->rate_currency ?: $group->currency ?: 'GHS'));

        if ($rate !== null) {
            /* A rate quoted in dollars is converted at the rate this group was
               priced with — the bill fixes it the same way, so a moving exchange
               rate cannot make the desk's figure disagree with the customer's. */
            $inCedis = $rateCurrency === 'USD'
                ? ($group->fx_rate !== null ? round($rate * (float) $group->fx_rate, 2) : null)
                : $rate;

            if ($inCedis === null) {
                return [...$answer, 'reason' => self::NO_RATE, 'rate' => $rate, 'rate_currency' => $rateCurrency];
            }

            return [
                ...$answer,
                'priced' => true,
                'amount' => round($cbm * $inCedis, 2),
                'rate' => $rate,
                'rate_currency' => $rateCurrency,
                'rate_in_cedis' => $inCedis,
            ];
        }

        /* No per-CBM rate, but an agreed flat charge for the group: this carton
           carries its share of it by volume. The bill's own freightCharge() is
           the number being shared, so the shares add up to the bill. */
        $groupCharge = $group->freightCharge();
        $groupCbm = round((float) $group->total_cbm, 3);

        if ($groupCharge !== null && $groupCbm > 0.0) {
            return [
                ...$answer,
                'priced' => true,
                'amount' => round($cbm / $groupCbm * $groupCharge, 2),
                'group_charge' => $groupCharge,
            ];
        }

        return [...$answer, 'reason' => self::NO_RATE];
    }
}
