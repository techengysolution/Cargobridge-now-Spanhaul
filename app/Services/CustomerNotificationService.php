<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\LoadingSchedule;
use App\Models\Notification;
use App\Models\ShipmentBatch;
use Illuminate\Support\Collection;

class CustomerNotificationService
{
    public function sendBatchStatus(ShipmentBatch $batch, Collection $packages): int
    {
        $sent = 0;
        $packages->whereNotNull('customer_id')->groupBy('customer_id')->each(function (Collection $items) use ($batch, &$sent): void {
            $customer = $items->first()->customer;
            if (! $customer?->communication_consent) { return; }
            $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
            $numbers = $tracking->take(12)->implode(', ');
            if ($tracking->count() > 12) { $numbers .= ' and '.($tracking->count() - 12).' more'; }
            $status = str_replace('_', ' ', $batch->status);
            $message = "Hello {$customer->name}, shipment {$batch->reference} is now {$status}. Your affected tracking numbers: {$numbers}. Route: {$batch->origin} to {$batch->destination}.";
            $sent += $this->createNotifications($customer, $message, 'batch_status_update', [
                'shipment_batch_id' => $batch->id,
                'idempotency_scope' => "batch:{$batch->id}:{$batch->status}",
            ]);
        });
        return $sent;
    }

    public function publishLoadingSchedule(LoadingSchedule $schedule, bool $reminder = false): int
    {
        $sent = 0;
        Customer::withoutGlobalScopes()->where('company_id', $schedule->company_id)
            ->where('is_active', true)->where('communication_consent', true)
            ->chunkById(200, function ($customers) use ($schedule, $reminder, &$sent): void {
                foreach ($customers as $customer) {
                    $method = strtoupper($schedule->shipping_method);
                    $cutoff = $schedule->cargo_cutoff_at->timezone('Africa/Accra')->format('d M Y, H:i');
                    $loading = $schedule->loading_at->timezone('Africa/Accra')->format('d M Y, H:i');
                    $message = $reminder
                        ? "Reminder: {$method} cargo cutoff for {$schedule->reference} is {$cutoff}. Loading is scheduled for {$loading}. Please ensure your goods arrive before the cutoff. Route: {$schedule->origin} to {$schedule->destination}."
                        : "New {$method} loading schedule: {$schedule->reference}. Cargo cutoff: {$cutoff}. Loading date: {$loading}. Route: {$schedule->origin} to {$schedule->destination}. Please prepare and register your goods before the cutoff.";
                    if ($schedule->customer_note) { $message .= ' '.$schedule->customer_note; }
                    $event = $reminder ? 'loading_schedule_reminder' : 'loading_schedule_published';
                    $scope = $reminder ? "schedule:{$schedule->id}:reminder:{$schedule->notification_version}" : "schedule:{$schedule->id}:published:{$schedule->notification_version}";
                    $sent += $this->createNotifications($customer, $message, $event, [
                        'loading_schedule_id' => $schedule->id,
                        'idempotency_scope' => $scope,
                    ]);
                }
            });
        return $sent;
    }

    private function createNotifications(Customer $customer, string $message, string $event, array $context): int
    {
        $created = 0;
        foreach ($customer->preferred_channels ?: ['whatsapp'] as $channel) {
            $recipient = $channel === 'email' ? $customer->email : ($customer->whatsapp_number ?: $customer->phone);
            if (! $recipient) { continue; }
            $simulation = config('services.notifications.simulate', true);
            $notification = Notification::firstOrCreate(
                ['idempotency_key' => hash('sha256', implode(':', [$customer->company_id, $customer->id, $context['idempotency_scope'], $channel]))],
                [
                    'company_id' => $customer->company_id,
                    'customer_id' => $customer->id,
                    'shipment_batch_id' => $context['shipment_batch_id'] ?? null,
                    'loading_schedule_id' => $context['loading_schedule_id'] ?? null,
                    'event_type' => $event,
                    'channel' => $channel,
                    'recipient' => $recipient,
                    'rendered_message' => $message,
                    'template_name' => $channel === 'whatsapp' ? config('services.whatsapp.templates.shipment_update', 'shipment_update') : null,
                    'template_data' => $channel === 'whatsapp' ? ['parameters' => [$message]] : null,
                    'delivery_status' => $simulation ? 'delivered' : 'queued',
                    'attempt_count' => $simulation ? 1 : 0,
                    'sent_at' => $simulation ? now() : null,
                    'delivered_at' => $simulation ? now() : null,
                ]
            );
            if ($notification->wasRecentlyCreated) {
                $created++;
                if (! $simulation && $channel === 'whatsapp') { SendNotificationJob::dispatch($notification->id); }
            }
        }
        return $created;
    }
}
