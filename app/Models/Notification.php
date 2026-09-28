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

    /**
     * Messages the gateway actually took, and charged us for.
     *
     * This is the only honest test of "did the company pay for this message?",
     * and it is deliberately not a list of delivery states. A state is a
     * promise about the future — the SMS delivery-status webhook is still to be
     * built, so `delivered` means "shown in the portal" on some rows and
     * "the mast confirmed it" on others — while `sent_at` plus a
     * `provider_reference` is a fact about the past: the gateway answered, and
     * there is a message id to prove it.
     *
     * Found on the live account on 28 September 2026, which is why this exists:
     *
     *   * one message that WAS sent and later marked read (id 32) was invisible
     *     to billing, because `read` was not in the counted states — the
     *     customer had read it, and the platform was never paid for it;
     *   * two messages that were NEVER sent (queued when the portal marked them
     *     read, an old bug) still burned two of the company's free hundred —
     *     the allowance was being spent on texts that never left the building.
     *
     * Simulations are excluded by the same rule: the simulate path writes
     * `sent_at` but no provider answers, so a preview is never billed.
     */
    public function scopeReached($query)
    {
        return $query->whereNotNull('sent_at')->whereNotNull('provider_reference');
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
