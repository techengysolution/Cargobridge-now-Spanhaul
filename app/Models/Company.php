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

    protected $fillable = ['name', 'slug', 'contact_name', 'contact_email', 'contact_phone', 'logo_path', 'brand_color', 'logo_data', 'support_email', 'support_phone', 'momo_number', 'momo_account_name', 'importer_bill_show_sms', 'importer_bill_show_platform_fee', 'ghana_office_address', 'china_warehouse_address', 'warehouse_receiver_prefix', 'cargo_detail_stage', 'billing_style', 'usd_rate_per_cbm', 'ghs_per_usd', 'china_warehouse_contact', 'has_separate_sea_warehouse', 'china_sea_warehouse_address', 'china_sea_warehouse_contact', 'timezone', 'status', 'plan', 'staff_limit', 'activated_at', 'suspended_at', 'settings', 'paystack_subaccount_code', 'paystack_business_name', 'paystack_bank_code', 'paystack_bank_name', 'paystack_account_name', 'paystack_account_last4', 'paystack_connection_status', 'paystack_mode', 'paystack_connected_at'];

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

        return trim(implode("\n", array_filter([
            "Mark: {$mark}",
            'Contact: '.($contact ?: 'Not provided — contact the shipping company'),
            "Address: {$address}",
            $mark !== '' ? "\n{$mark}" : null,
        ])));
    }

    /**
     * Structured Air / Sea warehouse blocks for the importer portal and supplier card.
     *
     * @return array<int, array{method: string, label: string, address: string, contact: ?string, block: string}>
     */
    public function personalizedWarehouseAddresses(Customer $customer): array
    {
        $airAddress = $this->chinaAddressForMethod('air');
        $airBlock = $this->personalizedWarehouseAddress($customer, 'air');

        if (! $this->hasSeparateSeaWarehouse()) {
            if ($airBlock === '') {
                return [];
            }

            return [[
                'method' => 'both',
                'label' => 'China warehouse (Air & Sea)',
                'address' => $airAddress,
                'contact' => $this->chinaContactForMethod('air'),
                'block' => $airBlock,
            ]];
        }

        $blocks = [];
        if ($airBlock !== '') {
            $blocks[] = [
                'method' => 'air',
                'label' => 'Air cargo warehouse (China)',
                'address' => $airAddress,
                'contact' => $this->chinaContactForMethod('air'),
                'block' => $airBlock,
            ];
        }

        $seaBlock = $this->personalizedWarehouseAddress($customer, 'sea');
        if ($seaBlock !== '') {
            $blocks[] = [
                'method' => 'sea',
                'label' => 'Sea cargo warehouse (China)',
                'address' => $this->chinaAddressForMethod('sea'),
                'contact' => $this->chinaContactForMethod('sea'),
                'block' => $seaBlock,
            ];
        }

        return $blocks;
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
