<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per /api/v1 request, written even when the request is rejected.
 * Plain timestamp table (created_at only): it is a log, not a record that
 * gets edited.
 */
class ApiAuditLogEntry extends Model
{
    /** @var string */
    protected $table = 'api_audit_log';

    /** @var string */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'credential_id', 'company_id', 'method', 'path', 'ip', 'user_agent', 'status', 'outcome', 'duration_ms', 'created_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    public function credential(): BelongsTo
    {
        return $this->belongsTo(ApiCredential::class, 'credential_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
