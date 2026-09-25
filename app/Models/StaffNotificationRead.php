<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One staff member having seen one notification.
 *
 * A row here rather than a column on the notification, because the same event
 * is addressed to everyone in the company and each of them reads it at a
 * different time.
 */
class StaffNotificationRead extends Model
{
    public $timestamps = false;

    protected $fillable = ['staff_notification_id', 'user_id', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(StaffNotification::class, 'staff_notification_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
