<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\IntegrationEventService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusHistory extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['company_id', 'package_id', 'shipment_batch_id', 'previous_status', 'new_status', 'location', 'note', 'source', 'changed_by', 'created_at'];

    /**
     * The single choke point for customer-integration events (slice 3):
     * every status change in the system writes a StatusHistory row inside
     * its transaction, so capturing here is both exhaustive and
     * transaction-atomic. Edit-audit rows (no real change) produce nothing.
     */
    protected static function booted(): void
    {
        static::created(function (StatusHistory $history): void {
            app(IntegrationEventService::class)->fromStatusHistory($history);
        });
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ShipmentBatch::class, 'shipment_batch_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
