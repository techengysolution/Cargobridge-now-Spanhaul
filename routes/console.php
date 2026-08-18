<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// DirectAdmin runs this scheduler every minute. Each run safely drains queued
// WhatsApp/email jobs and exits, so no permanent worker process is required.
Schedule::command('queue:work --stop-when-empty --tries=3 --timeout=30')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('cargobridge:loading-reminders')
    ->hourly()
    ->withoutOverlapping(10);
