<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'contact_name', 'contact_email', 'contact_phone', 'logo_path', 'brand_color', 'logo_data', 'support_email', 'support_phone', 'ghana_office_address', 'china_warehouse_address', 'timezone', 'status', 'plan', 'staff_limit', 'activated_at', 'suspended_at', 'settings', 'paystack_subaccount_code', 'paystack_business_name', 'paystack_bank_code', 'paystack_bank_name', 'paystack_account_name', 'paystack_account_last4', 'paystack_connection_status', 'paystack_mode', 'paystack_connected_at'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'activated_at' => 'datetime', 'suspended_at' => 'datetime', 'paystack_connected_at' => 'datetime'];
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

    public function importerPayments(): HasMany
    {
        return $this->hasMany(ImporterPayment::class);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
