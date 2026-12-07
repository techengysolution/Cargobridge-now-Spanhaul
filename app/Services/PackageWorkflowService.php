<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\StatusHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

class PackageWorkflowService
{
    /**
     * A package the importer says is coming.
     *
     * $notify=false is for a paste of pre-alerts: the owner's rule is that a
     * whole consignment is announced once, not once per carton, so the caller
     * (CustomerPortalController::registerPackagesBulk) creates the rows quietly
     * and then sends one summary message about all of them. A single
     * registration keeps the default and behaves exactly as before.
     */
    public function createExpected(array $data, bool $notify = true): Package
    {
        return DB::transaction(function () use ($data, $notify): Package {
            $data['secure_token'] = (string) Str::uuid();
            $data['internal_package_id'] = $this->nextPackageId((int) $data['company_id']);
            $data['current_status'] = 'package_expected';
            $data['expected_at'] = now();

            $package = Package::create($data);
            $this->recordHistory($package, null, 'package_expected', 'Customer registration', null, 'customer');
            if ($notify) {
                $this->queueNotifications($package, 'package_registered');
            }

            return $package;
        });
    }

    /**
     * $note is the history line's own text. The online desk leaves it null; an
     * offline capture passes one, because that carton was recorded earlier and
     * elsewhere and the record should say so rather than pretend the clerk was
     * at a desk with a signal.
     */
    public function receive(Package $package, array $data, ?string $note = null): Package
    {
        return DB::transaction(function () use ($package, $data, $note): Package {
            $previous = $package->current_status;
            $package->fill($data);
            $package->current_status = 'received_verified_china';
            $package->received_at = now();
            $package->received_by = Auth::id();
            $package->save();

            $this->recordHistory($package, $previous, $package->current_status, $package->warehouse?->name ?? 'China warehouse', $note, 'staff');
            $this->queueNotifications($package, 'warehouse_receipt');

            return $package->fresh(['customer', 'warehouse', 'histories']);
        });
    }

    /**
     * Mark a batch of already-registered packages as received from a pasted
     * packing list.
     */
    public function receiveBulk(iterable $packages, int $warehouseId): int
    {
        return DB::transaction(function () use ($packages, $warehouseId): int {
            $received = 0;

            foreach ($packages as $package) {
                $previous = $package->current_status;

                $package->update([
                    'current_status' => 'received_verified_china',
                    'warehouse_id' => $warehouseId,
                    'received_at' => now(),
                    'received_by' => Auth::id(),
                    'condition' => $package->condition ?: 'unverified',
                ]);

                $this->recordHistory(
                    $package,
                    $previous,
                    'received_verified_china',
                    $package->warehouse?->name ?? 'China warehouse',
                    'Received from packing list',
                    'staff'
                );

                $received++;
            }

            return $received;
        });
    }

    /**
     * Save what a desk recorded against a carton.
     *
     * The first desk to complete the weight and all three measurements owns the
     * numbers: that moment, that desk and that person are stamped once and never
     * rewritten, so a later correction from the other office edits the figures
     * without taking credit for the weighing.
     */
    public function updateDetails(Package $package, array $data, ?string $source = null, ?string $note = null): Package
    {
        return DB::transaction(function () use ($package, $data, $source, $note): Package {
            $package->fill($data);

            if ($package->details_completed_at === null && $package->hasCompleteMeasurements()) {
                $package->details_completed_at = now();
                $package->details_source = $source;
                $package->details_completed_by = Auth::id();
            }

            $package->save();

            $this->recordHistory(
                $package,
                $package->current_status,
                $package->current_status,
                $package->warehouse?->name,
                $note ?? 'Package details updated',
                'staff'
            );

            return $package->fresh(['customer', 'warehouse', 'histories']);
        });
    }

    public function transition(Package $package, string $newStatus, ?string $location = null, ?string $note = null, string $eventType = 'status_update', bool $notify = true): Package
    {
        return DB::transaction(function () use ($package, $newStatus, $location, $note, $eventType, $notify): Package {
            if ($package->current_status === $newStatus) {
                return $package;
            }

            $previous = $package->current_status;
            $package->update(['current_status' => $newStatus]);
            $this->recordHistory($package, $previous, $newStatus, $location, $note, 'staff');
            if ($notify) {
                // Map package status to notification event for locale-aware messaging
                $mappedEvent = $this->eventForStatus($newStatus, $eventType);
                $this->queueNotifications($package, $mappedEvent);
            }

            return $package->fresh();
        });
    }

    public function createReceivedUnassigned(array $data): Package
    {
        return DB::transaction(function () use ($data): Package {
            $data['secure_token'] = (string) Str::uuid();
            $data['internal_package_id'] = $this->nextPackageId((int) $data['company_id']);
            $data['current_status'] = 'received_verified_china';
            $data['customer_id'] = null;
            $data['received_at'] = now();
            $data['received_by'] = Auth::id();
            $data['condition'] = $data['condition'] ?? 'unverified';

            $package = Package::create($data);
            $this->recordHistory($package, null, 'received_verified_china', $package->warehouse?->name ?? 'China warehouse', 'Received from packing list — awaiting importer match', 'staff');

            return $package;
        });
    }

    public function assignToCustomer(Package $package, Customer $customer): Package
    {
        if ($package->company_id !== $customer->company_id) {
            throw new \InvalidArgumentException('A package can only be matched to an importer of the same company.');
        }

        return DB::transaction(function () use ($package, $customer): Package {
            $previous = $package->current_status;

            $package->update([
                'customer_id' => $customer->id,
                'current_status' => 'received_verified_china',
                'shipping_mark' => $package->shipping_mark ?: $customer->currentShippingMark(),
            ]);
            $package->setRelation('customer', $customer);

            $this->recordHistory($package, $previous, 'received_verified_china', $package->warehouse?->name ?? 'China warehouse', 'Matched to importer '.$customer->name, 'staff');
            $this->queueNotifications($package, 'warehouse_receipt');

            return $package->fresh(['customer', 'warehouse', 'histories']);
        });
    }

    /**
     * An importer claims cargo the warehouse scanned but could not attribute.
     *
     * The carton is already physically at the warehouse; what is missing is the
     * owner. Until now the only way to supply that was a member of staff — the
     * importer could see that their carton had arrived, ask about it, and be
     * told to wait, while the box sat in an exceptions queue. If the importer
     * registers the tracking number themselves, that registration *is* the
     * evidence: they know the number on the label, and nobody else's package can
     * be claimed this way because a carton that already has an owner is refused
     * here and never reaches this method.
     *
     * What it deliberately does NOT touch: the warehouse's own record. Photos,
     * location, weight, dimensions, description, condition and who received it
     * stay exactly as the receiving desk wrote them. This attaches an owner; it
     * does not rewrite the evidence.
     *
     * The status only moves if the carton was standing in the unidentified
     * queue. A carton that the warehouse has already flagged as damaged, or that
     * has already moved on towards Ghana, keeps that status — claiming it must
     * not walk the cargo backwards.
     */
    public function claimUnowned(Package $package, Customer $customer, string $source): Package
    {
        if ($package->company_id !== $customer->company_id) {
            throw new \InvalidArgumentException('A package can only be claimed by an importer of the same company.');
        }

        if ($package->customer_id !== null) {
            throw new \InvalidArgumentException('This package already belongs to an importer.');
        }

        return DB::transaction(function () use ($package, $customer, $source): Package {
            $previous = $package->current_status;

            $package->update([
                'customer_id' => $customer->id,
                'current_status' => $previous === 'unidentified_package' ? 'received_verified_china' : $previous,
                'shipping_mark' => $package->shipping_mark ?: $customer->currentShippingMark(),
            ]);
            $package->setRelation('customer', $customer);

            $this->recordHistory(
                $package,
                $previous,
                $package->current_status,
                $package->warehouse?->name ?? 'China warehouse',
                'Claimed by '.$customer->name.' — '.$source,
                'customer',
            );
            $this->queueNotifications($package, 'warehouse_receipt');

            return $package->fresh(['customer', 'warehouse', 'histories']);
        });
    }

    public function createUnidentified(array $data): Package
    {
        return DB::transaction(function () use ($data): Package {
            $data['secure_token'] = (string) Str::uuid();
            $data['internal_package_id'] = $this->nextPackageId((int) $data['company_id']);
            $data['current_status'] = 'unidentified_package';
            $data['received_at'] = now();
            $data['received_by'] = Auth::id();

            $package = Package::create($data);
            $this->recordHistory($package, null, 'unidentified_package', $package->warehouse?->name ?? 'China warehouse', null, 'staff');

            return $package;
        });
    }

    private function nextPackageId(int $companyId): string
    {
        $prefix = 'CGH-'.now()->format('ymd').'-';
        $last = Package::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('internal_package_id', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('internal_package_id')
            ->value('internal_package_id');

        $sequence = $last ? ((int) Str::afterLast($last, '-')) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  string|null  $source  'staff' or 'customer'. Stated by the caller
     *   because who is signed in is not the same question as whose action it was:
     *   one browser holds all three portals, so a member of staff can be signed
     *   into the office while an importer claims a carton in the portal. The
     *   customer portal passes 'customer' explicitly, the desks pass 'staff'.
     *   Left null, it falls back to who is authenticated.
     */
    private function recordHistory(Package $package, ?string $previous, string $new, ?string $location = null, ?string $note = null, ?string $source = null): void
    {
        StatusHistory::create([
            'company_id' => $package->company_id,
            'package_id' => $package->id,
            'previous_status' => $previous,
            'new_status' => $new,
            'location' => $location,
            'note' => $note,
            'changed_by' => Auth::id(),
            'source' => $source ?? (Auth::check() ? 'staff' : 'customer'),
            'created_at' => now(),
        ]);
    }

    private function eventForStatus(string $status, string $fallback): string
    {
        return match ($status) {
            'package_expected' => 'package_registered',
            'received_verified_china' => 'warehouse_receipt',
            'loaded_for_shipment' => 'package_loaded',
            'departed_china' => 'package_departed',
            'in_transit' => 'package_in_transit',
            'arrived_ghana' => 'package_arrived',
            'customs_clearance' => 'package_customs',
            'ready_for_collection' => 'package_ready',
            'delivered' => 'package_delivered',
            default => $fallback,
        };
    }

    private function queueNotifications(Package $package, string $eventType): void
    {
        $customer = $package->customer;
        if (! $customer || ! $customer->communication_consent) {
            return;
        }

        $locale = $this->localeFor($customer);
        $channels = $customer->preferred_channels ?: config('services.notifications.default_channels', ['sms']);

        // A status can carry its own channel rule. Entering customs is one: the
        // importer sees it in their portal, but is not texted about it, because
        // clearing has several steps and only the moments they can act on are
        // worth a message. The rule lives in config/customs.php.
        $status = $package->current_status;
        if (! empty(config('customs.package_status_channels.'.$status))) {
            $channels = (array) config('customs.package_status_channels.'.$status);
        }

        foreach ($channels as $channel) {
            if ($channel === 'whatsapp'
                && ! app(WhatsAppCloudService::class)->configured()
                && app(SmsGatewayService::class)->configured()) {
                $channel = 'sms'; // SMS-first fallback
            }

            if ($channel === 'sms' && $customer->company && ! app(SmsMessagingGate::class)->allowed($customer->company)) {
                $channel = 'app';
            }

            $recipient = match ($channel) {
                'email' => $customer->email,
                'sms' => $customer->phone ?: $customer->whatsapp_number,
                'app' => $customer->email ?: ('customer:'.$customer->id),
                default => $customer->whatsapp_number ?: $customer->phone,
            };
            if ($channel !== 'app' && ! $recipient) {
                continue;
            }

            $isSms = $channel === 'sms';
            $message = $isSms ? $this->renderSmsMessage($package, $eventType, $locale) : $this->renderMessage($package, $eventType, $locale);
            $key = implode(':', [$package->company_id, $package->id, $eventType, $channel, $package->current_status, $locale]);
            $simulation = config('services.notifications.simulate', true);

            $notification = Notification::firstOrCreate(
                ['idempotency_key' => hash('sha256', $key)],
                [
                    'company_id' => $package->company_id,
                    'customer_id' => $customer->id,
                    'package_id' => $package->id,
                    'event_type' => $eventType,
                    'channel' => $channel,
                    'recipient' => $recipient,
                    'rendered_message' => $message,
                    'rendered_locale' => $locale,
                    'template_name' => $channel === 'whatsapp' ? config('services.whatsapp.templates.shipment_update', 'shipment_update') : null,
                    'template_data' => $channel === 'whatsapp' ? ['parameters' => [$message]] : null,
                    'delivery_status' => ($simulation || $channel === 'app') ? 'delivered' : 'queued',
                    'attempt_count' => ($simulation && $channel !== 'app') ? 1 : 0,
                    'sent_at' => ($simulation || $channel === 'app') ? now() : null,
                    'delivered_at' => ($simulation || $channel === 'app') ? now() : null,
                ]
            );
            if ($notification->wasRecentlyCreated && ! $simulation && in_array($channel, ['whatsapp', 'sms'], true)) {
                // Queued as the safety net and sent immediately: a status change
                // is news, and news that arrives a minute later is not news.
                app(NotificationDelivery::class)->deliver($notification);
            }
        }
    }

    private function localeFor(?Customer $customer): string
    {
        $locale = (string) ($customer?->preferred_locale ?? '');
        $allowed = array_keys((array) config('localization.locales', ['en' => []]));

        return in_array($locale, $allowed, true) ? $locale : (string) config('app.fallback_locale', 'en');
    }

    private function trans(string $locale, string $key, array $params = []): string
    {
        $value = Lang::has($key, $locale) ? trans($key, $params, $locale) : null;

        if (! is_string($value) || $value === $key) {
            $fallback = trans($key, $params, (string) config('app.fallback_locale', 'en'));
            $value = is_string($fallback) && $fallback !== $key ? $fallback : $key;
        }

        return (string) $value;
    }

    private function trackLink(?string $tracking = null): string
    {
        $domain = config('portals.customer_domain') ?: config('app.url', 'spanhaul.com');
        $domain = str_replace(['https://', 'http://'], '', $domain);
        $base = 'https://'.$domain.'/track';

        return $tracking ? $base.'?q='.urlencode($tracking) : $base;
    }

    private function renderMessage(Package $package, string $eventType, string $locale): string
    {
        $name = $package->customer?->name ?? 'Customer';
        $tracking = $package->courier_tracking_number ?: $package->internal_package_id;
        $weight = $package->actual_weight ? $package->actual_weight.' kg' : '—';
        $method = strtoupper((string) ($package->shipping_method ?: 'sea'));
        $date = now()->format('d M Y');
        $link = $this->trackLink($package->courier_tracking_number);

        // Try localized key first: notifications.package.{event}
        $key = "notifications.package.{$eventType}";
        if (Lang::has($key, $locale)) {
            return $this->trans($locale, $key, [
                'name' => $name,
                'tracking' => $tracking,
                'weight' => $weight,
                'method' => $method,
                'date' => $date,
                'link' => $link,
            ]);
        }

        // Fallback to legacy English for any untranslated event
        return match ($eventType) {
            'package_registered' => $this->trans($locale, 'notifications.package.package_registered', ['name' => $name, 'tracking' => $tracking, 'link' => $link]),
            'warehouse_receipt' => $this->trans($locale, 'notifications.package.warehouse_receipt', ['name' => $name, 'tracking' => $tracking, 'weight' => $weight, 'method' => $method, 'date' => $date, 'link' => $link]),
            'package_loaded' => $this->trans($locale, 'notifications.package.package_loaded', ['name' => $name, 'tracking' => $tracking, 'method' => $method, 'link' => $link]),
            'package_departed' => $this->trans($locale, 'notifications.package.package_departed', ['name' => $name, 'tracking' => $tracking, 'method' => $method, 'link' => $link]),
            'package_in_transit' => $this->trans($locale, 'notifications.package.package_in_transit', ['name' => $name, 'tracking' => $tracking, 'method' => $method, 'link' => $link]),
            'package_arrived' => $this->trans($locale, 'notifications.package.package_arrived', ['name' => $name, 'tracking' => $tracking, 'link' => $link]),
            'package_customs' => $this->trans($locale, 'notifications.package.package_customs', ['name' => $name, 'tracking' => $tracking, 'link' => $link]),
            'package_ready' => $this->trans($locale, 'notifications.package.package_ready', ['name' => $name, 'tracking' => $tracking, 'link' => $link]),
            'package_delivered' => $this->trans($locale, 'notifications.package.package_delivered', ['name' => $name, 'tracking' => $tracking, 'link' => $link]),
            default => "Hello {$name}, your package {$tracking} status is now ".str_replace('_', ' ', $package->current_status).". {$link}",
        };
    }

    private function renderSmsMessage(Package $package, string $eventType, string $locale): string
    {
        $name = $package->customer?->name ?? 'Customer';
        $tracking = $package->courier_tracking_number ?: $package->internal_package_id;
        $weight = $package->actual_weight ? $package->actual_weight.' kg' : '';
        $method = strtoupper((string) ($package->shipping_method ?: 'sea'));
        $link = $this->trackLink($package->courier_tracking_number);

        $key = "notifications.package.sms_{$eventType}";
        if (Lang::has($key, $locale)) {
            return $this->trans($locale, $key, [
                'name' => $name,
                'tracking' => $tracking,
                'weight' => $weight,
                'method' => $method,
                'link' => $link,
            ]);
        }

        return match ($eventType) {
            'package_registered' => $this->trans($locale, 'notifications.package.sms_package_registered', ['tracking' => $tracking, 'link' => $link]),
            'warehouse_receipt' => $this->trans($locale, 'notifications.package.sms_warehouse_receipt', ['tracking' => $tracking, 'weight' => $weight, 'link' => $link]),
            'package_loaded' => $this->trans($locale, 'notifications.package.sms_package_loaded', ['tracking' => $tracking, 'method' => $method, 'link' => $link]),
            'package_departed' => $this->trans($locale, 'notifications.package.sms_package_departed', ['tracking' => $tracking, 'method' => $method, 'link' => $link]),
            'package_in_transit' => $this->trans($locale, 'notifications.package.sms_package_in_transit', ['tracking' => $tracking, 'link' => $link]),
            'package_arrived' => $this->trans($locale, 'notifications.package.sms_package_arrived', ['tracking' => $tracking, 'link' => $link]),
            'package_customs' => $this->trans($locale, 'notifications.package.sms_package_customs', ['tracking' => $tracking, 'link' => $link]),
            'package_ready' => $this->trans($locale, 'notifications.package.sms_package_ready', ['tracking' => $tracking, 'link' => $link]),
            'package_delivered' => $this->trans($locale, 'notifications.package.sms_package_delivered', ['tracking' => $tracking, 'link' => $link]),
            default => "Hello {$name}, package {$tracking} is now ".str_replace('_', ' ', $package->current_status).". {$link}",
        };
    }
}
