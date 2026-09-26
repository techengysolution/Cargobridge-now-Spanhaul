<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\GhanaPhone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Customer extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'customer_code', 'name', 'location', 'phone', 'whatsapp_number', 'email', 'preferred_channels', 'notification_preferences', 'communication_consent', 'consent_recorded_at', 'last_login_at', 'is_active', 'notes', 'shipping_mark', 'pin_hash', 'preferred_locale'];

    protected function casts(): array
    {
        return ['preferred_channels' => 'array', 'notification_preferences' => 'array', 'communication_consent' => 'boolean', 'consent_recorded_at' => 'datetime', 'last_login_at' => 'datetime', 'is_active' => 'boolean'];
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
        $prefix = static::normaliseReceiverPrefix($prefix);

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

    /**
     * Return the mark staff and importers should use now.
     *
     * The parenthesised importer identity is deliberately stable so changing
     * a company setting cannot detach cargo already in transit. Only the
     * receiver prefix is projected from the company's current setting.
     */
    public function currentShippingMark(?Company $company = null): string
    {
        $stored = trim((string) $this->getRawOriginal('shipping_mark'));
        if ($stored === '') {
            return '';
        }
        $suffix = $this->shippingMarkIdentitySuffix($stored);

        $company ??= $this->company;
        $prefix = static::normaliseReceiverPrefix((string) $company?->warehouse_receiver_prefix);

        return $prefix.$suffix;
    }

    /**
     * All marks that may still be printed on a carton for this importer.
     * Previous prefixes are kept as aliases when a company changes settings,
     * so receiving and sign-in continue to recognise labels already in use.
     *
     * @return array<int, string>
     */
    public function acceptedShippingMarks(?Company $company = null): array
    {
        $stored = trim((string) $this->getRawOriginal('shipping_mark'));
        if ($stored === '') {
            return [];
        }
        $suffix = $this->shippingMarkIdentitySuffix($stored);

        $company ??= $this->company;
        $prefixes = [
            (string) $company?->warehouse_receiver_prefix,
            ...($company?->warehouseReceiverPrefixAliases() ?? []),
        ];

        return collect([$stored, ...array_map(
            fn (string $prefix): string => static::normaliseReceiverPrefix($prefix).$suffix,
            $prefixes,
        )])->filter()->unique(fn (string $mark): string => strtoupper($mark))->values()->all();
    }

    public function matchesShippingMark(string $mark, ?Company $company = null): bool
    {
        $mark = trim($mark);

        return $mark !== '' && collect($this->acceptedShippingMarks($company))
            ->contains(fn (string $candidate): bool => strcasecmp($candidate, $mark) === 0);
    }

    /** The stable parenthesised identity, useful when searching a new prefix. */
    public static function shippingMarkSuffix(string $mark): ?string
    {
        return preg_match('/(\(.+\))$/u', trim($mark), $matches) === 1
            ? $matches[1]
            : null;
    }

    /** Extract the unique number from either a current or legacy mark. */
    public static function shippingMarkUniqueNumber(string $mark): ?string
    {
        return preg_match('/-(\d+)\)?$/u', trim($mark), $matches) === 1
            ? $matches[1]
            : null;
    }

    /**
     * Older importers may still store marks such as "AMA ACCRA-002". Project
     * those records into the same current structure without rewriting history.
     */
    private function shippingMarkIdentitySuffix(string $stored): string
    {
        $suffix = static::shippingMarkSuffix($stored);
        if ($suffix !== null) {
            return $suffix;
        }

        $legacyNumber = static::shippingMarkUniqueNumber($stored);
        if ($legacyNumber !== null) {
            $number = str_pad(ltrim($legacyNumber, '0') ?: '0', 3, '0', STR_PAD_LEFT);
            $legacyIdentity = (string) preg_replace('/-\d+$/u', '', $stored);
            $identity = static::markSegment($legacyIdentity, 'IMPORTER-GHANA', 51);

            return '('.$identity.'-'.$number.')';
        }

        return '('.static::firstNameSegment((string) $this->name)
            .'-'.static::markSegment((string) $this->location, 'GHANA', 30)
            .'-'.str_pad((string) $this->getKey(), 3, '0', STR_PAD_LEFT).')';
    }

    public function firstNameForMark(): string
    {
        return static::firstNameSegment((string) $this->name);
    }

    private static function normaliseReceiverPrefix(string $prefix): string
    {
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($prefix)));

        return substr($prefix ?: 'WH', 0, 10);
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

    /**
     * The customers a phone number may sign into the portal as.
     *
     * ONE definition of "whose phone is this", used by every portal screen:
     * the number is compared against both columns an importer may have been
     * recorded under, in each of the national formats people type it in, and
     * the company has to be trading. It lives here because the second caller
     * (the All packages list) would otherwise have grown a private copy of the
     * rule — and two copies of a rule is how an importer ends up signing in to
     * one screen and not another.
     */
    public function scopeForPortalPhone($query, string $phone)
    {
        $variants = GhanaPhone::variants($phone);
        if ($variants === []) {
            $variants = [preg_replace('/\D+/', '', $phone) ?: ''];
        }
        $variants = array_values(array_filter($variants, fn (string $v): bool => $v !== ''));

        return $query->withoutGlobalScopes()->with('company')
            ->where('is_active', true)
            ->whereHas('company', fn ($q) => $q->where('status', 'active'))
            ->where(function ($outer) use ($variants): void {
                foreach (['phone', 'whatsapp_number'] as $column) {
                    $outer->orWhere(function ($inner) use ($column, $variants): void {
                        foreach ($variants as $variant) {
                            $inner->orWhereRaw(
                                "REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', '') = ?",
                                [$variant]
                            );
                        }
                    });
                }
            });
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
