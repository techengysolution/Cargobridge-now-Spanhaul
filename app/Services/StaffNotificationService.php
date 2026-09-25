<?php

namespace App\Services;

use App\Models\StaffNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Puts an event in the company's staff inbox.
 *
 * One row per event, read state per person: "customs released your consignment"
 * is addressed to the company, not to thirty individual mailboxes. Staff see
 * these in their own portal; this never sends anything to a handset.
 */
class StaffNotificationService
{
    public function record(
        string $eventType,
        string $title,
        ?string $body = null,
        ?string $link = null,
        ?Model $subject = null,
        string $severity = 'info',
    ): StaffNotification {
        $companyId = $subject?->company_id
            ?? Auth::user()?->company_id;

        abort_unless($companyId, 500, 'A staff notification needs a company.');

        return StaffNotification::create([
            'company_id' => $companyId,
            'event_type' => $eventType,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'severity' => $severity,
            'created_at' => now(),
        ]);
    }

    /** How many this person has not opened yet — for the badge in the top bar. */
    public function unreadCountFor(int $userId): int
    {
        return StaffNotification::query()->unreadBy($userId)->count();
    }
}
