<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Models\LoadingSchedule;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use Illuminate\Support\Collection;

class CustomerNotificationService
{
    public function sendBatchStatus(ShipmentBatch $batch, Collection $packages): int
    {
        $sent = 0;
        $packages->whereNotNull('customer_id')->groupBy('customer_id')->each(function (Collection $items) use ($batch, &$sent): void {
            $customer = $items->first()->customer;
            if (! $customer?->communication_consent) {
                return;
            }
            $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
            $numbers = $tracking->take(12)->implode(', ');
            if ($tracking->count() > 12) {
                $numbers .= ' and '.($tracking->count() - 12).' more';
            }
            $status = self::stageLabel($batch->status);

            $message = $batch->status === 'released'
                ? "Good news {$customer->name}: shipment {$batch->reference} has arrived and your goods are READY FOR COLLECTION. Your tracking numbers: {$numbers}. Please contact {$batch->destination} to arrange pickup."
                : "Hello {$customer->name}, shipment {$batch->reference} is now {$status}. Your affected tracking numbers: {$numbers}. Route: {$batch->origin} to {$batch->destination}.";

            $sms = $batch->status === 'released'
                ? "READY FOR COLLECTION: shipment {$batch->reference} arrived. Contact {$batch->destination} to pick up your {$items->count()} pkg(s). ".self::trackLink()
                : "Shipment {$batch->reference} is now {$status}. {$items->count()} of your pkg(s) affected. ".self::trackLink();

            $sent += $this->createNotifications($customer, $message, 'batch_status_update', [
                'shipment_batch_id' => $batch->id,
                'idempotency_scope' => "batch:{$batch->id}:{$batch->status}",
                'sms_message' => $sms,
            ]);
        });

        return $sent;
    }

    /** Shipment stages in plain words, so messages never say "released". */
    private static function stageLabel(string $status): string
    {
        return match ($status) {
            'open_for_assignment' => 'open for assignment',
            'scheduled' => 'scheduled for loading',
            'loading' => 'being loaded',
            'loaded' => 'loaded for shipment',
            'departed_china' => 'departed China',
            'in_transit' => 'in transit to Ghana',
            'arrived_ghana' => 'arrived in Ghana',
            'customs_clearance' => 'in customs clearance',
            'released' => 'ready for collection',
            'closed' => 'completed',
            default => str_replace('_', ' ', $status),
        };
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
                    $cutoffShort = $schedule->cargo_cutoff_at->timezone('Africa/Accra')->format('d M, H:i');
                    $loadingShort = $schedule->loading_at->timezone('Africa/Accra')->format('d M, H:i');
                    $message = $reminder
                        ? "Reminder: {$method} cargo cutoff for {$schedule->reference} is {$cutoff}. Loading is scheduled for {$loading}. Please ensure your goods arrive before the cutoff. Route: {$schedule->origin} to {$schedule->destination}."
                        : "New {$method} loading schedule: {$schedule->reference}. Cargo cutoff: {$cutoff}. Loading date: {$loading}. Route: {$schedule->origin} to {$schedule->destination}. Please prepare and register your goods before the cutoff.";
                    if ($schedule->customer_note) {
                        $message .= ' '.$schedule->customer_note;
                    }
                    $sms = $reminder
                        ? "REMINDER: {$method} cutoff for {$schedule->reference} is {$cutoffShort}. Loading {$loadingShort}. ".self::trackLink()
                        : "{$method} schedule {$schedule->reference}: cutoff {$cutoffShort}, loading {$loadingShort}. ".self::trackLink();
                    $event = $reminder ? 'loading_schedule_reminder' : 'loading_schedule_published';
                    $scope = $reminder ? "schedule:{$schedule->id}:reminder:{$schedule->notification_version}" : "schedule:{$schedule->id}:published:{$schedule->notification_version}";
                    $sent += $this->createNotifications($customer, $message, $event, [
                        'loading_schedule_id' => $schedule->id,
                        'idempotency_scope' => $scope,
                        'sms_message' => $sms,
                    ]);
                }
            });

        return $sent;
    }

    /** Notify exactly the importers who received this schedule when it is cancelled. */
    public function cancelLoadingSchedule(LoadingSchedule $schedule): int
    {
        $recipientIds = Notification::withoutGlobalScopes()
            ->where('loading_schedule_id', $schedule->id)
            ->where('event_type', 'loading_schedule_published')
            ->distinct()
            ->pluck('customer_id');

        if ($recipientIds->isEmpty()) {
            return 0;
        }

        $sent = 0;
        Customer::withoutGlobalScopes()
            ->where('company_id', $schedule->company_id)
            ->whereIn('id', $recipientIds)
            ->where('is_active', true)
            ->where('communication_consent', true)
            ->chunkById(200, function ($customers) use ($schedule, &$sent): void {
                foreach ($customers as $customer) {
                    $method = strtoupper($schedule->shipping_method);
                    $loading = $schedule->loading_at->timezone('Africa/Accra')->format('d M Y, H:i');
                    $message = "Important: the {$method} loading schedule {$schedule->reference}, planned for {$loading}, has been cancelled. Do not rely on the previous dates. We will notify you when a replacement schedule is confirmed.";
                    $sms = "CANCELLED: {$method} schedule {$schedule->reference}. Do not rely on the old dates - new dates soon. ".self::trackLink();
                    $sent += $this->createNotifications($customer, $message, 'loading_schedule_cancelled', [
                        'loading_schedule_id' => $schedule->id,
                        'idempotency_scope' => "schedule:{$schedule->id}:cancelled",
                        'sms_message' => $sms,
                    ]);
                }
            });

        return $sent;
    }

    /**
     * One consolidated message per customer after a packing list is received,
     * listing every one of their tracking numbers in that paste.
     *
     * @param  Collection<int, Package>  $packages
     */
    public function sendBulkReceipt(Collection $packages, ?string $warehouseName = null): int
    {
        $sent = 0;

        $packages->whereNotNull('customer_id')->groupBy('customer_id')->each(function (Collection $items) use ($warehouseName, &$sent): void {
            $customer = $items->first()->customer;
            if (! $customer?->communication_consent) {
                return;
            }

            $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
            $count = $tracking->count();
            $numbers = $tracking->take(12)->implode(', ');
            if ($count > 12) {
                $numbers .= ' and '.($count - 12).' more';
            }

            $where = $warehouseName ? "our {$warehouseName}" : 'our China warehouse';
            $when = now()->format('d M Y');

            $message = $count === 1
                ? "Hello {$customer->name}, your package {$numbers} was received at {$where} on {$when}. We will notify you when it is loaded for shipment."
                : "Hello {$customer->name}, we received {$count} of your packages at {$where} on {$when}. Tracking numbers: {$numbers}. We will notify you when they are loaded for shipment.";

            $sms = $count === 1
                ? "Pkg {$numbers} received at our China warehouse {$when}. We will alert you when it is loaded. ".self::trackLink($numbers)
                : "{$count} of your packages received at our China warehouse {$when}. ".self::trackLink();

            // Scoped to exactly this set of packages, so pasting the same list
            // twice never sends a duplicate, but a later paste does notify.
            $scope = 'bulk_receipt:'.$items->pluck('id')->sort()->values()->implode('-');

            $sent += $this->createNotifications($customer, $message, 'warehouse_receipt', [
                'idempotency_scope' => $scope,
                'sms_message' => $sms,
            ]);
        });

        return $sent;
    }

    public function sendBill(Consolidation $consolidation, bool $reminder = false): int
    {
        $customer = $consolidation->customer;
        if (! $customer?->communication_consent || $consolidation->status !== 'confirmed') {
            return 0;
        }

        $charge = number_format((float) $consolidation->finalCharge(), 2);
        $outstanding = number_format((float) $consolidation->outstandingAmount(), 2);
        $due = $consolidation->bill_due_at?->format('d M Y');
        $paystack = app(PaystackService::class);
        $onlinePaymentReady = $paystack->configured()
            && $consolidation->company->paystack_connection_status === 'connected'
            && $consolidation->company->paystack_mode === $paystack->mode();
        $paymentAction = $onlinePaymentReady
            ? 'Sign in to Spanhaul to review the bill and pay securely through Paystack.'
            : 'Sign in to Spanhaul to review the bill. Secure Paystack payment is coming soon.';
        $message = $reminder
            ? "Payment reminder from {$consolidation->company->name}: {$consolidation->currency} {$outstanding} remains outstanding on bill {$consolidation->reference}.".($due ? " Due date: {$due}. " : ' ').$paymentAction
            : "New shipping bill from {$consolidation->company->name}: {$consolidation->reference} for {$consolidation->currency} {$charge}.".($due ? " Due date: {$due}. " : ' ').$paymentAction;

        $sms = $reminder
            ? "REMINDER: {$consolidation->currency} {$outstanding} outstanding on bill {$consolidation->reference}.".($due ? " Due {$due}." : '').' '.self::trackLink()
            : "Bill {$consolidation->reference}: {$consolidation->currency} {$charge}.".($due ? " Due {$due}." : '').' Review & pay: '.self::trackLink();

        return $this->createNotifications($customer, $message, $reminder ? 'payment_reminder' : 'payment_bill', [
            'consolidation_id' => $consolidation->id,
            'template_name' => config('services.whatsapp.templates.payment_update', 'payment_update'),
            'idempotency_scope' => $reminder
                ? "bill:{$consolidation->id}:reminder:".now()->toDateString()
                : "bill:{$consolidation->id}:sent:".now()->toDateString(),
            'sms_message' => $sms,
        ]);
    }

    public function sendPaymentReceipt(ImporterPayment $payment): int
    {
        $message = "Payment received: {$payment->currency} ".number_format((float) $payment->amount, 2)." for bill {$payment->consolidation->reference}. Outstanding balance: {$payment->currency} ".number_format((float) $payment->consolidation->outstandingAmount(), 2).'. Both your China and Ghana shipping teams can now see the updated status.';

        return $this->createNotifications($payment->customer, $message, 'payment_received', [
            'consolidation_id' => $payment->consolidation_id,
            'template_name' => config('services.whatsapp.templates.payment_update', 'payment_update'),
            'idempotency_scope' => "payment:{$payment->id}:received",
            'sms_message' => "Payment received: {$payment->currency} ".number_format((float) $payment->amount, 2)." for bill {$payment->consolidation->reference}. Balance {$payment->currency} ".number_format((float) $payment->consolidation->outstandingAmount(), 2).'. '.self::trackLink(),
        ]);
    }

    public function sendRefundReceipt(ImporterPayment $payment, float $amount): int
    {
        $message = "Paystack refund processed: {$payment->currency} ".number_format($amount, 2)." from bill {$payment->consolidation->reference}. Updated outstanding balance: {$payment->currency} ".number_format((float) $payment->consolidation->outstandingAmount(), 2).'. Your shipping teams can see the same updated status.';

        return $this->createNotifications($payment->customer, $message, 'payment_refunded', [
            'consolidation_id' => $payment->consolidation_id,
            'template_name' => config('services.whatsapp.templates.payment_update', 'payment_update'),
            'idempotency_scope' => "payment:{$payment->id}:refund-total:".number_format((float) $payment->refunded_amount, 2, '.', ''),
            'sms_message' => "Refund {$payment->currency} ".number_format($amount, 2)." processed for bill {$payment->consolidation->reference}. Balance {$payment->currency} ".number_format((float) $payment->consolidation->outstandingAmount(), 2).'. '.self::trackLink(),
        ]);
    }

    /** Short public link included in SMS texts so importers can check details with zero airtime. */
    private static function trackLink(?string $tracking = null): string
    {
        $base = 'https://'.config('portals.customer_domain');
        // Owner rule: shared links prefill the tracking number so a single-package
        // text lands the importer straight on their shipment.
        return $tracking ? $base.'/?q='.urlencode($tracking) : $base;
    }

    private function createNotifications(Customer $customer, string $message, string $event, array $context): int
    {
        $created = 0;
        foreach ($customer->preferred_channels ?: config('services.notifications.default_channels', ['sms']) as $channel) {
            if ($channel === 'whatsapp'
                && ! app(WhatsAppCloudService::class)->configured()
                && app(SmsGatewayService::class)->configured()) {
                $channel = 'sms'; // Owner policy: SMS takes priority over WhatsApp while Meta is not connected.
            }

            // Free-pilot SMS cap: once the allowance is used up and the company
            // is not upgraded, the update is delivered in-app instead of sent.
            $company = $customer->company;
            if ($channel === 'sms' && $company && ! app(SmsMessagingGate::class)->allowed($company)) {
                $channel = 'app';
            }

            $recipient = match ($channel) {
                'email' => $customer->email,
                'sms' => $customer->phone ?: $customer->whatsapp_number,
                // In-app messages are delivered to the customer's own account, so
                // they still need a stable non-null recipient even though no
                // external handset/email is addressed.
                'app' => $customer->email ?: ('customer:'.$customer->id),
                default => $customer->whatsapp_number ?: $customer->phone,
            };
            if ($channel !== 'app' && ! $recipient) {
                continue;
            }
            $simulation = config('services.notifications.simulate', true);
            $notification = Notification::firstOrCreate(
                ['idempotency_key' => hash('sha256', implode(':', [$customer->company_id, $customer->id, $context['idempotency_scope'], $channel]))],
                [
                    'company_id' => $customer->company_id,
                    'customer_id' => $customer->id,
                    'shipment_batch_id' => $context['shipment_batch_id'] ?? null,
                    'loading_schedule_id' => $context['loading_schedule_id'] ?? null,
                    'consolidation_id' => $context['consolidation_id'] ?? null,
                    'event_type' => $event,
                    'channel' => $channel,
                    'recipient' => $recipient,
                    'rendered_message' => $channel === 'sms' ? ($context['sms_message'] ?? $message) : $message,
                    'template_name' => $channel === 'whatsapp' ? ($context['template_name'] ?? config('services.whatsapp.templates.shipment_update', 'shipment_update')) : null,
                    'template_data' => $channel === 'whatsapp' ? ['parameters' => [$message]] : null,
                    'delivery_status' => ($simulation || $channel === 'app') ? 'delivered' : 'queued',
                    'attempt_count' => ($simulation && $channel !== 'app') ? 1 : 0,
                    'sent_at' => ($simulation || $channel === 'app') ? now() : null,
                    'delivered_at' => ($simulation || $channel === 'app') ? now() : null,
                ]
            );
            if ($notification->wasRecentlyCreated) {
                $created++;
                if (! $simulation && in_array($channel, ['whatsapp', 'sms'], true)) {
                    SendNotificationJob::dispatch($notification->id);
                }
            }
        }

        return $created;
    }
}
