<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'customer_id', 'package_id', 'shipment_batch_id', 'loading_schedule_id', 'consolidation_id', 'covered_package_ids', 'event_type', 'channel', 'recipient', 'rendered_message', 'rendered_locale', 'template_name', 'template_data', 'idempotency_key', 'provider_reference', 'delivery_status', 'attempt_count', 'error_message', 'sent_at', 'delivered_at', 'read_at'];

    protected function casts(): array
    {
        return ['template_data' => 'array', 'covered_package_ids' => 'array', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function loadingSchedule(): BelongsTo
    {
        return $this->belongsTo(LoadingSchedule::class);
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }
}
