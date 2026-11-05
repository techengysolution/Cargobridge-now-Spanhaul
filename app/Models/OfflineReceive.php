<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision the server made about one offline capture.
 *
 * Written only for outcomes that changed the books (applied) or that need the
 * clerk's decision (conflict, unknown) — never for a capture the phone must
 * fix, so a corrected capture can be re-sent under its own identifier.
 */
class OfflineReceive extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'user_id',
        'client_id',
        'kind',
        'package_id',
        'result',
        'reason',
        'captured_at',
        'applied_at',
    ];

    protected $casts = [
        'captured_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
