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

    protected $fillable = ['company_id', 'customer_code', 'name', 'phone', 'whatsapp_number', 'email', 'preferred_channels', 'communication_consent', 'consent_recorded_at', 'last_login_at', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['preferred_channels' => 'array', 'communication_consent' => 'boolean', 'consent_recorded_at' => 'datetime', 'last_login_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function packages(): HasMany { return $this->hasMany(Package::class); }
}
