<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;

/**
 * Everything the delivery note prints.
 *
 * The owner's list, 28 September 2026: "note number, date, importer + delivery
 * address, package list (mark, description, quantity, weight), shipment
 * reference, receiver signature line, your logo."
 *
 * The note number is derived from the shipment ("DN-" + the consolidation
 * reference) rather than minted from a counter. A counter adds a table, a
 * migration and a way to lose a number; a shipment already has an identity, and
 * a delivery note that shares it can always be traced back to the cargo it
 * describes. Importers collect from Spanhaul — the owner settled that in
 * September ("Collect") — so the delivery address is the importer's own
 * location, and the person signing is the person who took the goods.
 */
class DeliveryNoteContents
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Company $company, Consolidation $consolidation, ?Customer $customer): array
    {
        $consolidation->loadMissing([
            'packages' => fn ($query) => $query
                ->with(['batch:id,reference,shipping_method'])
                ->orderBy('internal_package_id'),
        ]);

        $packages = $consolidation->packages;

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
            'batches' => $packages
                ->map(fn ($package) => $package->batch)
                ->filter()
                ->unique('id')
                ->values(),
            'documentNumber' => 'DN-'.$consolidation->reference,
            'deliveryAddress' => $customer?->location,
            'deliveryPhone' => $customer?->phone,
        ];
    }
}
