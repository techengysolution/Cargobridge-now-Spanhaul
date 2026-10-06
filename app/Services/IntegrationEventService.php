<?php

namespace App\Services;

use App\Models\Consolidation;
use App\Models\ImporterPayment;
use App\Models\IntegrationEvent;
use App\Models\StatusHistory;

/**
 * Captures integration-relevant state changes into the outbox (slice 3).
 *
 * The whole point is that this is called from the state change itself,
 * inside its transaction — never from a controller after the fact, and
 * never "near" a webhook. The single choke point for package and batch
 * status changes is the StatusHistory row: every status change in the
 * system writes one, and the model's created hook calls fromStatusHistory().
 * If the state change rolls back, the hook's row rolls back with it.
 *
 * The only other capture site is charge confirmation, which has no
 * StatusHistory row: PaymentSettlementService calls chargeConfirmed()
 * inside its settlement transaction.
 *
 * Nothing here delivers anything. Delivery is the dispatcher's job
 * (slice 4); until then rows simply accumulate with dispatched_at null.
 */
class IntegrationEventService
{
    public const PACKAGE_RECEIVED = 'package.received';
    public const PACKAGE_STATUS_CHANGED = 'package.status_changed';
    public const BATCH_LOADED = 'batch.loaded';
    public const SHIPMENT_DEPARTED = 'shipment.departed';
    public const SHIPMENT_ARRIVED = 'shipment.arrived';
    public const CHARGE_CONFIRMED = 'charge.confirmed';

    /** The status a package reaches when it is received at the China warehouse. */
    private const RECEIVED_STATUSES = ['received_verified_china'];

    /** Batch status → the event customers subscribe to for it. */
    private const BATCH_STATUS_EVENTS = [
        'loaded' => self::BATCH_LOADED,
        'departed_china' => self::SHIPMENT_DEPARTED,
        'arrived_ghana' => self::SHIPMENT_ARRIVED,
    ];

    /**
     * The StatusHistory choke point. Edit-audit rows (previous == new, e.g.
     * the customer portal's tracking-number correction) are not changes and
     * produce no event.
     */
    public function fromStatusHistory(StatusHistory $history): void
    {
        if ($history->previous_status === $history->new_status) {
            return;
        }

        if ($history->shipment_batch_id !== null) {
            $this->fromBatchHistory($history);
        } elseif ($history->package_id !== null) {
            $this->fromPackageHistory($history);
        }
    }

    public function fromPackageHistory(StatusHistory $history): void
    {
        $package = $history->package;

        if ($package === null) {
            return; // the package is gone; the row outlived its aggregate
        }

        $this->publish(
            self::PACKAGE_STATUS_CHANGED,
            $history->company_id,
            packageId: $package->id,
            idempotencyKey: "pkg-status:{$history->id}",
            payload: [
                'internal_id' => $package->internal_package_id,
                'tracking_number' => $package->courier_tracking_number,
                'from' => $history->previous_status,
                'to' => $history->new_status,
                'location' => $history->location,
                'at' => $history->created_at?->toIso8601String(),
            ],
        );

        // A semantic event on top of the generic one: this is the moment the
        // cargo physically arrived and was verified.
        if (in_array($history->new_status, self::RECEIVED_STATUSES, true)) {
            $this->publish(
                self::PACKAGE_RECEIVED,
                $history->company_id,
                packageId: $package->id,
                idempotencyKey: "pkg-received:{$history->id}",
                payload: [
                    'internal_id' => $package->internal_package_id,
                    'tracking_number' => $package->courier_tracking_number,
                    'status' => $history->new_status,
                    'location' => $history->location,
                    'at' => $history->created_at?->toIso8601String(),
                ],
            );
        }
    }

    private function fromBatchHistory(StatusHistory $history): void
    {
        $eventType = self::BATCH_STATUS_EVENTS[$history->new_status] ?? null;

        if ($eventType === null) {
            return; // scheduled/loading/closed etc. are not customer events
        }

        $batch = $history->batch;

        if ($batch === null) {
            return;
        }

        $this->publish(
            $eventType,
            $history->company_id,
            shipmentBatchId: $batch->id,
            idempotencyKey: "batch:{$history->id}:{$history->new_status}",
            payload: [
                'reference' => $batch->reference,
                'method' => $batch->shipping_method,
                'from' => $history->previous_status,
                'to' => $history->new_status,
                'origin' => $batch->origin,
                'destination' => $batch->destination,
                'at' => $history->created_at?->toIso8601String(),
            ],
        );
    }

    /**
     * A Paystack charge was confirmed against a bill. Called inside the
     * settlement transaction, once per payment (settle() is idempotent and
     * only reaches this line when the payment actually transitions).
     */
    public function chargeConfirmed(ImporterPayment $payment, ?Consolidation $bill = null): void
    {
        $this->publish(
            self::CHARGE_CONFIRMED,
            $payment->company_id,
            consolidationId: $payment->consolidation_id,
            idempotencyKey: "charge-confirmed:{$payment->id}",
            payload: [
                'payment_reference' => $payment->reference,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'bill_reference' => ($bill ?? $payment->consolidation)?->reference,
                'paid_at' => ($payment->paid_at ?? now())->toIso8601String(),
            ],
        );
    }

    /**
     * Write the outbox row, replay-safe: the same idempotency key can never
     * produce two rows. Joins whatever transaction the caller is in.
     *
     * @param  array<string, mixed>  $payload
     */
    public function publish(
        string $eventType,
        int $companyId,
        ?int $packageId = null,
        ?int $shipmentBatchId = null,
        ?int $consolidationId = null,
        string $idempotencyKey = '',
        array $payload = [],
    ): IntegrationEvent {
        return IntegrationEvent::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'event_type' => $eventType,
                'company_id' => $companyId,
                'package_id' => $packageId,
                'shipment_batch_id' => $shipmentBatchId,
                'consolidation_id' => $consolidationId,
                'payload' => $payload,
                'created_at' => now(),
            ],
        );
    }
}
