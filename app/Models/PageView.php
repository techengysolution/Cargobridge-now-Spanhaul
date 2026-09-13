<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daily aggregate page view for the public hosts. Intentionally carries no
 * IP addresses, user agents or any per-visitor identifier — it answers
 * "which pages and campaigns brought people" and nothing else.
 */
class PageView extends Model
{
    protected $fillable = [
        'viewed_on', 'path', 'referrer_host',
        'utm_source', 'utm_medium', 'utm_campaign',
        'dedupe_hash', 'views',
    ];

    // viewed_on stays a plain string on purpose: casting it to a date makes
    // Eloquent write "Y-m-d 00:00:00" while lookups ask for "Y-m-d", and
    // day-aggregate deduplication silently breaks on date-affinity engines.
    protected function casts(): array
    {
        return [
            'views' => 'integer',
        ];
    }
}
