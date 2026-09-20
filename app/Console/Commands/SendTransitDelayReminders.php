<?php

namespace App\Console\Commands;

use App\Models\Package;
use App\Models\StatusHistory;
use App\Services\CustomerNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendTransitDelayReminders extends Command
{
    protected $signature = 'spanhaul:transit-reminders {--days=25 : Days after departure to send reminder} {--dry : Dry run, no messages sent}';
    protected $description = 'Auto-notify customers when package has been departed China for 25 days and is still in transit';

    public function handle(CustomerNotificationService $notifications): int
    {
        $days = (int) $this->option('days');
        $dry = (bool) $this->option('dry');
        $cutoff = now()->subDays($days);

        $this->info("Checking packages departed before {$cutoff->toDateString()} ({$days} days ago)...");

        // Packages currently departed or in_transit but departed history older than cutoff
        // We look at status_history for departed_china event
        $departedHistories = StatusHistory::where('new_status', 'departed_china')
            ->where('created_at', '<=', $cutoff)
            ->whereHas('package', function ($q) {
                $q->whereIn('current_status', ['departed_china', 'in_transit']);
            })
            ->with(['package.customer', 'package.company'])
            ->latest('created_at')
            ->get()
            ->unique('package_id');

        $count = 0;
        $sent = 0;

        foreach ($departedHistories as $history) {
            $package = $history->package;
            if (! $package) continue;
            if (! $package->customer) continue;
            if (! $package->customer->communication_consent) continue;

            // Avoid duplicate reminders: check if already sent transit_delay reminder for this departure event
            $alreadySent = $package->notifications()
                ->where('event_type', 'transit_delay_reminder')
                ->where('created_at', '>=', $history->created_at)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $count++;

            if ($dry) {
                $this->line("Would notify {$package->customer->name} for {$package->courier_tracking_number} departed {$history->created_at->format('Y-m-d')}");
                continue;
            }

            try {
                $sent += $notifications->sendTransitDelayReminder($package, $history->created_at);
            } catch (\Throwable $e) {
                $this->error("Failed for {$package->id}: {$e->getMessage()}");
                \Illuminate\Support\Facades\Log::warning('Transit reminder failed', ['package' => $package->id, 'error' => $e->getMessage()]);
            }
        }

        $this->info("Found {$count} packages needing reminder, sent {$sent} notification(s).");
        return self::SUCCESS;
    }
}
