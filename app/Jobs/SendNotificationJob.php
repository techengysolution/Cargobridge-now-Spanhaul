<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\SmsGatewayService;
use App\Services\WhatsAppCloudService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendNotificationJob implements ShouldQueue
{
    use Queueable;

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
        if (! in_array($notification->channel, ['whatsapp', 'sms'], true)) {
            return;
        }

        $notification->increment('attempt_count');
        $messageId = $notification->channel === 'sms'
            ? $sms->sendNotification($notification->fresh())
            : $whatsApp->sendNotification($notification->fresh());
        $notification->update([
            'provider_reference' => $messageId,
            'delivery_status' => 'sent',
            'sent_at' => now(),
            'error_message' => null,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Notification::withoutGlobalScopes()->whereKey($this->notificationId)->update([
            'delivery_status' => 'failed',
            'error_message' => mb_substr($exception->getMessage(), 0, 2000),
        ]);
    }
}
