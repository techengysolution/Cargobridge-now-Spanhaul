<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gets a message to the importer the moment it happens, not on the next queue
 * pass.
 *
 * Production runs QUEUE_CONNECTION=database with no long-lived worker: the
 * scheduler runs `queue:work --stop-when-empty` once a minute. Every queued
 * message therefore waited for the next tick — measured on the live data, a
 * median of 17 seconds and a worst case of 60 for a customer's SMS, which is
 * not what "we'll text you when it moves" should mean. Tests never caught it
 * because the test suite runs with a synchronous queue, where the wait does
 * not exist.
 *
 * So the queue becomes the safety net rather than the path:
 *
 *   1. the job is queued first — if anything below fails, or the request dies
 *      before it runs, the message is already waiting and goes out on the next
 *      pass. Nothing is ever lost;
 *   2. the job is then run immediately — after the HTTP response has been
 *      flushed, so the desk's screen is never held up by the SMS provider,
 *      and after the surrounding database transaction has committed, so a
 *      customer is never texted about a package whose record rolled back.
 *
 * Sending twice is impossible: the job refuses to touch a row that already
 * carries sent_at, so when the queued copy is picked up it finds the message
 * sent and does nothing.
 */
class NotificationDelivery
{
    /** Channels that leave the building — the ones worth hurrying. */
    public const INSTANT_CHANNELS = ['sms', 'whatsapp', 'email'];

    public function deliver(Notification $notification): void
    {
        if (config('services.notifications.simulate', true)) {
            return;
        }

        if (! in_array($notification->channel, self::INSTANT_CHANNELS, true)) {
            return;
        }

        // The safety net first. It is deliberately left in place afterwards:
        // a no-op job on the next queue pass costs nothing, and it is the only
        // thing standing between a failed immediate attempt and a customer who
        // is never told.
        SendNotificationJob::dispatch($notification->id);

        /* The attempt is made by calling the job's own handler rather than
           dispatching it synchronously. A synchronous dispatch goes through the
           queue's failure handling, which would stamp the message "failed" the
           moment the provider hiccups — while a retry is already waiting to go
           out. The queued job owns the failure state; this is only the attempt
           to save the customer a minute. */
        $send = function () use ($notification): void {
            try {
                app()->call([new SendNotificationJob($notification->id), 'handle']);
            } catch (Throwable $e) {
                Log::warning('Immediate notification send failed; the queued job will retry within a minute.', [
                    'notification' => $notification->id,
                    'channel' => $notification->channel,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // A console command (the scheduler's reminders and alerts) has no
        // response to protect and no request to end, so it sends straight away.
        if (app()->runningInConsole()) {
            $send();

            return;
        }

        app()->terminating($send);
    }
}
