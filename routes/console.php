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
Schedule::command('cargobridge:apply-update')
    ->everyMinute()
    ->withoutOverlapping(5);

// Each run safely drains queued WhatsApp/email jobs and exits, so no
// permanent worker process is required.
Schedule::command('queue:work --stop-when-empty --tries=3 --timeout=30')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('cargobridge:loading-reminders')
    ->hourly()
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
