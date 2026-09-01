<?php

namespace App\Console\Commands;

use App\Models\MonitorSetting;
use App\Services\SystemMonitor;
use Illuminate\Console\Command;

class MonitorSystemHealth extends Command
{
    protected $signature = 'spanhaul:monitor {--no-alert : Run checks without sending an alert email}';

    protected $description = 'Check portal HTTPS, queue, notifications, backups and TLS certificates';

    public function handle(SystemMonitor $monitor): int
    {
        $settings = MonitorSetting::current();
        if (! $settings->enabled) {
            $this->info('Automated monitoring is disabled in the owner portal.');

            return self::SUCCESS;
        }

        $run = $monitor->run(! $this->option('no-alert'));
        foreach ($run->checks as $check) {
            $this->line(($check['ok'] ? '[OK] ' : '[FAIL] ').$check['label'].': '.$check['detail']);
        }

        if ($run->alert_error) {
            $this->warn('Alert email was not sent: '.$run->alert_error);
        }

        return $run->failure_count > 0 ? self::FAILURE : self::SUCCESS;
    }
}
