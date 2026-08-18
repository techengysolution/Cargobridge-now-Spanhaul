<?php

namespace App\Console\Commands;

use App\Models\LoadingSchedule;
use App\Services\CustomerNotificationService;
use Illuminate\Console\Command;

class SendLoadingScheduleReminders extends Command
{
    protected $signature = 'cargobridge:loading-reminders';
    protected $description = 'Send one reminder approximately 24 hours before each cargo cutoff';

    public function handle(CustomerNotificationService $notifications): int
    {
        $generated = 0;
        LoadingSchedule::withoutGlobalScopes()->where('status', 'published')
            ->whereBetween('cargo_cutoff_at', [now()->addHours(23), now()->addHours(25)])
            ->each(function ($schedule) use ($notifications, &$generated): void {
                $generated += $notifications->publishLoadingSchedule($schedule, true);
            });
        $this->info("Generated {$generated} reminder notification(s).");
        return self::SUCCESS;
    }
}
