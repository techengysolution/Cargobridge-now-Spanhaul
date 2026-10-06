<?php

namespace App\Services;

use App\Models\Consolidation;
use App\Models\ImporterPayment;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PaymentSettlementService
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly CustomerNotificationService $notifications,
    ) {}

    public function settle(ImporterPayment $payment, array $providerData): ImporterPayment
    {
        $reference = (string) ($providerData['reference'] ?? '');
        $status = (string) ($providerData['status'] ?? '');
        $currency = strtoupper((string) ($providerData['currency'] ?? ''));
        $amountMinor = (int) ($providerData['amount'] ?? 0);
        $expectedMinor = (int) round((float) $payment->amount * 100);

        if ($reference !== $payment->reference || $status !== 'success' || $currency !== $payment->currency || $amountMinor !== $expectedMinor) {
            throw new RuntimeException('Paystack confirmation did not match the bill payment.');
        }

        $providerSubaccount = (string) data_get($providerData, 'subaccount.subaccount_code', '');
        $expectedSubaccount = (string) $payment->company?->paystack_subaccount_code;
        if ($providerSubaccount !== '' && ! hash_equals($expectedSubaccount, $providerSubaccount)) {
            throw new RuntimeException('Paystack confirmed a different settlement account.');
        }

        $wasSettled = false;
        $payment = DB::transaction(function () use ($payment, $providerData, &$wasSettled): ImporterPayment {
            $locked = ImporterPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            if (in_array($locked->status, ['success', 'part_refunded', 'refunded'], true)) {
                return $locked;
            }

            $consolidation = Consolidation::withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->consolidation_id);
            $charge = $consolidation->finalCharge();
            if ($charge === null) {
                throw new RuntimeException('The confirmed bill no longer has a charge.');
            }

            $newPaid = min($charge, round((float) $consolidation->amount_paid + (float) $locked->amount, 2));
            $consolidation->update([
                'amount_paid' => $newPaid,
                'last_payment_at' => now(),
                'paid_at' => $newPaid >= $charge ? now() : null,
                'payment_note' => trim(implode("\n", array_filter([
                    $consolidation->payment_note,
                    "Paystack {$locked->reference}: ".number_format((float) $locked->amount, 2).' '.$locked->currency,
                ]))),
            ]);

            $locked->update([
                'provider_reference' => (string) ($providerData['id'] ?? $locked->reference),
                'status' => 'success',
                'checkout_key' => null,
                'channel' => (string) ($providerData['channel'] ?? 'paystack'),
                'provider_payload' => [
                    'id' => $providerData['id'] ?? null,
                    'reference' => $providerData['reference'] ?? null,
                    'amount' => $providerData['amount'] ?? null,
                    'currency' => $providerData['currency'] ?? null,
                    'status' => $providerData['status'] ?? null,
                    'channel' => $providerData['channel'] ?? null,
                    'paid_at' => $providerData['paid_at'] ?? null,
                    'subaccount_code' => data_get($providerData, 'subaccount.subaccount_code'),
                ],
                'paid_at' => now(),
                'failure_reason' => null,
            ]);
            $wasSettled = true;

            // The integration event joins THIS transaction: if the
            // settlement rolls back, no charge.confirmed is left behind.
            app(IntegrationEventService::class)->chargeConfirmed($locked, $consolidation);

            return $locked->fresh(['company', 'customer', 'consolidation']);
        });

        if ($wasSettled) {
            $this->activity->record(
                'importer_payment.received',
                $payment,
                "Received {$payment->currency} ".number_format((float) $payment->amount, 2)." by Paystack for {$payment->consolidation->reference}.",
                ['gateway_reference' => $payment->reference],
                companyId: $payment->company_id,
            );
            $this->notifications->sendPaymentReceipt($payment);
        }

        return $payment;
    }

    public function refund(ImporterPayment $payment, array $providerData): ImporterPayment
    {
        $reference = (string) ($providerData['transaction_reference'] ?? '');
        $status = (string) ($providerData['status'] ?? '');
        $currency = strtoupper((string) ($providerData['currency'] ?? ''));
        $amount = round((int) ($providerData['amount'] ?? 0) / 100, 2);
        if ($reference !== $payment->reference || $status !== 'processed' || $currency !== $payment->currency || $amount <= 0) {
            throw new RuntimeException('Paystack refund did not match the original bill payment.');
        }

        $payment = DB::transaction(function () use ($payment, $providerData, $amount): ImporterPayment {
            $locked = ImporterPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($locked->status, ['success', 'part_refunded', 'refunded'], true)) {
                throw new RuntimeException('Only a successful payment can be refunded.');
            }
            $newRefunded = round((float) $locked->refunded_amount + $amount, 2);
            if ($newRefunded > (float) $locked->amount) {
                throw new RuntimeException('Paystack refund exceeds the original payment.');
            }

            $consolidation = Consolidation::withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->consolidation_id);
            $newPaid = max(0, round((float) $consolidation->amount_paid - $amount, 2));
            $consolidation->update([
                'amount_paid' => $newPaid,
                // A refund is money moving too: the date should say when the
                // balance last changed, not when it was last topped up.
                'last_payment_at' => now(),
                'paid_at' => $newPaid >= (float) $consolidation->finalCharge() ? $consolidation->paid_at : null,
                'payment_note' => trim(implode("\n", array_filter([
                    $consolidation->payment_note,
                    "Paystack refund for {$locked->reference}: ".number_format($amount, 2).' '.$locked->currency,
                ]))),
            ]);
            $locked->update([
                'status' => $newRefunded >= (float) $locked->amount ? 'refunded' : 'part_refunded',
                'refunded_amount' => $newRefunded,
                'refund_reference' => (string) ($providerData['refund_reference'] ?? ''),
                'refunded_at' => now(),
            ]);

            return $locked->fresh(['company', 'customer', 'consolidation']);
        });

        $this->activity->record(
            'importer_payment.refunded',
            $payment,
            "Paystack processed a {$payment->currency} ".number_format($amount, 2)." refund for {$payment->consolidation->reference}.",
            ['gateway_reference' => $payment->reference],
            companyId: $payment->company_id,
        );
        $this->notifications->sendRefundReceipt($payment, $amount);

        return $payment;
    }
}
