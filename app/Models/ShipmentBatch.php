<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShipmentBatch extends Model
{
    /** The one true shipment vocabulary, in workflow order. */
    /** Cargo may only be added or taken off while the shipment has not left China. */
    public const CARGO_STATUSES = ['open_for_assignment', 'scheduled', 'loading'];

    public const STATUSES = [
        'draft',
        'open_for_assignment',
        'scheduled',
        'loading',
        'loaded',
        'departed_china',
        'in_transit',
        'arrived_ghana',
        'customs_clearance',
        'released',
        'closed',
    ];

    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'reference', 'shipping_method', 'origin', 'destination', 'status', 'estimated_loading_at', 'actual_loading_at', 'estimated_departure_at', 'actual_departure_at', 'estimated_arrival_at', 'actual_arrival_at', 'transit_days', 'flight_reference', 'vessel_reference', 'container_reference', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['estimated_loading_at' => 'datetime', 'actual_loading_at' => 'datetime', 'estimated_departure_at' => 'datetime', 'actual_departure_at' => 'datetime', 'estimated_arrival_at' => 'datetime', 'actual_arrival_at' => 'datetime', 'transit_days' => 'integer'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function packages(): HasMany { return $this->hasMany(Package::class); }
    public function histories(): HasMany { return $this->hasMany(StatusHistory::class); }
}
