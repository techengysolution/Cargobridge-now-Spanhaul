<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ShipmentBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a customer system is allowed to see about one of its shipment
 * batches: the schedule, the route, the vessel/flight/container references.
 *
 * Deliberately omitted: `notes` (the office's free text) and `created_by`
 * (a staff identity). `package_count` is included because a system that
 * pulls its packages can derive it, and it makes batch/package reconciliation
 * a one-field check instead of a re-count.
 *
 * @mixin ShipmentBatch
 */
class BatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'method' => $this->shipping_method,
            'origin' => $this->origin,
            'destination' => $this->destination,
            'status' => $this->status,
            'estimated_loading_at' => $this->estimated_loading_at?->toIso8601String(),
            'actual_loading_at' => $this->actual_loading_at?->toIso8601String(),
            'estimated_departure_at' => $this->estimated_departure_at?->toIso8601String(),
            'actual_departure_at' => $this->actual_departure_at?->toIso8601String(),
            'estimated_arrival_at' => $this->estimated_arrival_at?->toIso8601String(),
            'actual_arrival_at' => $this->actual_arrival_at?->toIso8601String(),
            'transit_days' => $this->transit_days,
            'flight_reference' => $this->flight_reference,
            'vessel_reference' => $this->vessel_reference,
            'container_reference' => $this->container_reference,
            'package_count' => $this->packages_count,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
