<?php

/**
 * READ-ONLY: how long messages take to leave, measured from the live records.
 *
 *     php artisan tinker deploy/probes/notification-lag.php
 *
 * Prints the gap between a message being created and being sent, per channel,
 * and what is waiting right now. Nothing is written; no message is sent.
 *
 * Why it exists: production runs QUEUE_CONNECTION=database with no long-lived
 * worker, so every message used to wait for the scheduler's once-a-minute
 * `queue:work --stop-when-empty`. Measured on 2026-09-25 before the fix:
 * median 17s, worst case 60s. Messages now leave in the request that caused
 * them; this is how you check that it stayed true.
 */

use App\Models\Notification;
use Illuminate\Support\Facades\DB;

$days = 7;

foreach (['sms', 'whatsapp', 'email'] as $channel) {
    $rows = Notification::withoutGlobalScopes()
        ->where('channel', $channel)
        ->whereNotNull('sent_at')
        ->where('created_at', '>=', now()->subDays($days))
        ->get(['created_at', 'sent_at']);

    if ($rows->isEmpty()) {
        echo str_pad($channel, 10)."no messages sent in the last {$days} days\n";
        continue;
    }

    $lags = $rows->map(fn ($r) => (int) strtotime($r->sent_at) - (int) strtotime($r->created_at))->sort()->values();
    $median = $lags[intdiv($lags->count(), 2)];
    $over = $lags->filter(fn ($v) => $v > 5)->count();

    echo str_pad($channel, 10).$lags->count()." sent · fastest {$lags->first()}s · median {$median}s · slowest {$lags->last()}s";
    echo $over > 0 ? "  ({$over} took over 5s)\n" : "  (none over 5s)\n";
}

$waiting = Notification::withoutGlobalScopes()
    ->whereNull('sent_at')
    ->whereIn('channel', ['sms', 'whatsapp'])
    ->whereIn('delivery_status', ['queued', 'pending'])
    ->count();

echo "\nwaiting to go out right now: {$waiting}\n";
echo 'queued jobs: '.DB::table('jobs')->count().' · failed jobs: '.DB::table('failed_jobs')->count()."\n";

foreach (Notification::withoutGlobalScopes()->whereIn('channel', ['sms', 'whatsapp'])->latest('id')->limit(3)->get() as $n) {
    $lag = $n->sent_at ? ((int) strtotime($n->sent_at) - (int) strtotime($n->created_at)).'s' : 'never sent';
    echo sprintf("   #%d %-9s %-22s created %s  went out after %s\n",
        $n->id, $n->delivery_status, $n->event_type, $n->created_at, $lag);
}
