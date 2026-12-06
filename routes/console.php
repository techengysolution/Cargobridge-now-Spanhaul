<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// DirectAdmin runs this scheduler every minute.
//
// Any uploaded-and-extracted update applies itself on the next tick, so once
// this cron exists there is no need to open the installer link by hand.
Schedule::command('spanhaul:apply-update')
    ->everyMinute()
    ->withoutOverlapping(5);

// Each run safely drains queued WhatsApp/email jobs and exits, so no
// permanent worker process is required.
Schedule::command('queue:work --stop-when-empty --tries=3 --timeout=30')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('spanhaul:loading-reminders')
    ->hourly()
    ->withoutOverlapping(10);

// Staff deadline, cutoff and exception alerts (loading cutoffs approaching or
// missed, stalled customs files, cargo dwelling past collection). In-app
// staff_alerts rows, deduplicated per rule/subject/user/day.
Schedule::command('spanhaul:deadline-alerts')
    ->hourlyAt(20)
    ->withoutOverlapping(10);

// Auto in-transit reminder: packages departed China 25 days ago still not arrived
Schedule::command('spanhaul:transit-reminders --days=25')
    ->dailyAt('09:00')
    ->withoutOverlapping(10);

// AI ETA delay alerts: past max arrival still not in Ghana
Schedule::command('spanhaul:eta-alerts')
    ->dailyAt('10:00')
    ->withoutOverlapping(10);

// Sales contact details are retained only while there is a current business need.
Schedule::command('model:prune --model="App\\Models\\SalesEnquiry"')
    ->daily()
    ->withoutOverlapping(10);

// Public portal reachability, queue age, notification failures, backup age and
// TLS expiry are measured together. Repeated alert emails are rate-limited by
// the owner-controlled cooldown.
Schedule::command('spanhaul:monitor')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Outbound integration webhooks (slice 4): deliver queued events to
// customer endpoints with retries. Every attempt is logged in
// webhook_deliveries; webhooks:test / webhooks:replay are the owner tools.
Schedule::command('webhooks:dispatch --limit=200')
    ->everyMinute()
    ->withoutOverlapping(10);
