<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One reading of the SMS account's balance.
 *
 * Rows are only ever appended — a balance snapshot is a fact about a moment and
 * is never corrected afterwards, because a wrong reading is itself worth seeing.
 */
class SmsGatewayBalance extends Model
{
    protected $fillable = [
        'balance', 'source', 'account', 'reference', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'recorded_at' => 'datetime',
        ];
    }

    /** Append a reading. */
    public static function record(float $balance, string $source, ?string $account = null, ?string $reference = null): self
    {
        return self::create([
            'balance' => round($balance, 2),
            'source' => $source,
            'account' => $account,
            'reference' => $reference,
            'recorded_at' => now(),
        ]);
    }

    /** The newest reading, or null when the balance has never been read. */
    public static function mostRecent(): ?self
    {
        return self::query()->latest('recorded_at')->latest('id')->first();
    }
}
