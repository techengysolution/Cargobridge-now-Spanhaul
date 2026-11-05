<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One integration-relevant state change, queued for delivery to a customer
 * system's webhook endpoints (slice 4).
 *
 * The row is written in the same transaction as the state change that
 * caused it — so `created_at` is the moment the world actually changed, and
 * a rolled-back transaction never leaves an event behind. `dispatched_at`
 * stays null until the dispatcher has delivered it, which is how the poller
 * knows what is still owed.
 *
 * Plain timestamp table, like the audit log: a log, not an editable record.
 */
class IntegrationEvent extends Model
{
    use BelongsToCompany;

    /** @var string */
    protected $table = 'integration_events';

    /** @var string */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'event_type', 'company_id', 'package_id', 'shipment_batch_id', 'consolidation_id',
        'idempotency_key', 'payload', 'created_at', 'dispatched_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
        'dispatched_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function shipmentBatch(): BelongsTo
    {
        return $this->belongsTo(ShipmentBatch::class, 'shipment_batch_id');
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }
}
