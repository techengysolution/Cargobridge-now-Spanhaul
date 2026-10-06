<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a customer system is allowed to see about one of its packages.
 *
 * The rule is: never more than the public tracking page shows a stranger.
 * So no internal_notes, no customer_notes, no declared values, no supplier,
 * no staff names (received_by, collected_by_*), no secure_token. Everything
 * below is operational: where the cargo is, how much there is, when it
 * moved.
 *
 * @mixin Package
 */
class PackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $package = $this;

        return [
            'internal_id' => $package->internal_package_id,
            'tracking_number' => $package->courier_tracking_number,
            'shipping_mark' => $package->shipping_mark,
            'status' => $package->current_status,
            'method' => $package->shipping_method,
            'quantity' => [
                'expected' => $package->expected_quantity,
                'received' => $package->received_quantity,
                'unit' => $package->quantity_unit,
            ],
            'expected_weight_kg' => $package->expected_weight,
            'actual_weight_kg' => $package->actual_weight,
            'dimensions_cm' => ($package->length_cm && $package->width_cm && $package->height_cm)
                ? ['l' => $package->length_cm, 'w' => $package->width_cm, 'h' => $package->height_cm]
                : null,
            'cbm' => $package->cbm,
            'condition' => $package->condition,
            'batch_id' => $package->shipment_batch_id,
            'warehouse_location' => $package->warehouse_location,
            'expected_at' => $package->expected_at?->toIso8601String(),
            'received_at' => $package->received_at?->toIso8601String(),
            'completed_at' => $package->completed_at?->toIso8601String(),
            'updated_at' => $package->updated_at?->toIso8601String(),
        ];
    }
}
