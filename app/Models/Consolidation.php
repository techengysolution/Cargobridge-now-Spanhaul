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
        'rate_per_cbm', 'currency', 'charge_amount', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total_cbm' => 'decimal:3',
            'cbm_overridden' => 'boolean',
            'rate_per_cbm' => 'decimal:2',
            'charge_amount' => 'decimal:2',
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

        return round((float) $this->total_cbm * (float) $this->rate_per_cbm, 2);
    }
}
