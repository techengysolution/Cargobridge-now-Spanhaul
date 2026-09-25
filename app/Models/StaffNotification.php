<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something that happened, for the company's own staff to see in their portal.
 *
 * Distinct from App\Models\Notification, which is the outbound log of messages
 * sent to an importer. This is an internal record: one row per event, with
 * read state per staff member.
 */
class StaffNotification extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = [
        'company_id', 'event_type', 'title', 'body', 'link',
        'subject_type', 'subject_id', 'severity', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function reads(): HasMany
    {
        return $this->hasMany(StaffNotificationRead::class);
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Unread for one staff member, without counting rows in PHP. */
    public function scopeUnreadBy($query, int $userId)
    {
        return $query->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId));
    }
}
