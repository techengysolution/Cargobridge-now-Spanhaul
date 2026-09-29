<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;

/**
 * Everything the proof of delivery prints.
 *
 * The owner's list, 28 September 2026: "shipment reference, importer + mark,
 * date and time of collection, who collected (name + contact), your stamp."
 *
 * The collector is recorded per carton, because cargo is booked out in two
 * visits more often than anyone plans for. When every carton on the shipment
 * was collected by the same person the document says so once, at the top, the
 * way a person would; when it was not, it says that plainly and stamps each
 * line, instead of inventing a single handover that never happened.
 */
class PodContents
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Company $company, Consolidation $consolidation, ?Customer $customer): array
    {
        $consolidation->loadMissing([
            'packages' => fn ($query) => $query
                ->with(['batch:id,reference,shipping_method,flight_reference,vessel_reference'])
                ->orderBy('internal_package_id'),
        ]);

        $packages = $consolidation->packages;

        $collectors = $packages
            ->filter(fn (Package $package): bool => (bool) $package->collected_by_name)
            ->map(fn (Package $package): array => [
                'name' => (string) $package->collected_by_name,
                'phone' => (string) $package->collected_by_phone,
                'relation' => $package->collected_by_relation,
            ])
            ->unique(fn (array $collector): string => $collector['name'].'|'.$collector['phone'])
            ->values();

        $stamps = $packages
            ->map(fn (Package $package) => $package->collected_at)
            ->filter()
            ->sort()
            ->values();

        $collected = $packages->filter(fn (Package $package): bool => $package->collected_at !== null)->count();

        return [
            'company' => $company,
            'consolidation' => $consolidation,
            'customer' => $customer,
            'packages' => $packages,
            /* Which measure leads on this document: sea cargo is read by volume,
               air cargo by weight (CargoMeasure; the owner's rule of 29 September
               2026). Derived here, in the contents the office and the importer
               both print, so no door can present the same consignment differently. */
            'cargoMethod' => $consolidation->cargoMethod(),
            'totals' => PackageTotals::of($packages),
            /* The shipment this cargo arrived on: the same reference the bill
               and the waybill carry, so the three documents describe one thing. */
            'batches' => $packages
                ->map(fn (Package $package) => $package->batch)
                ->filter()
                ->unique('id')
                ->values(),
            'documentNumber' => 'POD-'.$consolidation->reference,
            'collectors' => $collectors,
            /* One handover or several — the document must not blur the two. */
            'singleCollector' => $collectors->count() === 1 && $collected === $packages->count(),
            'collectedCount' => $collected,
            'packageCount' => $packages->count(),
            'collectedFrom' => $stamps->first(),
            'collectedTo' => $stamps->last(),
        ];
    }
}
