<?php

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\ImporterPayment;
use App\Services\ActivityLogger;
use App\Services\PaymentSettlementService;
use App\Services\PaystackService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ImporterPaymentController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function initialize(Request $request, Consolidation $consolidation, PaystackService $paystack): Response
    {
        $customerIds = $request->attributes->get('portal_customers')->pluck('id');
        abort_unless($customerIds->contains($consolidation->customer_id), 403);

        if ($consolidation->status !== 'confirmed' || (float) $consolidation->outstandingAmount() <= 0) {
            throw ValidationException::withMessages(['payment' => 'This bill has no outstanding amount to pay.']);
        }
        if ($consolidation->currency !== 'GHS') {
            throw ValidationException::withMessages(['payment' => 'Online payment is available only for cedi bills. Contact the shipping company for this bill.']);
        }
        if (! $paystack->configured()
            || $consolidation->company?->paystack_connection_status !== 'connected'
            || $consolidation->company?->paystack_mode !== $paystack->mode()) {
            throw ValidationException::withMessages(['payment' => 'Secure online payment is coming soon for this shipping company. Your bill and balance remain visible here.']);
        }

        $email = $consolidation->customer->email;
        $data = $request->validate([
            'email' => [$email ? 'nullable' : 'required', 'nullable', 'email:rfc', 'max:255'],
        ]);
        $email = $email ?: $data['email'];
        if (! $consolidation->customer->email) {
            $consolidation->customer->update(['email' => $email]);
        }

        // One active Paystack checkout per bill prevents two phones from
        // paying the same outstanding balance at the same time.
        $payment = ImporterPayment::withoutGlobalScopes()->firstOrCreate(
            ['checkout_key' => "consolidation:{$consolidation->id}"],
            [
                'company_id' => $consolidation->company_id,
                'customer_id' => $consolidation->customer_id,
                'consolidation_id' => $consolidation->id,
                'reference' => 'SPH-'.strtoupper(Str::random(20)),
                'amount' => $consolidation->outstandingAmount(),
                'currency' => $consolidation->currency,
                'status' => 'pending',
                'payer_email' => $email,
            ],
        );
        if (! $payment->wasRecentlyCreated) {
            if ($payment->status === 'pending' && filled($payment->authorization_url)) {
                return Inertia::location($payment->authorization_url);
            }

            throw ValidationException::withMessages(['payment' => 'A checkout is already opening for this bill. Wait a moment, then try again.']);
        }

        try {
            $checkout = $paystack->initialize($payment, $consolidation, route('payments.paystack.callback'));
            $payment->update([
                'authorization_url' => $checkout['authorization_url'],
                'access_code' => $checkout['access_code'],
            ]);
        } catch (RequestException|RuntimeException) {
            logger()->warning('Checkout could not be started.', ['payment_id' => $payment->id]);
            $payment->update(['status' => 'failed', 'checkout_key' => null, 'failure_reason' => 'Checkout could not be opened.']);
            throw ValidationException::withMessages(['payment' => 'Checkout could not be opened. No payment was taken; please try again.']);
        }

        $this->activity->record(
            'importer_payment.started',
            $payment,
            "Started Paystack checkout for {$consolidation->reference}.",
            ['amount' => (float) $payment->amount, 'currency' => $payment->currency],
            companyId: $payment->company_id,
        );

        return Inertia::location($checkout['authorization_url']);
    }

    public function callback(Request $request, PaystackService $paystack, PaymentSettlementService $settlements): RedirectResponse
    {
        $reference = (string) $request->query('reference');
        $payment = ImporterPayment::withoutGlobalScopes()->with(['company', 'customer', 'consolidation'])->where('reference', $reference)->first();
        if (! $payment) {
            return redirect()->route('customer.login')->with('error', __('That payment reference was not recognised.'));
        }

        try {
            $providerData = $paystack->verify($reference);
            if (in_array((string) ($providerData['status'] ?? ''), ['failed', 'abandoned', 'reversed'], true)) {
                $payment->update([
                    'status' => 'failed',
                    'checkout_key' => null,
                    'failure_reason' => 'This checkout was not completed.',
                ]);
            }
            $settlements->settle($payment, $providerData);

            return redirect()->route('customer.dashboard')->with('success', __('Payment confirmed. Your China and Ghana shipping teams can now see the updated status.'));
        } catch (Throwable) {
            logger()->warning('The payment could not be confirmed.', ['payment_id' => $payment->id]);

            return redirect()->route('customer.dashboard')->with('error', __('This payment has not been confirmed yet. Your balance has not been changed.'));
        }
    }
}
