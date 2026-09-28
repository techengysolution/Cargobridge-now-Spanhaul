<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Payment;
use App\Services\ActivityLogger;
use App\Services\UsageBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Subscription and payment records for one shipping company.
 *
 * Spanhaul collects money itself (mobile money, bank transfer) and an operator
 * records it here. There is no payment gateway: nothing in this controller
 * talks to a bank, so a mistake can always be corrected by voiding a payment.
 */
class OwnerBillingController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly UsageBillingService $billing,
    ) {}

    public function show(Request $request, Company $company): Response
    {
        $subscription = $company->subscription;

        $payments = $company->payments()
            ->with('recorder:id,name')
            ->latest('paid_on')
            ->latest('id')
            ->paginate(20);

        $validPayments = $company->payments()->where('is_void', false);

        $smsPilot = app(\App\Services\SmsMessagingGate::class)->pilotInfo($company);

        return Inertia::render('Owner/Companies/Billing', [
            // The same per-package read the company's own admin sees, so the
            // owner can check the arithmetic against what is invoiced.
            'platform' => app(\App\Services\PlatformCostService::class)->companySummary($company),
            'company' => $company->only(['id', 'name', 'slug', 'status', 'plan']),
            'smsPilot' => $smsPilot,
            'subscription' => $subscription?->only([
                'id', 'plan', 'currency', 'amount', 'billing_cycle', 'billing_start', 'renews_on', 'is_active', 'notes',
            ]),
            'billingStatus' => $subscription?->billingStatus() ?? 'not_billed',
            'payments' => $payments,
            'summary' => [
                'collected_total' => (float) (clone $validPayments)->sum('amount'),
                'collected_this_month' => (float) (clone $validPayments)
                    ->whereBetween('paid_on', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->sum('amount'),
                'voided_count' => $company->payments()->where('is_void', true)->count(),
                'payment_count' => (clone $validPayments)->count(),
            ],
            'usage' => $this->billing->portalPayload($company),
        ]);
    }

    /** Issue the usage statement for one monthly period (idempotent per period). */
    public function closeStatement(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate(['period_start' => ['required', 'date']]);

        $statement = $this->billing->closePeriod($company, Carbon::parse($data['period_start']), $request->user()->id);

        $this->activity->record('billing.usage_statement_issued', $statement,
            "Issued usage statement for {$company->name} ({$statement->period_start->format('M Y')}): "
            .number_format((float) $statement->total, 2).' '.$this->billing->currency()
            .', credits applied '.number_format((float) $statement->credits_applied, 2).'.',
            companyId: $company->id);

        return back()->with('success', __('Usage statement issued.'));
    }

    /** Record prepaid usage credit; the +10% bonus is added automatically. */
    public function storeTopup(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999'],
            'reference' => ['nullable', 'string', 'max:100'],
            'is_annual' => ['nullable', 'boolean'],
        ]);

        $annual = (bool) ($data['is_annual'] ?? false);
        $topup = $this->billing->recordTopup($company, (float) $data['amount'], $data['reference'] ?? null, $request->user()->id, $annual);

        $bonusNote = $topup->bonus > 0 ? ' (+'.number_format((float) $topup->bonus, 2).' bonus)' : '';
        $this->activity->record('billing.topup_recorded', $topup,
            'Recorded usage credit '.($annual ? 'annual prepay' : 'top-up').' of '.number_format((float) $topup->amount, 2).' '
            .$this->billing->currency().$bonusNote.' for '.$company->name.'.',
            companyId: $company->id);

        return back()->with('success', $annual ? 'Annual prepay recorded with the bonus applied.' : 'Credit top-up recorded.');
    }

    public function saveSubscription(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(OwnerCompanyController::PLANS)],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'quarterly', 'annual'])],
            'billing_start' => ['nullable', 'date'],
            'renews_on' => ['nullable', 'date', 'after_or_equal:billing_start'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Keeping companies.plan and the subscription plan in step avoids
            // the two disagreeing, which is what confuses a renewal review.
            'sync_plan' => ['boolean'],
        ]);

        $company->subscription()->updateOrCreate(
            ['company_id' => $company->id],
            [
                'plan' => $data['plan'],
                'amount' => $data['amount'],
                // Company billing is contracted in US dollars by policy, so
                // the currency is not an input.
                'currency' => 'USD',
                'billing_cycle' => $data['billing_cycle'],
                'billing_start' => $data['billing_start'] ?? null,
                'renews_on' => $data['renews_on'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => $data['notes'] ?? null,
            ],
        );

        if (! empty($data['sync_plan']) && $company->plan !== $data['plan']) {
            $company->update(['plan' => $data['plan']]);
        }

        $this->activity->record('billing.subscription_saved', $company,
            "Set {$company->name} to {$data['plan']} at ".number_format((float) $data['amount'], 2)." USD {$data['billing_cycle']}.");

        return back()->with('success', __('Subscription saved.'));
    }

    public function storePayment(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $payment = $company->payments()->create([
            ...$data,
            'currency' => 'USD',
            'recorded_by' => $request->user()->id,
        ]);

        $this->activity->record('billing.payment_recorded', $payment,
            "Recorded ".number_format((float) $data['amount'], 2)." USD from {$company->name}.");

        return back()->with('success', __('Payment recorded.'));
    }

    /**
     * Voiding keeps the record rather than deleting it, so the ledger always
     * explains itself. Toggling again restores it.
     */
    public function togglePayment(Request $request, Payment $payment): RedirectResponse
    {
        $payment->update(['is_void' => ! $payment->is_void]);

        $this->activity->record(
            $payment->is_void ? 'billing.payment_voided' : 'billing.payment_restored',
            $payment,
            ($payment->is_void ? 'Voided ' : 'Restored ').'payment #'.$payment->id
                .' ('.number_format((float) $payment->amount, 2).' '.$payment->currency.')'
                .' for '.($payment->company?->name ?? 'an unknown company').'.',
            companyId: $payment->company_id,
        );

        return back()->with('success', $payment->is_void ? 'Payment voided.' : 'Payment restored.');
    }
}
