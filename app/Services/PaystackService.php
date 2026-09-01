<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\ImporterPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaystackService
{
    public function configured(): bool
    {
        $key = (string) config('services.paystack.secret_key');

        return (bool) config('services.paystack.enabled')
            && str_starts_with($key, 'sk_')
            && (! str_starts_with($key, 'sk_live_') || (bool) config('services.paystack.live_approved'));
    }

    public function mode(): string
    {
        if (! $this->configured()) {
            return 'disabled';
        }

        return str_starts_with((string) config('services.paystack.secret_key'), 'sk_live_') ? 'live' : 'test';
    }

    /** @return array<int, array{code:string,name:string}> */
    public function banks(): array
    {
        if (! $this->configured()) {
            return [];
        }

        return Cache::remember('paystack.ghana-banks', now()->addDay(), function (): array {
            $data = $this->request()->get('/bank', [
                'country' => 'ghana',
                'currency' => 'GHS',
                'perPage' => 100,
            ])->throw()->json('data', []);

            return collect($data)
                ->map(fn (array $bank) => ['code' => (string) $bank['code'], 'name' => (string) $bank['name']])
                ->sortBy('name')->values()->all();
        });
    }

    /**
     * Verify the account and create a zero-platform-fee settlement subaccount.
     * The full account number is sent to Paystack once and is never persisted.
     *
     * @return array{subaccount_code:string,account_name:string}
     */
    public function createSubaccount(Company $company, string $businessName, string $bankCode, string $accountNumber): array
    {
        $this->ensureConfigured();

        $resolved = $this->request()->get('/bank/resolve', [
            'account_number' => $accountNumber,
            'bank_code' => $bankCode,
        ])->throw()->json('data', []);

        $response = $this->request()->post('/subaccount', [
            'business_name' => $businessName,
            'bank_code' => $bankCode,
            'account_number' => $accountNumber,
            'percentage_charge' => 0,
            'description' => "Importer shipping payments for {$company->name} through Spanhaul",
            'primary_contact_email' => $company->contact_email,
            'primary_contact_name' => $company->contact_name,
            'primary_contact_phone' => $company->contact_phone,
        ])->throw()->json('data', []);

        $code = (string) ($response['subaccount_code'] ?? '');
        $accountName = (string) ($resolved['account_name'] ?? $response['account_name'] ?? '');
        if ($code === '' || $accountName === '') {
            throw new RuntimeException('Paystack did not return a verified settlement account.');
        }

        return ['subaccount_code' => $code, 'account_name' => $accountName];
    }

    /** @return array{authorization_url:string,access_code:string,reference:string} */
    public function initialize(ImporterPayment $payment, Consolidation $consolidation, string $callbackUrl): array
    {
        $this->ensureConfigured();
        $subaccount = (string) $consolidation->company?->paystack_subaccount_code;
        if ($subaccount === ''
            || $consolidation->company?->paystack_connection_status !== 'connected'
            || $consolidation->company?->paystack_mode !== $this->mode()) {
            throw new RuntimeException('This shipping company has not connected a settlement account for the active Paystack mode.');
        }

        $response = $this->request()->post('/transaction/initialize', [
            'email' => $payment->payer_email,
            'amount' => (int) round((float) $payment->amount * 100),
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'callback_url' => $callbackUrl,
            'subaccount' => $subaccount,
            'bearer' => config('services.paystack.fee_bearer', 'subaccount'),
            'metadata' => [
                'spanhaul_payment_id' => $payment->id,
                'consolidation_id' => $consolidation->id,
                'company_id' => $consolidation->company_id,
                'customer_id' => $consolidation->customer_id,
                'bill_reference' => $consolidation->reference,
            ],
        ])->throw()->json('data', []);

        if (blank($response['authorization_url'] ?? null) || ! hash_equals($payment->reference, (string) ($response['reference'] ?? ''))) {
            throw new RuntimeException('Paystack did not return the expected payment checkout reference.');
        }

        return [
            'authorization_url' => (string) $response['authorization_url'],
            'access_code' => (string) ($response['access_code'] ?? ''),
            'reference' => (string) $response['reference'],
        ];
    }

    public function verify(string $reference): array
    {
        $this->ensureConfigured();

        return (array) $this->request()->get('/transaction/verify/'.rawurlencode($reference))->throw()->json('data', []);
    }

    public function validSignature(string $payload, ?string $signature): bool
    {
        $secret = (string) config('services.paystack.secret_key');
        if ($secret === '' || blank($signature)) {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $payload, $secret), (string) $signature);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.paystack.base_url'), '/'))
            ->withToken((string) config('services.paystack.secret_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->retry(2, 300, throw: false);
    }

    private function ensureConfigured(): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Paystack payments are not enabled yet.');
        }
    }
}
