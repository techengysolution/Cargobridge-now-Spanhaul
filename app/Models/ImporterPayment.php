<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImporterPayment extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'customer_id', 'consolidation_id', 'gateway', 'reference',
        'checkout_key', 'provider_reference', 'amount', 'currency', 'status', 'payer_email',
        'authorization_url', 'access_code', 'channel', 'failure_reason',
        'provider_payload', 'paid_at', 'refunded_amount', 'refund_reference', 'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'provider_payload' => 'array',
            'paid_at' => 'datetime',
            'refunded_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }
}
