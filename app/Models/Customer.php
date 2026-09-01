<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'customer_code', 'name', 'phone', 'whatsapp_number', 'email', 'preferred_channels', 'communication_consent', 'consent_recorded_at', 'last_login_at', 'is_active', 'notes', 'shipping_mark', 'pin_hash'];

    protected function casts(): array
    {
        return ['preferred_channels' => 'array', 'communication_consent' => 'boolean', 'consent_recorded_at' => 'datetime', 'last_login_at' => 'datetime', 'is_active' => 'boolean'];
    }

    /**
     * Every importer gets a shipping mark of their own, per company, the
     * way it works traditionally: the person's name plus a unique number.
     * It is generated once, registered against the company, printed into
     * the address block the importer copies, and written on their cartons.
     * The same person at a different company gets a different mark.
     */
    protected static function booted(): void
    {
        static::creating(function (Customer $customer): void {
            if ($customer->company_id && blank($customer->shipping_mark)) {
                $customer->shipping_mark = static::generateShippingMark((string) $customer->name, (int) $customer->company_id);
            }
        });
    }

    public static function generateShippingMark(string $name, int $companyId): string
    {
        $base = strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z]+/', ' ', $name))));
        if ($base === '') {
            $base = 'IMPORTER';
        }
        $base = rtrim(substr($base, 0, 40));

        $sequence = (int) static::withoutGlobalScopes()->where('company_id', $companyId)->count() + 1;

        do {
            $mark = $base.'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $sequence++;
        } while (static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('shipping_mark', $mark)
            ->exists());

        return $mark;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function importerPayments(): HasMany
    {
        return $this->hasMany(ImporterPayment::class);
    }
}
