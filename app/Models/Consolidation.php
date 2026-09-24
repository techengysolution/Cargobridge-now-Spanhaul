<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chargeable unit built from several of an importer's packages.
 *
 * Shipping in this market is priced by volume: the consolidation carries a
 * total in cubic metres (CBM) and a rate per CBM, and the importer is charged
 * once for the group instead of once per carton.
 */
class Consolidation extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['draft', 'confirmed'];

    protected $fillable = [
        'company_id', 'customer_id', 'reference', 'total_cbm', 'cbm_overridden',
        'rate_per_cbm', 'rate_currency', 'fx_rate', 'currency', 'charge_amount', 'amount_paid', 'payment_note',
        'paid_at', 'last_payment_at', 'confirmed_at', 'bill_due_at', 'bill_sent_at', 'bill_sent_by', 'last_payment_reminder_at', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total_cbm' => 'decimal:3',
            'cbm_overridden' => 'boolean',
            'rate_per_cbm' => 'decimal:2',
            'rate_currency' => 'string',
            'fx_rate' => 'decimal:4',
            'charge_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'paid_at' => 'datetime',
            'last_payment_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'bill_due_at' => 'date',
            'bill_sent_at' => 'datetime',
            'last_payment_reminder_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function billSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bill_sent_by');
    }

    public function importerPayments(): HasMany
    {
        return $this->hasMany(ImporterPayment::class);
    }

    /** Sum of the members' volumes, in cubic metres. */
    public function computedCbm(): float
    {
        return round((float) $this->packages()->get()->sum(fn (Package $package) => $package->cbm), 3);
    }

    /** total_cbm x rate_per_cbm, when both are known. */
    public function computedCharge(): ?float
    {
        if ($this->rate_per_cbm === null) {
            return null;
        }

        $quoted = (float) $this->total_cbm * (float) $this->rate_per_cbm;

        // Quoted in dollars: the importer pays the cedi equivalent at the rate
        // this bill was worked out with, not at today's rate.
        if ($this->quotedInDollars()) {
            if ($this->fx_rate === null) {
                return null;
            }

            $quoted *= (float) $this->fx_rate;
        }

        return round($quoted, 2);
    }

    /** True when the per-CBM rate on this bill was quoted in US dollars. */
    public function quotedInDollars(): bool
    {
        return strtoupper((string) ($this->rate_currency ?: $this->currency ?: 'GHS')) === 'USD';
    }

    /**
     * The bill's arithmetic, in the order a person reads it: volume, the rate
     * quoted, what that comes to in the quoted currency, and — where the quote
     * was in dollars — the rate used and the cedi total.
     *
     * @return array<string, mixed>
     */
    public function chargeBreakdown(): array
    {
        $quoted = $this->rate_per_cbm === null ? null : round((float) $this->total_cbm * (float) $this->rate_per_cbm, 2);

        return [
            'cbm' => round((float) $this->total_cbm, 3),
            'rate' => $this->rate_per_cbm === null ? null : round((float) $this->rate_per_cbm, 2),
            'rate_currency' => $this->quotedInDollars() ? 'USD' : (string) ($this->currency ?: 'GHS'),
            'quoted_total' => $quoted,
            'fx_rate' => $this->quotedInDollars() && $this->fx_rate !== null ? round((float) $this->fx_rate, 4) : null,
            'charged' => $this->finalCharge(),
            'currency' => (string) ($this->currency ?: 'GHS'),
            'converted' => $this->quotedInDollars(),
        ];
    }

    /** The confirmed customer-facing charge, including a manual override. */
    public function finalCharge(): ?float
    {
        return $this->charge_amount !== null
            ? round((float) $this->charge_amount, 2)
            : $this->computedCharge();
    }

    public function outstandingAmount(): ?float
    {
        $charge = $this->finalCharge();

        return $charge === null ? null : max(0, round($charge - (float) $this->amount_paid, 2));
    }

    public function settlementStatus(): string
    {
        $charge = $this->finalCharge();
        if ($charge === null) {
            return 'not_priced';
        }
        if ($charge <= 0 || (float) $this->amount_paid >= $charge) {
            return 'paid';
        }

        return (float) $this->amount_paid > 0 ? 'part_paid' : 'unpaid';
    }

    public function billStatus(): string
    {
        if ($this->settlementStatus() === 'paid') {
            return 'paid';
        }
        if ($this->bill_sent_at === null) {
            return 'ready_to_send';
        }
        if ($this->bill_due_at?->isPast()) {
            return 'overdue';
        }

        return $this->settlementStatus() === 'part_paid' ? 'part_paid' : 'sent';
    }
}
