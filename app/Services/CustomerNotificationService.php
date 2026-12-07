<?php

namespace App\Services;

use App\Models\Consolidation;
use App\Models\CustomsClearance;
use App\Models\CustomsClearanceEvent;
use App\Models\Customer;
use App\Models\CustomerProblemReply;
use App\Models\CustomerProblemReport;
use App\Models\ImporterPayment;
use App\Models\LoadingSchedule;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use App\Support\PackageWording;
use Illuminate\Support\Str;

/**
 * Every customer-facing sentence is looked up in lang/<locale>.json against the
 * IMPORTER's own preferred language (customers.preferred_locale — set by the
 * language switcher or by staff on the customer record), not the warehouse's
 * and not the app default. That is what makes "updates in the language the
 * importer speaks" true for SMS, WhatsApp, email and the in-app list at once.
 *
 * Nothing is machine-translated and nothing is stored translated: the database
 * keeps its English enums, and the labels are resolved at send time, so a
 * language choice can be changed at any moment without rewriting history.
 */
class CustomerNotificationService
{
    /**
     * Tell importers that a shipment batch moved.
     *
     * A batch carries two kinds of cargo and they must not be announced the
     * same way. Loose cargo is announced per batch, exactly as before. Cargo
     * that was CONSOLIDATED is announced once per group, named by the group's
     * own code — the code printed on every carton, which is the reference the
     * importer actually holds. The owner's rule: once packages are
     * consolidated they stop behaving like individual cartons, so a group of
     * 200 cartons gets one message, not two hundred lines, and no text tries
     * to list tracking numbers that cannot fit in one.
     */
    public function sendBatchStatus(ShipmentBatch $batch, Collection $packages): int
    {
        $sent = 0;
        $packages->whereNotNull('customer_id')->groupBy('customer_id')->each(function (Collection $items) use ($batch, &$sent): void {
            $customer = $items->first()->customer;
            if (! $customer?->communication_consent) {
                return;
            }

            foreach ($items->whereNotNull('consolidation_id')->groupBy('consolidation_id') as $consolidationId => $group) {
                $sent += $this->sendConsolidationStatus($batch, $customer, (int) $consolidationId, $group);
            }

            $loose = $items->whereNull('consolidation_id');
            if ($loose->isNotEmpty()) {
                $sent += $this->sendBatchStatusForLooseCargo($batch, $customer, $loose);
            }
        });

        return $sent;
    }

    /**
     * One message for a whole consolidated group.
     *
     * The text names the group and its size and never lists tracking numbers —
     * a text is the wrong instrument for a group that can hold two hundred
     * cartons. The in-app message carries the detail (every package and where
     * it is), and the importer's own portal shows the itemised group beside
     * it: see the "Consolidated shipments" card on the customer dashboard.
     *
     * @param  Collection<int, Package>  $items  the members of this group on this batch
     */
    private function sendConsolidationStatus(ShipmentBatch $batch, Customer $customer, int $consolidationId, Collection $items): int
    {
        $consolidation = Consolidation::withoutGlobalScopes()->find($consolidationId);
        if (! $consolidation) {
            return 0;
        }

        $locale = $this->localeFor($customer);
        $status = $this->stageLabel($batch->status, $locale);
        $count = $items->count();

        // The app copy lists the cartons — same rule as everywhere else: show
        // the first twelve and say how many more, never a sentence of several
        // hundred tracking numbers.
        $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
        $numbers = $tracking->take(12)->implode(', ');
        if ($tracking->count() > 12) {
            $numbers .= $this->trans($locale, 'notifications.batch.more_numbers', ['count' => $tracking->count() - 12]);
        }

        $released = $batch->status === 'released';

        // "3 packages" / "1 package" — a group of one carton is unusual but it
        // exists, and a text that says "1 packages" reads like a machine wrote
        // it. The noun is translated, so Chinese gets its own counting word.
        $units = $this->trans($locale, $count === 1 ? 'notifications.consolidation.unit_one' : 'notifications.consolidation.unit_many', ['count' => $count]);

        $message = $this->trans($locale, $released ? 'notifications.consolidation.released' : 'notifications.consolidation.update', [
            'name' => $customer->name,
            'reference' => $consolidation->reference,
            'packages' => $units,
            'status' => $status,
            'numbers' => $numbers,
            'origin' => $batch->origin,
            'destination' => $batch->destination,
        ]);

        $sms = $this->trans($locale, $released ? 'notifications.consolidation.sms_released' : 'notifications.consolidation.sms_update', [
            'reference' => $consolidation->reference,
            'packages' => $units,
            'status' => $status,
            'link' => self::trackLink(),
        ]);

        return $this->createNotifications($customer, $message, 'batch_status_update', [
            'locale' => $locale,
            'shipment_batch_id' => $batch->id,
            // The row is about the group: this is what lets the portal and the
            // updates list tie a batch message to the consignment it moved.
            'consolidation_id' => $consolidation->id,
            'idempotency_scope' => "consolidation:{$consolidation->id}:batch:{$batch->id}:{$batch->status}:{$locale}",
            'sms_message' => $sms,
        ]);
    }

    /**
     * The original per-batch message, unchanged, for cargo that is not in a
     * consolidated group. Extracted so the group path above can sit beside it
     * without either one quietly changing the other's wording.
     *
     * @param  Collection<int, Package>  $items
     */
    private function sendBatchStatusForLooseCargo(ShipmentBatch $batch, Customer $customer, Collection $items): int
    {
        $locale = $this->localeFor($customer);
        $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
        $numbers = $tracking->take(12)->implode(', ');
        if ($tracking->count() > 12) {
            $numbers .= $this->trans($locale, 'notifications.batch.more_numbers', ['count' => $tracking->count() - 12]);
        }
        $status = $this->stageLabel($batch->status, $locale);

        $message = $batch->status === 'released'
            ? $this->trans($locale, 'notifications.batch.released', [
                'name' => $customer->name,
                'reference' => $batch->reference,
                'numbers' => $numbers,
                'destination' => $batch->destination,
            ])
            : $this->trans($locale, 'notifications.batch.update', [
                'name' => $customer->name,
                'reference' => $batch->reference,
                'status' => $status,
                'numbers' => $numbers,
                'origin' => $batch->origin,
                'destination' => $batch->destination,
            ]);

        $sms = $batch->status === 'released'
            ? $this->trans($locale, 'notifications.batch.sms_released', [
                'reference' => $batch->reference,
                'destination' => $batch->destination,
                'count' => $items->count(),
                'link' => self::trackLink(),
            ])
            : $this->trans($locale, 'notifications.batch.sms_update', [
                'reference' => $batch->reference,
                'status' => $status,
                'count' => $items->count(),
                'link' => self::trackLink(),
            ]);

        return $this->createNotifications($customer, $message, 'batch_status_update', [
            'locale' => $locale,
            'shipment_batch_id' => $batch->id,
            'idempotency_scope' => "batch:{$batch->id}:{$batch->status}:{$locale}",
            'sms_message' => $sms,
        ]);
    }

    /**
     * Shipment stages in plain words, so messages never say "released".
     * Same map the public tracking page uses, so a bill text and the track
     * page can never disagree about what a stage is called.
     */
    private function stageLabel(string $status, ?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        $direct = [
            'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china',
            'in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed',
        ];

        if (in_array($status, $direct, true)) {
            $translated = Lang::has("statuses.{$status}", $locale);
            if ($translated) {
                return (string) trans("statuses.{$status}", locale: $locale);
            }
        }

        return match ($status) {
            'ready_for_collection' => (string) trans('statuses.ready_for_collection', locale: $locale),
            // A collected package, in the importer's own words (the owner's one
            // word, 26 September 2026: "Collect") — never "Delivered", which in
            // these same messages means the message itself arrived.
            'delivered' => (string) trans(PackageWording::statusKey($status), locale: $locale),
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
                    $locale = $this->localeFor($customer);
                    $methodLabel = (string) trans("methods.{$schedule->shipping_method}", locale: $locale);
                    $cutoff = $schedule->cargo_cutoff_at->timezone('Africa/Accra')->format('d M Y, H:i');
                    $loading = $schedule->loading_at->timezone('Africa/Accra')->format('d M Y, H:i');
                    $cutoffShort = $schedule->cargo_cutoff_at->timezone('Africa/Accra')->format('d M, H:i');
                    $loadingShort = $schedule->loading_at->timezone('Africa/Accra')->format('d M, H:i');
                    $message = $this->trans($locale, $reminder ? 'notifications.schedule.reminder' : 'notifications.schedule.published', [
                        'method' => $methodLabel,
                        'reference' => $schedule->reference,
                        'cutoff' => $cutoff,
                        'loading' => $loading,
                        'origin' => $schedule->origin,
                        'destination' => $schedule->destination,
                    ]);
                    if ($schedule->customer_note) {
                        $message .= ' '.$schedule->customer_note;
                    }
                    $sms = $this->trans($locale, $reminder ? 'notifications.schedule.sms_reminder' : 'notifications.schedule.sms_published', [
                        'method' => $methodLabel,
                        'reference' => $schedule->reference,
                        'cutoff' => $cutoffShort,
                        'loading' => $loadingShort,
                        'link' => self::trackLink(),
                    ]);
                    $event = $reminder ? 'loading_schedule_reminder' : 'loading_schedule_published';
                    $scope = $reminder ? "schedule:{$schedule->id}:reminder:{$schedule->notification_version}:{$locale}" : "schedule:{$schedule->id}:published:{$schedule->notification_version}:{$locale}";
                    $sent += $this->createNotifications($customer, $message, $event, [
                        'locale' => $locale,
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
                    $locale = $this->localeFor($customer);
                    $loading = $schedule->loading_at->timezone('Africa/Accra')->format('d M Y, H:i');
                    $params = [
                        'method' => (string) trans("methods.{$schedule->shipping_method}", locale: $locale),
                        'reference' => $schedule->reference,
                        'loading' => $loading,
                        'link' => self::trackLink(),
                    ];
                    $message = $this->trans($locale, 'notifications.schedule.cancelled', $params);
                    $sms = $this->trans($locale, 'notifications.schedule.sms_cancelled', $params);
                    $sent += $this->createNotifications($customer, $message, 'loading_schedule_cancelled', [
                        'locale' => $locale,
                        'loading_schedule_id' => $schedule->id,
                        'idempotency_scope' => "schedule:{$schedule->id}:cancelled:{$locale}",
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

            $locale = $this->localeFor($customer);
            $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
            $count = $tracking->count();
            $numbers = $tracking->take(12)->implode(', ');
            if ($count > 12) {
                $numbers .= $this->trans($locale, 'notifications.batch.more_numbers', ['count' => $count - 12]);
            }

            $where = $warehouseName
                ? $warehouseName
                : (string) trans('notifications.receipt.warehouse_default', locale: $locale);
            $when = now()->format('d M Y');
            $link = self::trackLink($count === 1 ? $tracking->first() : null);

            $message = $this->trans($locale, $count === 1 ? 'notifications.receipt.one' : 'notifications.receipt.many', [
                'name' => $customer->name,
                'numbers' => $numbers,
                'count' => $count,
                'where' => $where,
                'when' => $when,
            ]);
            $sms = $this->trans($locale, $count === 1 ? 'notifications.receipt.sms_one' : 'notifications.receipt.sms_many', [
                'numbers' => $numbers,
                'count' => $count,
                'where' => $where,
                'when' => $when,
                'link' => $link,
            ]);

            // Hash the sorted IDs to keep scope short and stable even for 500 rows
            $idsHash = hash('sha256', $items->pluck('id')->sort()->values()->implode(','));

            $sent += $this->createNotifications($customer, $message, 'warehouse_receipt', [
                'locale' => $locale,
                'idempotency_scope' => "bulk_receipt:{$idsHash}:{$locale}",
                'sms_message' => $sms,
                'package_id' => $count === 1 ? $items->first()->id : null,
                'covered_package_ids' => $items->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'shipment_batch_id' => $items->pluck('shipment_batch_id')->filter()->unique()->count() === 1
                    ? $items->pluck('shipment_batch_id')->filter()->first()
                    : null,
            ]);
        });

        return $sent;
    }

    /**
     * One message for a whole paste of pre-alerts.
     *
     * An importer with a supplier shipping forty cartons tells us about all of
     * them in one action; forty "expected package registered" texts is the
     * noise the owner asked us to stop making ("instead of sending them sms
     * individually for all packages, they get sms for a consolidated group").
     * So the rows are created quietly and this one message follows: how many
     * were registered, that we will text as each carton is scanned, and where
     * to see them. The individual numbers are in the account, where they can
     * be read — the app copy lists the first twelve and counts the rest, the
     * same rule as every other long list here.
     *
     * @param  Collection<int, Package>  $packages
     */
    public function sendBulkPreAlert(Collection $packages): int
    {
        $sent = 0;

        $packages->whereNotNull('customer_id')->groupBy('customer_id')->each(function (Collection $items) use (&$sent): void {
            $customer = $items->first()->customer;
            if (! $customer?->communication_consent) {
                return;
            }

            $locale = $this->localeFor($customer);
            $count = $items->count();
            $tracking = $items->pluck('courier_tracking_number')->filter()->unique()->values();
            $numbers = $tracking->take(12)->implode(', ');
            if ($tracking->count() > 12) {
                $numbers .= $this->trans($locale, 'notifications.batch.more_numbers', ['count' => $tracking->count() - 12]);
            }

            $company = $customer->company?->name ?? '';
            $link = self::trackLink();

            $message = $this->trans($locale, $count === 1 ? 'notifications.prealert.one' : 'notifications.prealert.many', [
                'name' => $customer->name,
                'count' => $count,
                'company' => $company,
                'numbers' => $numbers,
            ]);

            $sms = $this->trans($locale, $count === 1 ? 'notifications.prealert.sms_one' : 'notifications.prealert.sms_many', [
                'count' => $count,
                'company' => $company,
                'link' => $link,
            ]);

            // The paste itself is the scope: registering the same list twice
            // cannot send the same message twice.
            $idsHash = hash('sha256', $items->pluck('id')->sort()->values()->implode(','));

            $sent += $this->createNotifications($customer, $message, 'package_registered', [
                'locale' => $locale,
                'idempotency_scope' => "bulk_prealert:{$idsHash}:{$locale}",
                'sms_message' => $sms,
                'covered_package_ids' => $items->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ]);
        });

        return $sent;
    }

    public function sendBill(Consolidation $consolidation, bool $reminder = false): int    {
        $customer = $consolidation->customer;
        if (! $customer?->communication_consent || $consolidation->status !== 'confirmed') {
            return 0;
        }

        $locale = $this->localeFor($customer);
        $charge = number_format((float) $consolidation->finalCharge(), 2);
        $outstanding = number_format((float) $consolidation->outstandingAmount(), 2);
        $due = $consolidation->bill_due_at?->format('d M Y');
        $paystack = app(PaystackService::class);
        $onlinePaymentReady = $paystack->configured()
            && $consolidation->company->paystack_connection_status === 'connected'
            && $consolidation->company->paystack_mode === $paystack->mode();
        $paymentAction = $onlinePaymentReady
            ? (string) trans('notifications.bill.pay_ready', locale: $locale)
            : (string) trans('notifications.bill.pay_soon', locale: $locale);

        $head = $this->trans($locale, $reminder ? 'notifications.bill.reminder' : 'notifications.bill.sent', [
            'company' => $consolidation->company->name,
            'reference' => $consolidation->reference,
            'currency' => $consolidation->currency,
            'charge' => $charge,
            'outstanding' => $outstanding,
        ]);
        if ($due) {
            $head .= $this->trans($locale, 'notifications.bill.due', ['due' => $due]);
        }
        $message = $head.' '.$paymentAction;

        $sms = $this->trans($locale, $reminder
            ? ($due ? 'notifications.bill.sms_reminder' : 'notifications.bill.sms_reminder_no_due')
            : ($due ? 'notifications.bill.sms_sent' : 'notifications.bill.sms_sent_no_due'), [
            'reference' => $consolidation->reference,
            'currency' => $consolidation->currency,
            'charge' => $charge,
            'outstanding' => $outstanding,
            'due' => $due,
            'link' => self::trackLink(),
        ]);

        return $this->createNotifications($customer, $message, $reminder ? 'payment_reminder' : 'payment_bill', [
            'locale' => $locale,
            'consolidation_id' => $consolidation->id,
            'template_name' => config('services.whatsapp.templates.payment_update', 'payment_update'),
            'idempotency_scope' => $reminder
                ? "bill:{$consolidation->id}:reminder:".now()->toDateString().":{$locale}"
                : "bill:{$consolidation->id}:sent:".now()->toDateString().":{$locale}",
            'sms_message' => $sms,
        ]);
    }

    public function sendPaymentReceipt(ImporterPayment $payment): int
    {
        $locale = $this->localeFor($payment->customer);
        $params = [
            'currency' => $payment->currency,
            'amount' => number_format((float) $payment->amount, 2),
            'reference' => $payment->consolidation->reference,
            'balance' => number_format((float) $payment->consolidation->outstandingAmount(), 2),
            'link' => self::trackLink(),
        ];

        return $this->createNotifications($payment->customer, $this->trans($locale, 'notifications.payment.received', $params), 'payment_received', [
            'locale' => $locale,
            'consolidation_id' => $payment->consolidation_id,
            'template_name' => config('services.whatsapp.templates.payment_update', 'payment_update'),
            'idempotency_scope' => "payment:{$payment->id}:received:{$locale}",
            'sms_message' => $this->trans($locale, 'notifications.payment.sms_received', $params),
        ]);
    }

    public function sendRefundReceipt(ImporterPayment $payment, float $amount): int
    {
        $locale = $this->localeFor($payment->customer);
        $params = [
            'currency' => $payment->currency,
            'amount' => number_format($amount, 2),
            'reference' => $payment->consolidation->reference,
            'balance' => number_format((float) $payment->consolidation->outstandingAmount(), 2),
            'link' => self::trackLink(),
        ];

        return $this->createNotifications($payment->customer, $this->trans($locale, 'notifications.payment.refunded', $params), 'payment_refunded', [
            'locale' => $locale,
            'consolidation_id' => $payment->consolidation_id,
            'template_name' => config('services.whatsapp.templates.payment_update', 'payment_update'),
            'idempotency_scope' => "payment:{$payment->id}:refund-total:".number_format((float) $payment->refunded_amount, 2, '.', '').":{$locale}",
            'sms_message' => $this->trans($locale, 'notifications.payment.sms_refunded', $params),
        ]);
    }

    public function sendEtaDelayAlert(Package $package, array $eta): int
    {
        $customer = $package->customer;
        if (! $customer?->communication_consent) {
            return 0;
        }

        $locale = $this->localeFor($customer);
        $tracking = $package->courier_tracking_number ?: $package->internal_package_id;
        $link = self::trackLink($package->courier_tracking_number);

        $message = $this->trans($locale, 'notifications.eta.delayed', [
            'name' => $customer->name,
            'tracking' => $tracking,
            'method' => strtoupper($eta['method']),
            'avg_date' => $eta['avg_date'],
            'max_date' => $eta['max_date'],
            'days' => $eta['days_in_transit'] ?? 0,
            'link' => $link,
        ]);

        $sms = $this->trans($locale, 'notifications.eta.sms_delayed', [
            'tracking' => $tracking,
            'avg_date' => $eta['avg_date'],
            'link' => $link,
        ]);

        $scope = "eta_delay:{$package->id}:".now()->format('Y-m-d').":{$locale}";

        return $this->createNotifications($customer, $message, 'eta_delay_alert', [
            'locale' => $locale,
            'package_id' => $package->id,
            'idempotency_scope' => $scope,
            'sms_message' => $sms,
        ]);
    }

    public function sendTransitDelayReminder(Package $package, \Carbon\CarbonInterface $departedAt): int
    {
        $customer = $package->customer;
        if (! $customer?->communication_consent) {
            return 0;
        }

        $locale = $this->localeFor($customer);
        $tracking = $package->courier_tracking_number ?: $package->internal_package_id;
        $departedDate = $departedAt->format('d M Y');
        $days = (int) $departedAt->diffInDays(now());
        $link = self::trackLink($package->courier_tracking_number);

        $message = $this->trans($locale, 'notifications.transit.delayed', [
            'name' => $customer->name,
            'tracking' => $tracking,
            'departed_date' => $departedDate,
            'days' => $days,
            'method' => $package->shipping_method ? strtoupper($package->shipping_method) : 'sea',
            'link' => $link,
        ]);

        $sms = $this->trans($locale, 'notifications.transit.sms_delayed', [
            'tracking' => $tracking,
            'days' => $days,
            'link' => $link,
        ]);

        $scope = "transit_delay:{$package->id}:{$departedAt->format('Y-m-d')}:{$locale}";

        return $this->createNotifications($customer, $message, 'transit_delay_reminder', [
            'locale' => $locale,
            'package_id' => $package->id,
            'idempotency_scope' => $scope,
            'sms_message' => $sms,
        ]);
    }

    /** Short public link included in SMS texts so importers can check details with zero airtime. */
    private static function trackLink(?string $tracking = null): string
    {
        $domain = config('portals.customer_domain') ?: config('app.url', 'https://spanhaul.com');
        $domain = preg_replace('#^https?://#', '', (string) $domain);
        $domain = trim($domain, '/');
        if ($domain === '') {
            $domain = 'spanhaul.com';
        }
        $base = 'https://'.$domain.'/track';
        // Shared links prefill the tracking number and open the public tracking
        // page directly. The host root is the importer sign-in page.
        return $tracking ? $base.'?q='.urlencode($tracking) : $base;
    }

    /** The importer's stated language, English for anyone who never chose. */
    private function localeFor(?Customer $customer): string
    {
        $locale = (string) ($customer?->preferred_locale ?? '');
        $allowed = array_keys((array) config('localization.locales', ['en' => []]));

        return in_array($locale, $allowed, true) ? $locale : (string) config('app.fallback_locale', 'en');
    }

    /**
     * trans() against an explicit locale, with the English string kept as the
     * last resort. A missing key can therefore never send a raw "notifications.x"
     * path to a customer's phone.
     */
    private function trans(string $locale, string $key, array $params = []): string
    {
        $value = Lang::has($key, $locale) ? trans($key, $params, $locale) : null;

        if (! is_string($value) || $value === $key) {
            $fallback = trans($key, $params, (string) config('app.fallback_locale', 'en'));
            $value = is_string($fallback) && $fallback !== $key ? $fallback : $key;
        }

        return (string) $value;
    }

    /**
     * A consignment moving through customs.
     *
     * Spanhaul has no feed from ICUMS, so this is the stage a person recorded —
     * the clearing agent or the Ghana team — and the importer is told from here.
     *
     * The owner's rule decides the channels: the working stages of clearing are
     * quiet (visible in the importer's portal, no text message), and only the
     * two moments they can act on are sent as a text. 'app' is always included,
     * so a quiet stage is never a silent one — the importer can always look.
     *
     * Returns the channels actually used, which is recorded on the event so
     * "who was told what" can be answered after a complaint.
     */
    public function sendCustomsStage(CustomsClearance $clearance, CustomsClearanceEvent $event): array
    {
        $customer = $clearance->customer;

        // Consent governs messaging, never the record. An importer who has not
        // consented to be contacted still sees their own consignment's
        // timeline in their portal; they are simply not messaged about it.
        if (! $customer || ! $customer->communication_consent) {
            return [];
        }

        $locale = $this->localeFor($customer);
        $stage = $event->stage;

        // The collection notice has to answer four questions or the importer
        // still has to phone: where, when, what to bring, and the code. Where
        // the office left a detail blank, the sentence still reads — a fallback
        // in words beats a blank space in a message somebody acts on.
        $params = [
            'name' => $customer->name,
            'reference' => (string) ($clearance->batch->reference ?? ''),
            'boe' => (string) $clearance->boe_number,
            'place' => (string) ($clearance->collection_point ?: $customer->company?->ghana_office_address ?: 'our Ghana office'),
            'hours' => (string) ($clearance->collection_hours ?: 'during our opening hours'),
            'bring' => (string) ($clearance->collection_instructions ?: 'your collection code and a photo ID for the importer named on the consignment'),
            'code' => (string) ($clearance->collection_code ?: ''),
            'link' => self::trackLink(),
        ];

        $amount = $clearance->duty_assessed !== null
            ? trim($clearance->currency.' '.number_format((float) $clearance->duty_assessed, 2))
            : '';
        $params['amount'] = $amount;

        $message = $this->trans($locale, 'notifications.customs.'.$stage, $params);
        $sms = $this->trans($locale, 'notifications.customs.sms_'.$stage, $params);

        // The importer always gets the portal record; the text only goes out on
        // the stages the owner chose to text about.
        $allowed = (array) config('customs.channels.'.$stage, ['app']);
        $channels = ['app'];
        if (in_array('sms', $allowed, true) || in_array('whatsapp', $allowed, true) || in_array('email', $allowed, true)) {
            foreach ($customer->preferred_channels ?: config('services.notifications.default_channels', ['sms']) as $preferred) {
                if ($preferred !== 'app') {
                    $channels[] = $preferred;
                }
            }
        }

        $sent = $this->createNotifications($customer, $message, 'customs_'.$stage, [
            'locale' => $locale,
            'channels' => array_values(array_unique($channels)),
            'shipment_batch_id' => $clearance->shipment_batch_id,
            'consolidation_id' => $clearance->consolidation_id,
            'idempotency_scope' => 'customs:'.$clearance->id.':'.$stage.':'.$event->id,
            'sms_message' => $sms,
        ]);

        return $sent > 0 ? array_values(array_unique($channels)) : [];
    }


    /**
     * What an importer can have an opinion about, and which events belong to it.
     *
     * The owner's words (26 September 2026): *"Choose how we reach them — text,
     * in-app, or both, per event type. Fewer wasted texts, fewer 'I never heard'
     * complaints."* These four groups are the whole list importers see; the
     * mapping from internal event names to a group lives here rather than in the
     * portal, so a new event cannot quietly end up in the wrong group or in none.
     *
     * Customs stages are deliberately absent: the owner's own rule decides which
     * clearing stages are quiet and which are texted (see sendCustomsStage), and
     * an importer's preference must never override the office on that.
     *
     * @var array<string, array{events: array<int, string>}>
     */
    public const EVENT_GROUPS = [
        'package_updates' => ['events' => [
            'batch_status_update', 'warehouse_receipt', 'package_registered',
            'eta_delay_alert', 'transit_delay_reminder',
        ]],
        'bills_payments' => ['events' => [
            'payment_bill', 'payment_reminder', 'payment_received', 'payment_refunded',
        ]],
        'loading_schedule' => ['events' => [
            'loading_schedule_published', 'loading_schedule_cancelled',
        ]],
        'problem_replies' => ['events' => ['problem_reply']],
    ];

    /** The channels an importer may choose for themselves. */
    public const CHOOSABLE_CHANNELS = ['app', 'sms'];

    /**
     * How each kind of message is described to an importer, in their own words.
     * Never an internal event name — "batch_status_update" means nothing to the
     * person receiving it (owner rule: plain English on customer surfaces).
     */
    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'package_updates' => 'Where my packages are',
            'bills_payments' => 'Bills and payments',
            'loading_schedule' => 'Loading dates',
            'problem_replies' => 'Answers to my reports',
            default => 'Messages',
        };
    }

    /** One line under each choice, saying what it covers and what it does not. */
    public static function groupHint(string $group): string
    {
        return match ($group) {
            'package_updates' => 'Received in China, loaded, shipped, arrived in Ghana, delays.',
            'bills_payments' => 'A new bill, a reminder, a payment we received, a refund.',
            'loading_schedule' => 'A loading date is published, or one is cancelled.',
            'problem_replies' => 'When the office answers a problem you reported.',
            default => '',
        };
    }

    /** What a channel is called on the screen: text message, or inside the app. */
    public static function channelLabel(string $channel): string
    {
        return match ($channel) {
            'sms' => 'Text message',
            'app' => 'In the app',
            'email' => 'Email',
            'whatsapp' => 'WhatsApp',
            default => ucfirst($channel),
        };
    }

    /** Which group an internal event name belongs to, if any. */
    public static function groupFor(string $event): ?string
    {
        foreach (self::EVENT_GROUPS as $group => $definition) {
            if (in_array($event, $definition['events'], true)) {
                return $group;
            }
        }

        return null;
    }

    /**
     * The channels one event will actually use, in the order they will be tried.
     *
     * Resolution order, and the reason for it:
     *   1. a stage that brings its own channel rule (customs) — the owner's policy;
     *   2. the importer's own choice for this kind of event, when they have made
     *      one — the whole point of the preference;
     *   3. the office's `preferred_channels` for that importer, set on the
     *      customer screen — unchanged behaviour for everyone who never chooses;
     *   4. the configured default.
     *
     * Only 'app' and 'sms' are honoured from an importer's own map: a customer
     * choosing for themselves must not be able to add a channel (an email
     * address the office has not verified, say) that the office never allowed.
     *
     * @return array<int, string>
     */
    public function channelsFor(Customer $customer, string $event, array $context = []): array
    {
        if (isset($context['channels']) && is_array($context['channels'])) {
            return array_values($context['channels']);
        }

        $group = self::groupFor($event);
        $chosen = $group !== null ? ($customer->notification_preferences[$group] ?? null) : null;

        if (is_array($chosen)) {
            $chosen = array_values(array_intersect(self::CHOOSABLE_CHANNELS, $chosen));
            if ($chosen !== []) {
                return $chosen;
            }
        }

        return array_values((array) ($customer->preferred_channels ?: config('services.notifications.default_channels', ['sms'])));
    }

    /**
     * Tell the importer the office answered their problem report, and where to
     * read it. This is the message that closes the loop the owner described —
     * without it, the reply exists only if the importer thinks to look.
     */
    public function sendProblemReply(CustomerProblemReport $report, CustomerProblemReply $reply): int
    {
        $customer = $report->customer;

        if ($customer === null) {
            return 0;
        }

        $locale = $this->localeFor($customer);
        $snippet = Str::limit(trim(strip_tags($reply->body)), 140);

        $params = [
            'name' => $customer->name,
            'subject' => $report->subject,
            'snippet' => $snippet,
            'link' => self::trackLink(),
        ];

        return $this->createNotifications(
            $customer,
            $this->trans($locale, 'notifications.problem.reply', $params),
            'problem_reply',
            [
                'locale' => $locale,
                'idempotency_scope' => "problem:{$report->id}:reply:{$reply->id}:{$locale}",
                'template_name' => config('services.whatsapp.templates.shipment_update', 'shipment_update'),
                'sms_message' => $this->trans($locale, 'notifications.problem.sms_reply', $params),
            ],
        );
    }

    private function createNotifications(Customer $customer, string $message, string $event, array $context): int
    {
        $created = 0;
        // One resolver decides, so the settings screen and the sending code can
        // never disagree about what a choice means (channelsFor documents the
        // order: owner's stage rule → importer's own choice → office's setting →
        // default).
        $channels = $this->channelsFor($customer, $event, $context);

        foreach ($channels as $channel) {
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
            // Idempotency includes locale so changing language triggers fresh message if needed
            $scope = $context['idempotency_scope'] ?? $event;
            $notification = Notification::firstOrCreate(
                ['idempotency_key' => hash('sha256', implode(':', [$customer->company_id, $customer->id, $scope, $channel]))],
                [
                    'company_id' => $customer->company_id,
                    'customer_id' => $customer->id,
                    'package_id' => $context['package_id'] ?? null,
                    'shipment_batch_id' => $context['shipment_batch_id'] ?? null,
                    'loading_schedule_id' => $context['loading_schedule_id'] ?? null,
                    'consolidation_id' => $context['consolidation_id'] ?? null,
                    // Which cartons ONE message covered. A message about three
                    // packages is one charge between them, and without this the
                    // per-package cost could only be guessed at.
                    'covered_package_ids' => $context['covered_package_ids'] ?? null,
                    'event_type' => $event,
                    'channel' => $channel,
                    'recipient' => $recipient,
                    'rendered_message' => $channel === 'sms' ? ($context['sms_message'] ?? $message) : $message,
                    // Which language a message went out in has to be provable after
                    // the fact, so the row records it next to the copy.
                    'rendered_locale' => (string) ($context['locale'] ?? app()->getLocale()),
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
                if (! $simulation && in_array($channel, ['whatsapp', 'sms', 'email'], true)) {
                    app(NotificationDelivery::class)->deliver($notification);
                }
            }
        }

        return $created;
    }
}
