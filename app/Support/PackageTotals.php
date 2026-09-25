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
            $cartons += (int) ($package->received_quantity ?: $package->expected_quantity ?: 1);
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
}
