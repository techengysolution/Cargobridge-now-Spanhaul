<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message in the thread on a problem report.
 *
 * The owner's words, 26 September 2026: *"Their problem reports get answered.
 * Today a report goes out and the importer never sees the reply; a short thread
 * with a status closes that loop."* This is that thread — the report itself
 * stays exactly as it was (one row per problem), and every message after it
 * lives here, in order, with who wrote it.
 */
class CustomerProblemReply extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'report_id', 'author_type', 'user_id', 'body'];

    public const AUTHOR_CUSTOMER = 'customer';

    public const AUTHOR_STAFF = 'staff';

    public function report(): BelongsTo
    {
        return $this->belongsTo(CustomerProblemReport::class, 'report_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromCustomer(): bool
    {
        return $this->author_type === self::AUTHOR_CUSTOMER;
    }
}
