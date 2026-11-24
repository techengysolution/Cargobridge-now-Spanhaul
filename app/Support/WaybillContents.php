<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;

/**
 * Everything the waybill prints.
 *
 * The owner's list, 28 September 2026: "waybill number, origin and destination
 * addresses, shipper / consignee, package count + weight, goods description,
 * shipment reference, carrier, your logo."
 *
 * Who is who on a consolidated shipment, plainly: the shipper is the company
 * moving the cargo (its China warehouse is where the goods physically start),
 * the consignee is the importer receiving them, and the carrier is the flight,
 * vessel or container the load travelled on — taken from the shipment record
 * rather than typed again, so a waybill can never disagree with the manifest it
 * travels beside.
 *
 * The goods description is assembled from the cartons themselves and capped:
 * a waybill that lists forty descriptions is a manifest, and the manifest
 * already exists. The cap is stated on the document ("and N more") so the
 * abbreviation is visible instead of silent.
 */
class WaybillContents
{
    public const DESCRIPTION_LIMIT = 6;

    /**
     * @return array<string, mixed>
     */
    public static function for(Company $company, Consolidation $consolidation, ?Customer $customer): array
    {
        $consolidation->loadMissing([
            'packages' => fn ($query) => $query
                ->with(['batch:id,reference,shipping_method,flight_reference,vessel_reference,container_reference,origin,destination'])
                ->orderBy('internal_package_id'),
        ]);

        $packages = $consolidation->packages;
        $batches = $packages
            ->map(fn (Package $package) => $package->batch)
            ->filter()
            ->unique('id')
            ->values();

        $descriptions = $packages
            ->map(fn (Package $package): string => trim((string) $package->description))
            ->filter()
            ->unique()
            ->values();

        $cargoMethod = $consolidation->cargoMethod();
        $chinaAddress = $company->chinaAddressForMethod($cargoMethod);
        $chinaContact = $company->chinaContactForMethod($cargoMethod);
        $origin = $batches->pluck('origin')->filter()->unique()->first()
            ?: ($chinaAddress !== '' ? 'China warehouse' : null);

        return [
            'company' => $company,
            'consolidation' => $consolidation,
            'customer' => $customer,
            'packages' => $packages,
            /* Which measure leads on this document: sea cargo is read by volume,
               air cargo by weight (CargoMeasure; the owner's rule of 29 September
               2026). Derived here, in the contents the office and the importer
               both print, so no door can present the same consignment differently. */
            'cargoMethod' => $cargoMethod,
            'totals' => PackageTotals::of($packages),
            'batches' => $batches,
            'documentNumber' => 'WB-'.$consolidation->reference,
            /* The addresses as the company recorded them — a waybill with an
               address nobody typed is a waybill that gets a load refused. */
            'shipper' => [
                'name' => $company->name,
                'address' => $chinaAddress !== '' ? $chinaAddress : null,
                'contact' => $chinaContact ?: $company->support_phone,
            ],
            'consignee' => [
                'name' => $customer?->name ?: 'Unclaimed cargo',
                'address' => $customer?->location ?: $company->ghana_office_address,
                'contact' => $customer?->phone ?: $company->support_phone,
            ],
            'origin' => $origin,
            'destination' => $batches->pluck('destination')->filter()->unique()->first()
                ?: ($customer?->location ?: 'Accra'),
            'carrier' => self::carrier($batches->all(), $company),
            'description' => $descriptions->take(self::DESCRIPTION_LIMIT)->implode(' · '),
            'descriptionRemainder' => max(0, $descriptions->count() - self::DESCRIPTION_LIMIT),
        ];
    }

    /**
     * The line a carrier is identified by: mode, then whatever reference the
     * shipment actually carries. Never invented — a waybill is a transport
     * document and a made-up flight number is a forged one.
     *
     * @param  array<int, mixed>  $batches
     */
    private static function carrier(array $batches, Company $company): array
    {
        $method = null;
        $reference = null;
        $container = null;

        foreach ($batches as $batch) {
            $method ??= $batch->shipping_method ? ucfirst((string) $batch->shipping_method).' freight' : null;
            $reference ??= $batch->flight_reference ?: $batch->vessel_reference;
            $container ??= $batch->container_reference;
        }

        return [
            'method' => $method ?: 'Freight',
            'reference' => $reference,
            'container' => $container,
            'handled_by' => $company->name,
        ];
    }
}
