<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One customer system's login to /api/v1. The plain token is shown once
 * at creation time and only its SHA-256 hash is kept in the database, so
 * a database leak is not an API-key leak. Tenancy lives on the credential:
 * every API call is bound to the credential's company and can see nothing
 * outside it, no matter what references the caller sends.
 */
class ApiCredential extends Model
{
    use BelongsToCompany;

    /** @var list<string> */
    protected $fillable = ['company_id', 'name', 'token_hash', 'scopes', 'is_active', 'last_used_at', 'webhook_url', 'webhook_secret'];

    /** @var array<string, string> */
    protected $casts = [
        'scopes' => 'array',
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    /**
     * The scopes that exist as of API v1: the four read scopes, plus the
     * limited write surface (slice 9) — registering and correcting expected
     * cargo, never status. The owner portal offers exactly these when
     * issuing a credential; a new surface adds its scope here before it
     * adds a route.
     *
     * @var list<string>
     */
    public const SCOPES = ['read:packages', 'read:statuses', 'read:batches', 'read:invoices', 'write:packages'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<ApiAuditLogEntry> */
    public function auditEntries(): HasMany
    {
        return $this->hasMany(ApiAuditLogEntry::class, 'credential_id');
    }

    /**
     * Create a credential and return [model, plain-token]. The plain token
     * is the only time it exists outside the caller's hands.
     *
     * @param  list<string>  $scopes
     * @return array{0: ApiCredential, 1: string}
     */
    public static function issue(Company $company, string $name, array $scopes): array
    {
        $plain = 'sh_live_'.bin2hex(random_bytes(24));

        $credential = static::create([
            'company_id' => $company->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'scopes' => $scopes,
        ]);

        return [$credential, $plain];
    }

    /**
     * Find the credential for a presented plain token.
     *
     * @return ($token is non-empty-string ? (ApiCredential|null) : null)
     */
    public static function byToken(?string $token): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        return static::with('company')
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /** @return HasOne<WebhookDelivery> */
    public function latestDelivery(): HasOne
    {
        return $this->hasOne(WebhookDelivery::class, 'credential_id')->latestOfMany();
    }
}
