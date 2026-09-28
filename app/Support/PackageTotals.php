<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The figures that head every printed bill: how many packages and cartons, what
 * they weighed and what they measured.
 *
 * Shared by the office's paperwork and the importer's own download, so the two
 * can never disagree about the same consignment.
 */
class PackageTotals
{
    /**
     * @param  iterable<int, \App\Models\Package>  $packages
     * @return array{packages: int, cartons: int, weight: float, cbm: float}
     */
    public static function of(iterable $packages): array
    {
        $cartons = 0;
        $weight = 0.0;
        $cbm = 0.0;
        $count = 0;

        foreach ($packages as $package) {
            $count++;
            $cartons += self::cartonsOf($package);
            $weight += (float) ($package->actual_weight ?? 0);
            $cbm += (float) $package->cbm;
        }

        return [
            'packages' => $count,
            'cartons' => $cartons,
            'weight' => round($weight, 3),
            'cbm' => round($cbm, 3),
        ];
    }

    /**
     * One package's carton count: what was received, else what was expected,
     * else one carton. Written once so the screens, the printed totals and the
     * picker cannot disagree about how many boxes a row means.
     */
    public static function cartonsOf(\App\Models\Package $package): int
    {
        return (int) ($package->received_quantity ?: $package->expected_quantity ?: 1);
    }

    /**
     * The same carton rule as of(), written as SQL so a shipment list can count
     * what is really on a batch without loading thousands of package rows.
     *
     * It is written here — beside the PHP rule — on purpose: the two must
     * always agree, and a test counts a fixture both ways to prove they do.
     * The owner asked why a batch did not show "the real number of items added
     * to it": the screens counted package records while the printed manifest
     * counted cartons, and a package record is often several cartons.
     */
    public static function cartonsSql(string $table = 'packages'): string
    {
        return "COALESCE(SUM(COALESCE({$table}.received_quantity, {$table}.expected_quantity, 1)), 0)";
    }
}
