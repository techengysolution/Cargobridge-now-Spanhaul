<?php

namespace App\Services;

use App\Models\CustomsClearance;
use App\Models\LoadingSchedule;
use App\Models\StaffNotification;
use Illuminate\Database\Eloquent\Model;

/**
 * Deadline, cutoff and exception alerts for operator staff.
 *
 * The importer-facing reminder machinery (CustomerNotificationService) already
 * covers "your cargo cutoff is tomorrow". This service watches the operator's
 * own clock and lands events in the staff inbox (StaffNotificationService):
 * cutoffs approaching or missed on the China side, customs files stalled at
 * the port, and cargo waiting too long for collection.
 *
 * One row per event per day — the inbox is addressed to the company, read
 * state is personal, and an hourly sweep never double-logs the same watch.
 */
class DeadlineAlertService
{
    /** A customs file with no stage movement for this long is stalled. */
    private const CUSTOMS_STALL_DAYS = 3;

    /** Cargo ready for collection this long is dwelling. */
    private const COLLECTION_DWELL_DAYS = 5;

    public function __construct(
        private readonly StaffNotificationService $staff,
    ) {
    }

    /**
     * Run the alert rules. Returns [rule => event count].
     * With $dryRun the rules still evaluate, but nothing is written —
     * counts show how many inbox rows would be created.
     */
    public function sweep(?string $only = null, bool $dryRun = false): array
    {
        $rules = [
            'loading_cutoff_72h' => fn () => $this->loadingCutoffApproaching(72, 'warning', 'Loading cutoff in 3 days', $dryRun),
            'loading_cutoff_24h' => fn () => $this->loadingCutoffApproaching(24, 'critical', 'Loading cutoff tomorrow', $dryRun),
            'loading_cutoff_missed' => fn () => $this->loadingCutoffMissed($dryRun),
            'customs_stalled' => fn () => $this->customsStalled($dryRun),
            'collection_dwell' => fn () => $this->collectionDwell($dryRun),
        ];

        $results = [];
        foreach ($rules as $rule => $run) {
            if ($only !== null && $only !== $rule) {
                continue;
            }
            $results[$rule] = $run();
        }

        return $results;
    }

    /** Schedules whose cargo cutoff falls inside the next $hours window. */
    private function loadingCutoffApproaching(int $hours, string $severity, string $title, bool $dryRun): int
    {
        $logged = 0;
        LoadingSchedule::withoutGlobalScopes()
            ->where('status', 'published')
            ->whereBetween('cargo_cutoff_at', [now()->addHours($hours - 1), now()->addHours($hours + 1)])
            ->each(function (LoadingSchedule $schedule) use ($hours, $severity, $title, $dryRun, &$logged): void {
                $cutoff = $schedule->cargo_cutoff_at->timezone('Africa/Accra')->format('d M Y, H:i');
                $logged += $this->log(
                    "loading_cutoff_{$hours}h",
                    $title,
                    "Cargo cutoff for {$schedule->reference} ({$schedule->shipping_method}, "
                        ."{$schedule->origin} → {$schedule->destination}) is {$cutoff}.",
                    route('schedules.index'),
                    $schedule,
                    $severity,
                    $dryRun
                );
            });

        return $logged;
    }

    /** Published schedule whose cutoff has passed while loading is still ahead. */
    private function loadingCutoffMissed(bool $dryRun): int
    {
        $logged = 0;
        LoadingSchedule::withoutGlobalScopes()
            ->where('status', 'published')
            ->where('cargo_cutoff_at', '<', now()->subHour())
            ->where('loading_at', '>', now())
            ->each(function (LoadingSchedule $schedule) use ($dryRun, &$logged): void {
                $cutoff = $schedule->cargo_cutoff_at->timezone('Africa/Accra')->format('d M, H:i');
                $logged += $this->log(
                    'loading_cutoff_missed',
                    'Cargo cutoff missed',
                    "Cargo cutoff for {$schedule->reference} passed at {$cutoff} but loading is still ahead. "
                        .'Check what has not arrived before loading.',
                    route('schedules.index'),
                    $schedule,
                    'critical',
                    $dryRun
                );
            });

        return $logged;
    }

    /** Clearance files with no stage movement for CUSTOMS_STALL_DAYS. */
    private function customsStalled(bool $dryRun): int
    {
        $logged = 0;
        CustomsClearance::withoutGlobalScopes()
            ->whereNotIn('stage', ['released', 'ready_for_collection'])
            ->where('created_at', '<', now()->subDays(self::CUSTOMS_STALL_DAYS))
            ->whereDoesntHave('events', function ($query): void {
                $query->where('created_at', '>=', now()->subDays(self::CUSTOMS_STALL_DAYS));
            })
            ->each(function (CustomsClearance $clearance) use ($dryRun, &$logged): void {
                $logged += $this->log(
                    'customs_stalled',
                    'Customs clearance stalled',
                    "BOE {$clearance->boe_number} has not moved from stage '{$clearance->stage}' in "
                        .self::CUSTOMS_STALL_DAYS.' days. Advance it or record why it is waiting.',
                    route('clearance.index'),
                    $clearance,
                    'warning',
                    $dryRun
                );
            });

        return $logged;
    }

    /** Cargo ready for collection but still sitting after COLLECTION_DWELL_DAYS. */
    private function collectionDwell(bool $dryRun): int
    {
        $logged = 0;
        CustomsClearance::withoutGlobalScopes()
            ->whereNotNull('ready_for_collection_at')
            ->where('ready_for_collection_at', '<', now()->subDays(self::COLLECTION_DWELL_DAYS))
            ->each(function (CustomsClearance $clearance) use ($dryRun, &$logged): void {
                $ready = $clearance->ready_for_collection_at->timezone('Africa/Accra')->format('d M');
                $logged += $this->log(
                    'collection_dwell',
                    'Cargo waiting for collection',
                    "BOE {$clearance->boe_number} has been ready for collection since {$ready}. "
                        .self::COLLECTION_DWELL_DAYS.' days at the counter — follow up with the importer.',
                    route('clearance.index'),
                    $clearance,
                    'critical',
                    $dryRun
                );
            });

        return $logged;
    }

    /**
     * One inbox row per event per day (the company is the audience; read state
     * is personal). Returns 1 when a row is created (or would be in a dry run).
     */
    private function log(string $eventType, string $title, string $body, string $link, Model $subject, string $severity, bool $dryRun): int
    {
        $already = StaffNotification::query()
            ->where('event_type', $eventType)
            ->where('subject_type', $subject::class)
            ->where('subject_id', $subject->getKey())
            ->whereDate('created_at', today())
            ->exists();

        if ($already || $dryRun) {
            return $already ? 0 : 1;
        }

        $this->staff->record($eventType, $title, $body, $link, $subject, $severity);

        return 1;
    }
}
