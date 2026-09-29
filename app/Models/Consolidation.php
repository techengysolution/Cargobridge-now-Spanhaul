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

    /**
     * The currency the importer is charged in — and the only one a bill may
     * ever print as the amount owed.
     *
     * A company may quote its per-CBM rate in dollars (`rate_currency`), and
     * the dollar working is shown on the bill, but the figure the importer
     * settles is cedis, converted at the rate frozen on that bill. The two
     * were separately editable once; CONS-00002, a 144-cedi bill, went out
     * labelled "USD 144.00" because of it.
     */
    public const CUSTOMER_CURRENCY = 'GHS';

    protected $fillable = [
        'company_id', 'customer_id', 'reference', 'total_cbm', 'cbm_overridden',
        'rate_per_cbm', 'rate_currency', 'fx_rate', 'currency', 'charge_amount', 'amount_paid', 'payment_note',
        'paid_at', 'last_payment_at', 'confirmed_at', 'bill_due_at', 'bill_sent_at', 'bill_sent_by', 'last_payment_reminder_at', 'status', 'notes', 'created_by',
        'passthrough_sms_amount', 'passthrough_sms_messages', 'passthrough_platform_amount', 'passthrough_platform_units',
    ];

    protected static function booted(): void
    {
        // Enforced here rather than in a controller so no future screen, import
        // or console command can label a customer's money in another currency.
        static::saving(function (Consolidation $consolidation): void {
            $consolidation->currency = self::CUSTOMER_CURRENCY;
        });
    }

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
            'passthrough_sms_amount' => 'decimal:2',
            'passthrough_sms_messages' => 'integer',
            'passthrough_platform_amount' => 'decimal:2',
            'passthrough_platform_units' => 'decimal:3',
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

    /**
     * Is this consignment sea or air cargo?
     *
     * A consolidation is a group of packages, and each package is sea or air
     * (or carries the method of the shipment it is on). The documents need one
     * answer, because the leading figure on the paper depends on it: sea cargo
     * is read by volume, air cargo by weight (CargoMeasure).
     *
     * Returns the method when the whole consignment agrees on one, and null when
     * it is mixed or unrecorded — in which case the documents keep a neutral
     * order rather than picking a side for the customer.
     */
    public function cargoMethod(): ?string
    {
        $methods = $this->packages
            ->map(fn (Package $package) => strtolower((string) ($package->batch?->shipping_method ?: $package->shipping_method)))
            ->filter(fn ($method) => in_array($method, ['sea', 'air'], true))
            ->unique()
            ->values();

        return $methods->count() === 1 ? $methods->first() : null;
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
    /**
     * What the importer owes: the freight charge plus whatever the company
     * asked us to pass on to its importers — the SMS cost, and the platform
     * fee if the company distributes that too.
     *
     * The pass-through figures are FIXED when the bill is issued, so this
     * number, and the bill, portal and checkout that all read it, cannot change
     * under a customer who has already seen the bill.
     */
    public function finalCharge(): ?float
    {
        $freight = $this->freightCharge();

        return $freight === null
            ? null
            : round($freight + $this->passthroughSmsAmount() + $this->passthroughPlatformAmount(), 2);
    }

    /** The freight alone, before anything passed on to the importer. */
    public function freightCharge(): ?float
    {
        return $this->charge_amount !== null
            ? round((float) $this->charge_amount, 2)
            : $this->computedCharge();
    }

    public function passthroughSmsAmount(): float
    {
        return round((float) ($this->passthrough_sms_amount ?? 0), 2);
    }

    public function passthroughPlatformAmount(): float
    {
        return round((float) ($this->passthrough_platform_amount ?? 0), 2);
    }

    public function hasPassThroughs(): bool
    {
        return $this->passthroughSmsAmount() > 0 || $this->passthroughPlatformAmount() > 0;
    }

    public function outstandingAmount(): ?float
    {
        $charge = $this->finalCharge();

        return $charge === null ? null : max(0, round($charge - (float) $this->amount_paid, 2));
    }

    /**
     * The four steps a bill passes through, in the order staff work them, with
     * the next step named.
     *
     * The owner asked, of a group showing only an "EXPECTED" badge: "how do we
     * advance its state?" The honest answer is that there are two different
     * journeys on this page, and only one of them is the bill's:
     *
     *   · the BILL is grouped → confirmed → sent → paid, advanced from this
     *     screen by confirming, then sending the bill, then recording payment;
     *   · the CARTONS move on their own statuses (received in China, loaded,
     *     in transit, arrived Ghana, cleared, collected) — see cargoProgress().
     *
     * Nothing advances by itself, so the screen now says which step is next
     * instead of leaving a badge to imply it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function billingProgress(): array
    {
        $paid = $this->settlementStatus() === 'paid';

        $steps = [
            ['key' => 'grouped', 'label' => 'Cartons grouped', 'done' => true, 'hint' => 'The packages are charged as one group.'],
            ['key' => 'confirmed', 'label' => 'Confirmed for billing', 'done' => $this->status === 'confirmed', 'hint' => 'Locks the customer charge so an issued bill cannot move.'],
            ['key' => 'sent', 'label' => 'Bill sent', 'done' => $this->bill_sent_at !== null, 'hint' => 'The importer gets the amount, the due date and the online payment link.'],
            ['key' => 'paid', 'label' => 'Paid', 'done' => $paid, 'hint' => 'Recorded automatically from an online payment, or by hand for cash and mobile money.'],
        ];

        $nextFound = false;
        foreach ($steps as $index => $step) {
            $steps[$index]['current'] = ! $step['done'] && ! $nextFound;
            if ($steps[$index]['current']) {
                $nextFound = true;
            }
        }

        return $steps;
    }

    /** The next step to take on this bill, or null when it is settled. */
    public function nextBillingStep(): ?array
    {
        foreach ($this->billingProgress() as $step) {
            if ($step['current']) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Where the cartons themselves are, summarised from the members.
     *
     * A consolidation follows its cartons: staff change the packages' statuses
     * at the warehouse, on the loading list and at the Ghana desk, and this
     * rollup is what the group should show. It is deliberately not a second
     * status field that someone would have to remember to update.
     *
     * @return array<string, mixed>
     */
    public function cargoProgress(): array
    {
        $packages = $this->packages()->get();
        $total = $packages->count();

        if ($total === 0) {
            return ['total' => 0, 'counts' => [], 'stage' => null, 'all_at_one_stage' => true];
        }

        $counts = $packages->groupBy('current_status')->map->count()->all();

        // A group is only as far along as its slowest carton: three in transit
        // and one still expected reads as "expected", because that is the
        // carton someone has to deal with.
        $stage = collect(Package::STATUSES)->first(fn (string $status): bool => isset($counts[$status]));

        return [
            'total' => $total,
            'counts' => $counts,
            'stage' => $stage,
            'all_at_one_stage' => count($counts) === 1,
        ];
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
