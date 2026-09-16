<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** One password policy for every owner-created and company-created staff account. */
    public const PASSWORD_RULES = ['required', 'string', 'min:12'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['company_id', 'name', 'email', 'phone', 'role', 'is_active', 'preferred_locale', 'password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isPlatformOwner(): bool
    {
        return $this->role === 'system_admin';
    }

    public function isCompanyAdmin(): bool
    {
        return $this->role === 'company_admin';
    }

    public function isChinaWarehouseStaff(): bool
    {
        return $this->role === 'china_warehouse';
    }

    public function isGhanaOperationsStaff(): bool
    {
        return $this->role === 'ghana_operations';
    }
}
