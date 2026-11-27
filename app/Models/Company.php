<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Company extends Model
{
    use HasFactory;

    protected $attributes = [
        'has_separate_sea_warehouse' => true,
    ];

    protected $fillable = ['name', 'slug', 'contact_name', 'contact_email', 'contact_phone', 'logo_path', 'brand_color', 'logo_data', 'support_email', 'support_phone', 'momo_number', 'momo_account_name', 'importer_bill_show_sms', 'importer_bill_show_platform_fee', 'ghana_office_address', 'china_warehouse_address', 'warehouse_receiver_prefix', 'cargo_detail_stage', 'billing_style', 'usd_rate_per_cbm', 'ghs_per_usd', 'china_warehouse_contact', 'china_warehouse_receiver', 'china_warehouse_region', 'china_warehouse_zip', 'has_separate_sea_warehouse', 'china_sea_warehouse_address', 'china_sea_warehouse_contact', 'china_sea_warehouse_receiver', 'china_sea_warehouse_region', 'china_sea_warehouse_zip', 'timezone', 'status', 'plan', 'staff_limit', 'activated_at', 'suspended_at', 'settings', 'paystack_subaccount_code', 'paystack_business_name', 'paystack_bank_code', 'paystack_bank_name', 'paystack_account_name', 'paystack_account_last4', 'paystack_connection_status', 'paystack_mode', 'paystack_connected_at'];

    protected function casts(): array
    {
        return ['has_separate_sea_warehouse' => 'boolean', 'settings' => 'array', 'cargo_detail_stage' => 'string', 'billing_style' => 'string', 'usd_rate_per_cbm' => 'decimal:2', 'ghs_per_usd' => 'decimal:4', 'activated_at' => 'datetime', 'suspended_at' => 'datetime', 'paystack_connected_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if (blank($company->warehouse_receiver_prefix)) {
                $company->warehouse_receiver_prefix = static::defaultWarehousePrefix((string) $company->name);
            }
        });
    }

    /** How a company may price its importers. */
    public const BILLING_STYLES = ['cedis', 'usd'];

    /** True when this company quotes per CBM in dollars and converts to cedis. */
    public function billsInDollars(): bool
    {
        return ($this->billing_style ?: 'cedis') === 'usd';
    }

    /** The stages a company may choose for recording cargo details. */
    public const CARGO_DETAIL_STAGES = ['china', 'ghana', 'both'];

    /** True when this company's team records weight and dimensions in China. */
    public function recordsDetailsInChina(): bool
    {
        return in_array($this->cargo_detail_stage ?: 'china', ['china', 'both'], true);
    }

    /** True when details are expected on arrival in Ghana instead. */
    public function recordsDetailsInGhana(): bool
    {
        return in_array($this->cargo_detail_stage, ['ghana', 'both'], true);
    }

    public static function defaultWarehousePrefix(string $name): string
    {
        $words = preg_split('/\s+/', trim(Str::ascii($name))) ?: [];
        $prefix = collect($words)
            ->filter(fn (string $word) => preg_match('/[A-Za-z0-9]/', $word) === 1)
            ->map(fn (string $word) => strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', $word), 0, 1)))
            ->implode('');

        return substr($prefix ?: 'WH', 0, 10);
    }

    /** @return array<int, string> */
    public function warehouseReceiverPrefixAliases(): array
    {
        $aliases = (array) data_get($this->settings, 'warehouse_receiver_prefix_aliases', []);

        return collect($aliases)
            ->map(fn (mixed $prefix): string => strtoupper(trim((string) $prefix)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function hasSeparateSeaWarehouse(): bool
    {
        return (bool) $this->has_separate_sea_warehouse
            && trim((string) $this->china_sea_warehouse_address) !== '';
    }

    public function chinaAddressForMethod(?string $method = 'air'): string
    {
        if ($method === 'sea' && $this->hasSeparateSeaWarehouse()) {
            return trim((string) $this->china_sea_warehouse_address);
        }

        return trim((string) $this->china_warehouse_address);
    }

    public function chinaContactForMethod(?string $method = 'air'): ?string
    {
        if ($method === 'sea' && $this->hasSeparateSeaWarehouse()) {
            return filled($this->china_sea_warehouse_contact)
                ? $this->china_sea_warehouse_contact
                : $this->china_warehouse_contact;
        }

        return $this->china_warehouse_contact;
    }

    public function chinaReceiverForMethod(?string $method = 'air'): string
    {
        if ($method === 'sea' && $this->hasSeparateSeaWarehouse()) {
            return trim((string) (filled($this->china_sea_warehouse_receiver)
                ? $this->china_sea_warehouse_receiver
                : $this->china_warehouse_receiver));
        }

        return trim((string) $this->china_warehouse_receiver);
    }

    public function chinaRegionForMethod(?string $method = 'air'): string
    {
        if ($method === 'sea' && $this->hasSeparateSeaWarehouse()) {
            return trim((string) $this->china_sea_warehouse_region);
        }

        return trim((string) $this->china_warehouse_region);
    }

    public function chinaZipForMethod(?string $method = 'air'): string
    {
        if ($method === 'sea' && $this->hasSeparateSeaWarehouse()) {
            return trim((string) $this->china_sea_warehouse_zip);
        }

        return trim((string) $this->china_warehouse_zip);
    }

    public function hasStructuredWarehouseFields(?string $method = 'air'): bool
    {
        return $this->chinaReceiverForMethod($method) !== ''
            || $this->chinaRegionForMethod($method) !== ''
            || $this->chinaZipForMethod($method) !== '';
    }

    /**
     * Individual 1688 / Taobao fields tailored with this importer's mark.
     *
     * @return array{region: string, address: string, address_with_mark: string, receiver: string, receiver_with_mark: string, mark: string, contact: string, zip: string, structured: bool}
     */
    public function personalizedWarehouseFields(Customer $customer, string $method = 'air'): array
    {
        $mark = $customer->currentShippingMark($this);
        $region = $this->chinaRegionForMethod($method);
        $address = $this->chinaAddressForMethod($method);
        $receiver = $this->chinaReceiverForMethod($method);
        $contact = trim((string) ($this->chinaContactForMethod($method) ?? ''));
        $zip = $this->chinaZipForMethod($method);

        if ($address !== '' && preg_match('/FIRST\s+NAME\s+AND\s+LOCATION|\{(?:SHIPPING_MARK|FIRST_NAME|LOCATION)\}/i', $address)) {
            $rendered = preg_replace('/[A-Z0-9]{2,10}\s*\(\s*FIRST\s+NAME\s+AND\s+LOCATION\s*\)/i', $mark, $address);
            $address = trim((string) str_ireplace(
                ['{SHIPPING_MARK}', '{FIRST_NAME}', '{LOCATION}'],
                [$mark, $customer->firstNameForMark(), strtoupper((string) $customer->location)],
                (string) $rendered,
            ));
        }

        $addressWithMark = $address !== ''
            ? ($mark !== '' && ! str_contains($address, $mark) ? "{$address} ({$mark})" : $address)
            : $mark;
        $receiverWithMark = $receiver !== ''
            ? ($mark !== '' ? "{$receiver} ({$mark})" : $receiver)
            : $mark;

        return [
            'region' => $region,
            'address' => $address,
            'address_with_mark' => $addressWithMark,
            'receiver' => $receiver,
            'receiver_with_mark' => $receiverWithMark,
            'mark' => $mark,
            'contact' => $contact,
            'zip' => $zip,
            'structured' => $this->hasStructuredWarehouseFields($method),
        ];
    }

    /** Build the exact warehouse block this importer sees and copies. */
    public function personalizedWarehouseAddress(Customer $customer, string $method = 'air'): string
    {
        $mark = $customer->currentShippingMark($this);
        $address = $this->chinaAddressForMethod($method);
        $contact = $this->chinaContactForMethod($method);

        // Continue to support companies that previously pasted an example
        // containing DCL(FIRST NAME AND LOCATION) into the one address field.
        if ($address === '') {
            return '';
        }

        if (preg_match('/FIRST\s+NAME\s+AND\s+LOCATION|\{(?:SHIPPING_MARK|FIRST_NAME|LOCATION)\}/i', $address)) {
            $rendered = preg_replace('/[A-Z0-9]{2,10}\s*\(\s*FIRST\s+NAME\s+AND\s+LOCATION\s*\)/i', $mark, $address);
            $rendered = str_ireplace(
                ['{SHIPPING_MARK}', '{FIRST_NAME}', '{LOCATION}'],
                [$mark, $customer->firstNameForMark(), strtoupper((string) $customer->location)],
                (string) $rendered,
            );

            return trim($rendered);
        }

        $fields = $this->personalizedWarehouseFields($customer, $method);
        if (! $fields['structured']) {
            return trim(implode("\n", array_filter([
                "Mark: {$mark}",
                'Contact: '.($contact ?: 'Not provided — contact the shipping company'),
                "Address: {$address}",
                $mark !== '' ? "\n{$mark}" : null,
            ])));
        }

        return trim(implode("\n", array_filter([
            $fields['region'] !== '' ? "Region: {$fields['region']}" : null,
            "Address: {$fields['address_with_mark']}",
            "Receiver: {$fields['receiver_with_mark']}",
            'Phone: '.($fields['contact'] !== '' ? $fields['contact'] : 'Not provided — contact the shipping company'),
            $fields['zip'] !== '' ? "Zip Code: {$fields['zip']}" : null,
        ])));
    }

    /**
     * Structured Air / Sea warehouse blocks for the importer portal and supplier card.
     *
     * @return array<int, array<string, mixed>>
     */
    public function personalizedWarehouseAddresses(Customer $customer): array
    {
        $buildEntry = function (string $method, string $label) use ($customer): ?array {
            $block = $this->personalizedWarehouseAddress($customer, $method === 'sea' ? 'sea' : 'air');
            if ($block === '') {
                return null;
            }
            $fields = $this->personalizedWarehouseFields($customer, $method === 'sea' ? 'sea' : 'air');

            return [
                'method' => $method,
                'label' => $label,
                'region' => $fields['region'],
                'address' => $fields['address'],
                'address_with_mark' => $fields['address_with_mark'],
                'receiver' => $fields['receiver'],
                'receiver_with_mark' => $fields['receiver_with_mark'],
                'mark' => $fields['mark'],
                'contact' => $fields['contact'] !== '' ? $fields['contact'] : null,
                'zip' => $fields['zip'],
                'structured' => $fields['structured'],
                'block' => $block,
            ];
        };

        if (! $this->hasSeparateSeaWarehouse()) {
            $entry = $buildEntry('both', 'China warehouse (Air & Sea)');

            return $entry !== null ? [$entry] : [];
        }

        return array_values(array_filter([
            $buildEntry('air', 'Air cargo warehouse (China)'),
            $buildEntry('sea', 'Sea cargo warehouse (China)'),
        ]));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function loadingSchedules(): HasMany
    {
        return $this->hasMany(LoadingSchedule::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ShipmentBatch::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(CompanySubscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<ApiCredential> */
    public function credentials(): HasMany
    {
        return $this->hasMany(ApiCredential::class);
    }

    public function importerPayments(): HasMany
    {
        return $this->hasMany(ImporterPayment::class);
    }

    public function usageStatements(): HasMany
    {
        return $this->hasMany(UsageStatement::class);
    }

    public function creditTopups(): HasMany
    {
        return $this->hasMany(CreditTopup::class);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /** Per-share, 24-hour importer invite links this company has generated. */
    public function customerInvites(): HasMany
    {
        return $this->hasMany(CustomerInvite::class);
    }
}
