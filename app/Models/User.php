<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /**
     * One password policy for every account in the platform: owner-created staff,
     * company-created staff, and the administrator a shipping company is
     * onboarded with.
     *
     * Eight characters. A longer floor reads as safer and mostly is not: what it
     * produces in a warehouse is a password written on a slip of paper, which is
     * a worse risk than a short one typed from memory. Length is the floor, not
     * the whole rule — the sign-in screen is rate limited and locked out.
     */
    public const PASSWORD_RULES = ['required', 'string', 'min:8'];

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

    /** The books and the bills — a stakeholder of their own. */
    public function isFinance(): bool
    {
        return $this->role === 'finance';
    }
}
