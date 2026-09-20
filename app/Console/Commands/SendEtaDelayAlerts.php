<?php

namespace App\Console\Commands;

use App\Models\Package;
use App\Services\CustomerNotificationService;
use App\Services\EtaPredictionService;
use Illuminate\Console\Command;

class SendEtaDelayAlerts extends Command
{
    protected $signature = 'spanhaul:eta-alerts {--dry : Dry run}';
    protected $description = 'AI ETA prediction — alert customers when package is past predicted max arrival and still not arrived Ghana';

    public function handle(EtaPredictionService $etaService, CustomerNotificationService $notifications): int
    {
        $this->info('Checking for delayed packages via AI ETA prediction...');

        $packages = Package::whereIn('current_status', ['departed_china', 'in_transit'])
            ->whereNotNull('customer_id')
            ->with(['customer', 'company'])
            ->get();

        $checked = 0;
        $delayed = 0;
        $sent = 0;

        foreach ($packages as $package) {
            if (! $package->customer?->communication_consent) continue;

            $eta = $etaService->predictArrival($package);
            if (! $eta) continue;

            $checked++;

            if (! $eta['is_delayed']) continue;

            $delayed++;

            // Avoid duplicate alerts in last 7 days
            $alreadySent = $package->notifications()
                ->where('event_type', 'eta_delay_alert')
                ->where('created_at', '>=', now()->subDays(7))
                ->exists();

            if ($alreadySent) {
                continue;
            }

            if ($this->option('dry')) {
                $this->line("Would alert {$package->customer->name} for {$package->courier_tracking_number} — ETA was {$eta['avg_date']}, now {$eta['days_in_transit']} days in transit");
                continue;
            }

            try {
                $sent += $notifications->sendEtaDelayAlert($package, $eta);
            } catch (\Throwable $e) {
                $this->error("Failed for {$package->id}: {$e->getMessage()}");
            }
        }

        $this->info("Checked {$checked} in-transit packages, {$delayed} delayed, sent {$sent} alert(s).");
        return self::SUCCESS;
    }
}
