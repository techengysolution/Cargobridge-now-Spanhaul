<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\PaystackService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CompanyPaystackController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function connect(Request $request, PaystackService $paystack): RedirectResponse
    {
        abort_unless($request->user()->role === 'company_admin', 403);
        if (! $paystack->configured()) {
            throw ValidationException::withMessages([
                'account_number' => 'Paystack onboarding is not open yet. The platform operator must enable the verified integration first.',
            ]);
        }

        try {
            $banks = $paystack->banks();
            $data = $request->validate([
                'business_name' => ['required', 'string', 'max:100'],
                'bank_code' => ['required', Rule::in(array_column($banks, 'code'))],
                'account_number' => ['required', 'digits_between:6,20'],
                'confirm_account' => ['accepted'],
            ]);
            $result = $paystack->createSubaccount(
                $request->user()->company,
                $data['business_name'],
                $data['bank_code'],
                $data['account_number'],
            );
        } catch (RequestException|RuntimeException) {
            logger()->warning('Paystack settlement-account verification failed.');
            throw ValidationException::withMessages([
                'account_number' => 'Paystack could not verify this settlement account. Check the bank and account number, then try again.',
            ]);
        }

        $bankName = collect($banks)->firstWhere('code', $data['bank_code'])['name'] ?? $data['bank_code'];
        $company = $request->user()->company;
        $company->update([
            'paystack_subaccount_code' => $result['subaccount_code'],
            'paystack_business_name' => $data['business_name'],
            'paystack_bank_code' => $data['bank_code'],
            'paystack_bank_name' => $bankName,
            'paystack_account_name' => $result['account_name'],
            'paystack_account_last4' => substr($data['account_number'], -4),
            'paystack_connection_status' => 'connected',
            'paystack_mode' => $paystack->mode(),
            'paystack_connected_at' => now(),
        ]);

        $this->activity->record(
            'paystack.subaccount_connected',
            $company,
            "Connected Paystack settlement for {$company->name} to {$result['account_name']} at {$bankName}.",
            ['account_last4' => substr($data['account_number'], -4), 'mode' => $paystack->mode()],
            companyId: $company->id,
        );

        return back()->with('success', __('Paystack verified the settlement account. Importer payments will settle directly to this company account when online payments go live.'));
    }
}
