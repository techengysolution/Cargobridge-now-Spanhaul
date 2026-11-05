<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A per-share, time-limited importer invite link.
 *
 * A company generates one of these each time they want to invite a customer
 * (or share into a group). It is bound to that company, carries an unguessable
 * token, and is valid for 24 hours from creation. Opening the link never stops
 * working for the whole company forever; instead the company simply generates a
 * fresh one, which is what keeps an invite you post into a public group from
 * becoming a permanent open door.
 */
class CustomerInvite extends Model
{
    use BelongsToCompany;

    use HasFactory;

    /** How long a freshly generated invite stays valid. */
    public const LIFETIME_HOURS = 24;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'uses_count' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The staff member who generated this share. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isExpired();
    }

    /** Record that this invite was used to onboard or link an importer. */
    public function touchLastUsed(): void
    {
        $this->increment('uses_count');
        $this->update(['last_used_at' => now()]);
    }

    /** Remaining time as a short human label, e.g. "11h left". */
    public function remainingLabel(): string
    {
        $minutes = max(0, now()->diffInMinutes($this->expires_at));

        if ($minutes <= 0) {
            return 'expired';
        }

        if ($minutes >= 60) {
            return sprintf('%dh left', intdiv($minutes, 60));
        }

        return sprintf('%dm left', $minutes);
    }

    /**
     * Create a fresh invite for a company: a new unguessable token valid for 24h.
     */
    public static function issue(Company $company, ?User $creator = null): self
    {
        return static::create([
            'company_id' => $company->id,
            'created_by' => $creator?->id,
            'token' => Str::random(48),
            'expires_at' => now()->addHours(self::LIFETIME_HOURS),
            'uses_count' => 0,
        ]);
    }
}
