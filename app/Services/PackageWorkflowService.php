<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\StatusHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PackageWorkflowService
{
    public function createExpected(array $data): Package
    {
        return DB::transaction(function () use ($data): Package {
            $data['secure_token'] = (string) Str::uuid();
            $data['internal_package_id'] = $this->nextPackageId((int) $data['company_id']);
            $data['current_status'] = 'package_expected';
            $data['expected_at'] = now();

            $package = Package::create($data);
            $this->recordHistory($package, null, 'package_expected', 'Customer registration');
            $this->queueNotifications($package, 'package_registered');

            return $package;
        });
    }

    public function receive(Package $package, array $data): Package
    {
        return DB::transaction(function () use ($package, $data): Package {
            $previous = $package->current_status;
            $package->fill($data);
            $package->current_status = 'received_verified_china';
            $package->received_at = now();
            $package->received_by = Auth::id();
            $package->save();

            $this->recordHistory($package, $previous, $package->current_status, $package->warehouse?->name ?? 'China warehouse');
            $this->queueNotifications($package, 'warehouse_receipt');

            return $package->fresh(['customer', 'warehouse', 'histories']);
        });
    }

    /**
     * Mark a batch of already-registered packages as received from a pasted
     * packing list.
     *
     * Only the tracking number is needed: weight, dimensions, condition and
     * shelf location are filled in later against each package, so a warehouse
     * can clear a whole day's receipts in one action and customers hear about
     * it immediately.
     *
     * @param  iterable<Package>  $packages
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
                    // Physical inspection still pending — staff record it later.
                    'condition' => $package->condition ?: 'unverified',
                ]);

                $this->recordHistory(
                    $package,
                    $previous,
                    'received_verified_china',
                    $package->warehouse?->name ?? 'China warehouse',
                    'Received from packing list'
                );

                $received++;
            }

            return $received;
        });
    }

    /**
     * Record a change to a package's details without changing its status.
     * Keeps an audit trail of who edited what and when.
     */
    public function updateDetails(Package $package, array $data): Package
    {
        return DB::transaction(function () use ($package, $data): Package {
            $package->fill($data)->save();

            $this->recordHistory(
                $package,
                $package->current_status,
                $package->current_status,
                $package->warehouse?->name,
                'Package details updated'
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
            $this->recordHistory($package, $previous, $newStatus, $location, $note);
            if ($notify) {
                $this->queueNotifications($package, $eventType);
            }

            return $package->fresh();
        });
    }

    /**
     * Record cargo that physically arrived but no importer registered.
     *
     * It is still marked received — nothing that lands in the warehouse may
     * go unrecorded — but it has no customer yet. Staff match it to its
     * owner afterwards using the shipping mark.
     */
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
            $this->recordHistory($package, null, 'received_verified_china', $package->warehouse?->name ?? 'China warehouse', 'Received from packing list — awaiting importer match');

            return $package;
        });
    }

    /**
     * Match an unassigned package to its importer once staff know the owner,
     * then notify that importer their cargo has been received.
     */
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
                // Preserve a mark read from the physical carton. If staff are
                // assigning a blank record, start it with the company's
                // current operational receiver prefix.
                'shipping_mark' => $package->shipping_mark ?: $customer->currentShippingMark(),
            ]);
            $package->setRelation('customer', $customer);

            $this->recordHistory($package, $previous, 'received_verified_china', $package->warehouse?->name ?? 'China warehouse', 'Matched to importer '.$customer->name);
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
            $this->recordHistory($package, null, 'unidentified_package', $package->warehouse?->name ?? 'China warehouse');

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

    private function recordHistory(Package $package, ?string $previous, string $new, ?string $location = null, ?string $note = null): void
    {
        StatusHistory::create([
            'company_id' => $package->company_id,
            'package_id' => $package->id,
            'previous_status' => $previous,
            'new_status' => $new,
            'location' => $location,
            'note' => $note,
            'changed_by' => Auth::id(),
            'source' => Auth::check() ? 'staff' : 'customer',
            'created_at' => now(),
        ]);
    }

    private function queueNotifications(Package $package, string $eventType): void
    {
        $customer = $package->customer;
        if (! $customer || ! $customer->communication_consent) {
            return;
        }

        $channels = $customer->preferred_channels ?: ['whatsapp'];
        foreach ($channels as $channel) {
            if ($channel === 'whatsapp'
                && ! app(WhatsAppCloudService::class)->configured()
                && app(SmsGatewayService::class)->configured()) {
                $channel = 'sms'; // Owner policy: SMS takes priority over WhatsApp while Meta is not connected.
            }

            // Free-pilot SMS cap: once the allowance is used up and the company
            // is not upgraded, the update is delivered in-app instead of sent.
            if ($channel === 'sms' && $customer->company && ! app(SmsMessagingGate::class)->allowed($customer->company)) {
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

            $message = $channel === 'sms' ? $this->renderSmsMessage($package, $eventType) : $this->renderMessage($package, $eventType);
            $key = implode(':', [$package->company_id, $package->id, $eventType, $channel, $package->current_status]);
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
                    'template_name' => $channel === 'whatsapp' ? config('services.whatsapp.templates.shipment_update', 'shipment_update') : null,
                    'template_data' => $channel === 'whatsapp' ? ['parameters' => [$message]] : null,
                    'delivery_status' => ($simulation || $channel === 'app') ? 'delivered' : 'queued',
                    'attempt_count' => ($simulation && $channel !== 'app') ? 1 : 0,
                    'sent_at' => ($simulation || $channel === 'app') ? now() : null,
                    'delivered_at' => ($simulation || $channel === 'app') ? now() : null,
                ]
            );
            if ($notification->wasRecentlyCreated && ! $simulation && in_array($channel, ['whatsapp', 'sms'], true)) {
                SendNotificationJob::dispatch($notification->id);
            }
        }
    }

    private function renderMessage(Package $package, string $eventType): string
    {
        $name = $package->customer?->name ?? 'Customer';
        $tracking = $package->courier_tracking_number;

        return match ($eventType) {
            'package_registered' => "Hello {$name}, your expected package {$tracking} has been registered successfully. We will notify you after physical verification at our China warehouse.",
            'warehouse_receipt' => "Hello {$name}, your package {$tracking} was received and verified at our China warehouse on ".now()->format('d M Y').". Recorded weight: {$package->actual_weight} kg. Shipping method: ".strtoupper((string) $package->shipping_method).'.',
            default => "Hello {$name}, your package {$tracking} status is now ".str_replace('_', ' ', $package->current_status).'.',
        };
    }

    /** Single-segment SMS variant of the package messages (owner policy: SMS-first). */
    private function renderSmsMessage(Package $package, string $eventType): string
    {
        $name = $package->customer?->name ?? 'Customer';
        $tracking = $package->courier_tracking_number;
        // Owner rule: shared links prefill the tracking number, so a tap lands the
        // importer straight on their package instead of an empty search box.
        $link = $tracking
            ? 'https://'.config('portals.customer_domain').'/?q='.urlencode($tracking)
            : 'https://'.config('portals.customer_domain');

        return match ($eventType) {
            'package_registered' => "Hello {$name}, package {$tracking} registered. We'll update you after China checks. {$link}",
            'warehouse_receipt' => "Hello {$name}, package {$tracking} received at our China warehouse, {$package->actual_weight} kg. {$link}",
            default => "Hello {$name}, package {$tracking} is now ".str_replace('_', ' ', $package->current_status).". {$link}",
        };
    }
}
