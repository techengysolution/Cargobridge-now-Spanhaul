<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Customer extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'customer_code', 'name', 'location', 'phone', 'whatsapp_number', 'email', 'preferred_channels', 'communication_consent', 'consent_recorded_at', 'last_login_at', 'is_active', 'notes', 'shipping_mark', 'pin_hash'];

    protected function casts(): array
    {
        return ['preferred_channels' => 'array', 'communication_consent' => 'boolean', 'consent_recorded_at' => 'datetime', 'last_login_at' => 'datetime', 'is_active' => 'boolean'];
    }

    /**
     * Every importer gets a shipping mark of their own, per company: the
     * company's receiver prefix plus first name, location and unique number.
     * It is generated once, registered against the company, printed into
     * the address block the importer copies, and written on their cartons.
     * The same person at a different company gets a different mark.
     */
    protected static function booted(): void
    {
        static::created(function (Customer $customer): void {
            if ($customer->company_id && blank($customer->shipping_mark)) {
                $customer->shipping_mark = static::generateShippingMark(
                    (string) $customer->name,
                    (int) $customer->company_id,
                    $customer->location,
                    (int) $customer->getKey(),
                );
                $customer->saveQuietly();
            }
        });
    }

    public static function generateShippingMark(string $name, int $companyId, ?string $location = null, ?int $uniqueNumber = null): string
    {
        $company = Company::withoutGlobalScopes()->find($companyId);
        $prefix = Schema::hasColumn('companies', 'warehouse_receiver_prefix')
            ? (string) $company?->warehouse_receiver_prefix
            : Company::defaultWarehousePrefix((string) $company?->name);
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($prefix)));
        $prefix = substr($prefix ?: 'WH', 0, 10);

        $firstName = static::firstNameSegment($name);
        $place = static::markSegment((string) $location, 'GHANA', 30);
        $sequence = $uniqueNumber ?: (int) static::withoutGlobalScopes()->max('id') + 1;

        do {
            $mark = $prefix.'('.$firstName.'-'.$place.'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT).')';
            $sequence++;
        } while (static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('shipping_mark', $mark)
            ->exists());

        return $mark;
    }

    public function firstNameForMark(): string
    {
        return static::firstNameSegment((string) $this->name);
    }

    private static function firstNameSegment(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return static::markSegment($parts[0] ?? '', 'IMPORTER', 20);
    }

    private static function markSegment(string $value, string $fallback, int $maximum): string
    {
        $value = strtoupper(trim((string) preg_replace('/\s+/', '-', (string) preg_replace('/[^A-Za-z0-9]+/', ' ', Str::ascii($value))), '-'));

        return rtrim(substr($value ?: $fallback, 0, $maximum), '-');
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
