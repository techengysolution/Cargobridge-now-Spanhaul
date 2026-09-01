<?php

namespace App\Http\Controllers;

use App\Models\ImporterPayment;
use App\Models\WebhookEvent;
use App\Services\PaymentSettlementService;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, PaystackService $paystack, PaymentSettlementService $settlements): JsonResponse
    {
        if (! $paystack->validSignature($request->getContent(), $request->header('X-Paystack-Signature'))) {
            return response()->json(['error' => 'Invalid Paystack signature.'], 401);
        }

        $payload = $request->json()->all();
        $type = (string) ($payload['event'] ?? '');
        $data = (array) ($payload['data'] ?? []);
        $reference = $type === 'refund.processed'
            ? (string) ($data['transaction_reference'] ?? '')
            : (string) ($data['reference'] ?? '');
        if (! in_array($type, ['charge.success', 'refund.processed'], true) || $reference === '') {
            return response()->json(['received' => true]);
        }

        $eventReference = (string) ($data['refund_reference'] ?? $data['id'] ?? hash('sha256', $request->getContent()));
        $event = WebhookEvent::firstOrCreate(
            ['event_key' => "paystack:{$type}:{$eventReference}"],
            ['provider' => 'paystack', 'payload' => [
                'event' => $type,
                'reference' => $reference,
                'provider_event_id' => $eventReference,
                'status' => $data['status'] ?? null,
                'amount' => $data['amount'] ?? null,
                'currency' => $data['currency'] ?? null,
            ]],
        );
        if (! $event->wasRecentlyCreated) {
            return response()->json(['received' => true]);
        }

        $payment = ImporterPayment::withoutGlobalScopes()
            ->with(['company', 'customer', 'consolidation'])
            ->where('reference', $reference)
            ->first();
        if (! $payment) {
            $event->update(['processed_at' => now()]);

            return response()->json(['received' => true]);
        }

        try {
            $type === 'charge.success'
                ? $settlements->settle($payment, $data)
                : $settlements->refund($payment, $data);
            $event->update(['processed_at' => now()]);
        } catch (Throwable) {
            logger()->warning('A signed Paystack event did not match its Spanhaul payment.', [
                'event_type' => $type,
                'payment_id' => $payment->id,
            ]);
        }

        return response()->json(['received' => true]);
    }
}
