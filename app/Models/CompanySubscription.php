<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySubscription extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'plan', 'currency', 'amount', 'billing_cycle', 'billing_start', 'renews_on', 'is_active', 'notes'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'billing_start' => 'date',
            'renews_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Billing state derived from the renewal date and payments received.
     * Never stored, so it can never drift out of sync.
     */
    public function billingStatus(): string
    {
        if (! $this->is_active) {
            return 'cancelled';
        }

        if (! $this->renews_on) {
            return 'not_billed';
        }

        $paidThrough = $this->company?->payments()
            ->where('is_void', false)
            ->max('period_end');

        if ($paidThrough && $this->renews_on->lte($paidThrough)) {
            return 'paid';
        }

        return $this->renews_on->isPast() ? 'overdue' : 'due_soon';
    }
}
