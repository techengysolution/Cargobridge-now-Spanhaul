<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Consolidation;
use App\Models\Package;
use App\Models\ShipmentBatch;
use Illuminate\Support\Collection;

/**
 * What is on a shipment, grouped the way the trade talks about it.
 *
 * The owner, 29 September 2026:
 *
 *   "The consolidate group simply is a group of packages that belongs to one
 *    owner, that same owner can have other packages but not part of the
 *    consolidation meanwhile both the single item and the consolidated item
 *    will be in the same shipment batch. The shipment batch is which comes
 *    together to fill a container. This goods may come from different importer.
 *    A shipment batch may have multiple consolidated carton of goods from
 *    different importers whose items have been consolidated."
 *
 * So a batch is read importer by importer, and within an importer the
 * consolidated group is ONE unit with its own totals, with that importer's
 * loose cartons ("singles") beside it. This class is the single reading of
 * that arrangement — the shipment page and the tests both use it, so the
 * screen cannot disagree with what the records say.
 *
 * Nothing here writes anything. It only orders and totals what is already
 * attached to the batch.
 */
final class BatchCargo
{
    /**
     * @return array{
     *     totals: array{packages: int, cartons: int, weight: float, cbm: float},
     *     importers: array<int, array<string, mixed>>,
     *     unclaimed: array<int, array<string, mixed>>
     * }
     */
    public static function of(ShipmentBatch $batch): array
    {
        $packages = Package::with([
            'customer:id,name,customer_code,phone,location',
            'consolidation:id,reference,status,total_cbm,charge_amount,currency',
        ])
            ->where('shipment_batch_id', $batch->id)
            ->orderBy('customer_id')
            ->orderBy('courier_tracking_number')
            ->get();

        $totals = PackageTotals::of($packages);

        /* One importer's cargo: their groups (each one unit) plus their loose
           cartons. A package with an owner but no group is a "single"; a group
           is keyed by its consolidation, and its packages keep their own rows
           so a carton can be found, removed and printed individually. */
        $importers = [];
        $unclaimed = [];

        foreach ($packages->groupBy(fn (Package $package) => $package->customer_id ?? 0) as $customerId => $held) {
            $groups = $held
                ->filter(fn (Package $package) => $package->consolidation_id !== null)
                ->groupBy('consolidation_id')
                ->map(function (Collection $groupPackages): array {
                    /** @var Package $first */
                    $first = $groupPackages->first();
                    $consolidation = $first->consolidation;
                    $groupTotals = PackageTotals::of($groupPackages);

                    return [
                        'id' => $consolidation?->id ?? $first->consolidation_id,
                        'reference' => $consolidation?->reference,
                        'status' => $consolidation?->status,
                        'currency' => $consolidation?->currency,
                        'charge_amount' => $consolidation?->charge_amount !== null ? (float) $consolidation->charge_amount : null,
                        'packages_count' => $groupPackages->count(),
                        'cartons' => $groupTotals['cartons'],
                        'weight' => $groupTotals['weight'],
                        'cbm' => $groupTotals['cbm'],
                        'packages' => $groupPackages->map(self::packageRow(...))->values()->all(),
                    ];
                })
                ->values()
                ->all();

            $singles = $held
                ->filter(fn (Package $package) => $package->consolidation_id === null)
                ->map(self::packageRow(...))
                ->values()
                ->all();

            /** @var Package $any */
            $any = $held->first();
            $customer = $any->customer;

            $entry = [
                'customer' => [
                    'id' => $customer?->id,
                    'name' => $customer?->name ?? 'Unclaimed',
                    'code' => $customer?->customer_code,
                    'phone' => $customer?->phone,
                    'location' => $customer?->location,
                ],
                'groups' => $groups,
                'singles' => $singles,
                'packages_count' => $held->count(),
                'cartons' => PackageTotals::of($held)['cartons'],
                'cbm' => PackageTotals::of($held)['cbm'],
                'weight' => PackageTotals::of($held)['weight'],
            ];

            if ($customerId === 0) {
                $unclaimed[] = $entry;
            } else {
                $importers[] = $entry;
            }
        }

        usort($importers, fn (array $a, array $b) => strcmp((string) $a['customer']['name'], (string) $b['customer']['name']));

        return [
            'totals' => $totals,
            'importers' => $importers,
            'unclaimed' => $unclaimed,
        ];
    }

    /**
     * One carton row, as every screen and document shows it.
     *
     * @return array<string, mixed>
     */
    public static function packageRow(Package $package): array
    {
        return [
            'id' => $package->id,
            'tracking' => $package->courier_tracking_number,
            'internal_id' => $package->internal_package_id,
            'mark' => $package->shipping_mark,
            'description' => $package->description,
            'cartons' => (int) ($package->received_quantity ?: $package->expected_quantity ?: 1),
            'weight' => $package->actual_weight !== null ? (float) $package->actual_weight : null,
            'cbm' => round((float) $package->cbm, 3),
            'status' => $package->current_status,
            'consolidation_id' => $package->consolidation_id,
            'customer_id' => $package->customer_id,
        ];
    }

    /** Does the carton's declared method agree with the shipment's? */
    public static function methodAgrees(ShipmentBatch $batch, Package $package): bool
    {
        return strtolower((string) $package->shipping_method) === strtolower((string) $batch->shipping_method);
    }

    /**
     * The cartons the importer says travel differently from this shipment —
     * the ones the desk must be warned about, and the ones whose record follows
     * the shipment when the desk insists.
     *
     * @param  Collection<int, Package>  $packages
     * @return Collection<int, Package>
     */
    public static function methodMismatches(ShipmentBatch $batch, Collection $packages): Collection
    {
        return $packages
            ->filter(fn (Package $package) => ! self::methodAgrees($batch, $package))
            ->values();
    }

    /** One plain sentence naming the carton and the difference. */
    public static function methodSentence(ShipmentBatch $batch, Package $package, ?string $label = null): string
    {
        $label ??= $package->internal_package_id ?: $package->courier_tracking_number;

        return $label.' is '.strtoupper((string) $package->shipping_method)
            .' cargo and this shipment is '.strtoupper((string) $batch->shipping_method).'.';
    }

    /**
     * The same sentence for a whole group: how many of its cartons differ, and
     * in which direction.
     *
     * @param  Collection<int, Package>  $mismatches
     */
    public static function groupMethodSentence(ShipmentBatch $batch, Consolidation $group, Collection $mismatches): string
    {
        $count = $mismatches->count();

        return $group->reference.' has '.$count.' '.($count === 1 ? 'carton' : 'cartons').' the importer says '
            .($count === 1 ? 'travels' : 'travel').' '.strtoupper((string) $mismatches->first()->shipping_method)
            .' and this shipment is '.strtoupper((string) $batch->shipping_method).'.';
    }

    /**
     * Every reason a group of packages cannot go on this shipment — named.
     *
     * The owner chose this behaviour explicitly (29 September 2026): when one
     * carton of a consolidation is not ready, "refuse the whole group and name
     * the carton". Attaching part of a group and saying nothing is how cargo
     * goes missing between two screens, which is the same reason the existing
     * attach() refuses a partially-eligible selection.
     *
     * The method rule changed on 30 September 2026. The owner:
     *
     *   "because they get to select which shipment method, when an item is being
     *    added to a batch and this batch is sea, sea items should appear first,
     *    but if the warehouse decides to still take air to sea prompt first but
     *    allow it they insist. What the importers say the shipment method should
     *    be should always stay a priority when loading to a batch unless the
     *    warehouse still wants to do something else."
     *
     * So a carton whose importer said AIR is no longer forbidden on a SEA
     * shipment: the desk is warned first, and if it insists the carton moves and
     * its record follows the shipment (asked which, he chose "change the carton
     * to the shipment's method" — the carton really is travelling by sea now).
     * `$insisting` is how a caller says "the desk was told, and said yes". It is
     * never inferred, and every other refusal stands whatever the caller says.
     *
     * @param  Collection<int, Package>  $packages
     * @param  bool  $insisting  the desk has been warned about the method and insists
     * @return array<int, string> one plain sentence per offender
     */
    public static function refusalsFor(ShipmentBatch $batch, Collection $packages, bool $insisting = false): array
    {
        $refusals = [];

        foreach ($packages as $package) {
            $label = $package->internal_package_id ?: $package->courier_tracking_number;

            if ((int) $package->company_id !== (int) $batch->company_id) {
                $refusals[] = $label.' belongs to another company.';

                continue;
            }

            if ($package->shipment_batch_id === $batch->id) {
                $refusals[] = $label.' is already on this shipment.';

                continue;
            }

            if ($package->shipment_batch_id !== null) {
                $on = ShipmentBatch::withoutGlobalScopes()->find($package->shipment_batch_id);
                $refusals[] = $label.' is already on shipment '.($on?->reference ?? '#'.$package->shipment_batch_id).' — take it off there first.';

                continue;
            }

            if ($package->current_status !== 'received_verified_china') {
                $refusals[] = $label.' has not been received and verified at the China warehouse yet.';

                continue;
            }

            if (! self::methodAgrees($batch, $package) && ! $insisting) {
                $refusals[] = self::methodSentence($batch, $package, $label);

                continue;
            }
        }

        if ($batch->status === 'closed') {
            array_unshift($refusals, 'This shipment is closed and can no longer take cargo.');
        }

        return $refusals;
    }
}
