<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One delivery attempt of an integration event to one customer endpoint
 * (slice 4). An append-only log row: a replay appends the next attempt,
 * it never rewrites history.
 */
class WebhookDelivery extends Model
{
    /** @var string */
    protected $table = 'webhook_deliveries';

    public const STATUS_PENDING = 'pending';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXHAUSTED = 'exhausted';

    /** @var list<string> */
    protected $fillable = [
        'integration_event_id', 'credential_id', 'attempt', 'status',
        'http_status', 'error', 'response_body', 'next_retry_at', 'delivered_at',
        'created_at', 'updated_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'http_status' => 'integer',
        'next_retry_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(IntegrationEvent::class, 'integration_event_id');
    }

    public function credential(): BelongsTo
    {
        return $this->belongsTo(ApiCredential::class, 'credential_id');
    }

    /** Delivered and exhausted are final: no further attempts are owed. */
    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_DELIVERED, self::STATUS_EXHAUSTED], true);
    }
}
