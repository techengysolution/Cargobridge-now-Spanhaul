<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Records owner actions in the control panel.
 *
 * Deliberately fire-and-forget: a logging failure must never break the action
 * being logged, so callers never need to handle an exception from here.
 */
class ActivityLogger
{
    public function record(
        string $action,
        ?Model $subject = null,
        ?string $description = null,
        array $context = [],
        ?int $companyId = null,
    ): void {
        try {
            ActivityLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject?->getKey(),
                'company_id' => $companyId ?? ($subject?->company_id ?? ($subject instanceof \App\Models\Company ? $subject->getKey() : null)),
                'description' => $description,
                'context' => $context ?: null,
            ]);
        } catch (\Throwable) {
            // Logging is a convenience, not a dependency. Swallow and continue.
        }
    }
}
