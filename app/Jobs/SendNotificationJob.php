<?php

namespace App\Jobs;

use App\Mail\CustomerUpdate;
use App\Models\Notification;
use App\Services\SmsGatewayService;
use App\Services\WhatsAppCloudService;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Exceptions\SmsPausedException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendNotificationJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(public int $notificationId) {}

    public function handle(WhatsAppCloudService $whatsApp, SmsGatewayService $sms): void
    {
        $notification = Notification::withoutGlobalScopes()->find($this->notificationId);
        // Only a message that has actually gone out may be skipped. 'read' is
        // NOT that: it means the importer opened their portal, which says
        // nothing about whether the text was sent. Treating a portal read as
        // "already sent" silently dropped queued SMS for anyone who looked at
        // the app while the job was still in the queue — an SMS that was never
        // sent, recorded as read.
        if (! $notification || $notification->sent_at !== null
            || in_array($notification->delivery_status, ['sent', 'delivered'], true)) {
            return;
        }
        // Email was the third channel an importer could choose and the only one
        // with nothing behind it: the channel was offered, the row was written,
        // and the job returned without sending anything. It sends now.
        if (! in_array($notification->channel, ['whatsapp', 'sms', 'email'], true)) {
            return;
        }

        $notification->increment('attempt_count');

        try {
        $messageId = match ($notification->channel) {
            'sms' => $sms->sendNotification($notification->fresh()),
            'email' => $this->sendEmail($notification->fresh()),
            default => $whatsApp->sendNotification($notification->fresh()),
        };
        } catch (SmsPausedException $e) {
            // No credit: a retry cannot succeed and would only hit the gateway again.
            $notification->update(['delivery_status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 2000)]);
            $this->fail($e);

            return;
        }
        $notification->update([
            'provider_reference' => $messageId,
            'delivery_status' => 'sent',
            'sent_at' => now(),
            'error_message' => null,
        ]);
    }

    /**
     * Email goes out through the configured mailer (sendmail on the live box).
     * A failure throws like any other channel, so the row is marked failed and
     * can be retried from the message log rather than disappearing.
     */
    private function sendEmail(Notification $notification): string
    {
        if (blank($notification->recipient)) {
            throw new \RuntimeException('That importer has no email address on file.');
        }

        Mail::to($notification->recipient)->send(new CustomerUpdate($notification));

        return 'email:'.Str::uuid()->toString();
    }

    public function failed(Throwable $exception): void
    {
        Notification::withoutGlobalScopes()->whereKey($this->notificationId)->update([
            'delivery_status' => 'failed',
            'error_message' => mb_substr($exception->getMessage(), 0, 2000),
        ]);
    }
}
