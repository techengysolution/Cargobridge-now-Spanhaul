<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\ImporterPayment;
use App\Models\Notification;
use App\Models\User;
use App\Services\PaymentSettlementService;
use App\Services\PaystackService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImporterBillingAndPaystackTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private User $admin;

    private User $china;

    private User $ghana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::flush();
        $this->company = Company::firstOrFail();
        $this->customer = Customer::where('company_id', $this->company->id)->firstOrFail();
        $this->customer->update([
            'email' => 'importer@example.com',
            'preferred_channels' => ['whatsapp'],
            'communication_consent' => true,
        ]);
        $this->admin = User::where('company_id', $this->company->id)->where('role', 'company_admin')->firstOrFail();
        $this->china = User::create([
            'company_id' => $this->company->id,
            'name' => 'China Finance Viewer',
            'email' => 'china.finance@example.com',
            'password' => bcrypt('password'),
            'role' => 'china_warehouse',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->ghana = User::create([
            'company_id' => $this->company->id,
            'name' => 'Ghana Finance Officer',
            'email' => 'ghana.finance@example.com',
            'password' => bcrypt('password'),
            'role' => 'ghana_operations',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_live_paystack_key_stays_disabled_without_explicit_external_approval(): void
    {
        config([
            'services.paystack.enabled' => true,
            'services.paystack.live_approved' => false,
            'services.paystack.secret_key' => 'sk_live_not_yet_approved',
        ]);

        $this->assertFalse(app(PaystackService::class)->configured());
        config(['services.paystack.live_approved' => true]);
        $this->assertTrue(app(PaystackService::class)->configured());
    }

    public function test_company_settings_provide_the_real_customer_host_invite_link(): void
    {
        // A fresh per-share 24-hour invite becomes the link surfaced in Settings.
        $invite = CustomerInvite::issue($this->company);

        $this->actingAs($this->admin)->get(route('company.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Company')
                ->where('inviteUrl', route('customer.join.company', ['company' => $invite->company->slug, 'invite' => $invite->token]))
                ->where('paystack.enabled', false));

        $this->assertSame(config('portals.customer_domain'), parse_url(route('customer.join.company', ['company' => $invite->company->slug, 'invite' => $invite->token]), PHP_URL_HOST));
    }

    public function test_admin_and_ghana_can_send_bills_and_reminders_but_china_is_read_only(): void
    {
        $bill = $this->confirmedBill();

        $this->actingAs($this->china)
            ->post(route('consolidations.bill.send', $bill), ['bill_due_at' => now()->addWeek()->toDateString()])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post(route('consolidations.bill.send', $bill), ['bill_due_at' => now()->addWeek()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($bill->fresh()->bill_sent_at);
        $this->assertDatabaseHas('notifications', [
            'customer_id' => $this->customer->id,
            'consolidation_id' => $bill->id,
            'event_type' => 'payment_bill',
        ]);

        $this->travel(1)->day();
        $this->actingAs($this->ghana)
            ->post(route('consolidations.bill.remind', $bill))
            ->assertSessionHasNoErrors();
        $this->assertNotNull($bill->fresh()->last_payment_reminder_at);
        $this->assertDatabaseHas('notifications', [
            'consolidation_id' => $bill->id,
            'event_type' => 'payment_reminder',
        ]);

        $this->actingAs($this->ghana)
            ->put(route('consolidations.update', $bill), [
                'amount_paid' => 250,
                'payment_note' => 'Verified cash receipt GH-100',
            ])->assertSessionHasNoErrors();
        $this->assertSame('250.00', (string) $bill->fresh()->amount_paid);

        $this->actingAs($this->china)
            ->put(route('consolidations.update', $bill), ['amount_paid' => 500])
            ->assertForbidden();
        $this->assertSame('250.00', (string) $bill->fresh()->amount_paid);
    }

    public function test_all_company_roles_see_the_same_shared_payment_status(): void
    {
        $bill = $this->confirmedBill(['amount_paid' => 300]);

        foreach ([$this->admin, $this->china, $this->ghana] as $staff) {
            $this->actingAs($staff)->get(route('consolidations.show', $bill))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('settlement.paid', 300)
                    ->where('settlement.outstanding', 700)
                    ->where('settlement.status', 'part_paid'));
        }
    }

    public function test_company_admin_connects_a_verified_paystack_subaccount_without_storing_full_account_number(): void
    {
        $this->enablePaystack();
        Http::fake([
            'api.paystack.co/bank?*' => Http::response(['status' => true, 'data' => [
                ['name' => 'Test Bank Ghana', 'code' => '999'],
            ]]),
            'api.paystack.co/bank/resolve?*' => Http::response(['status' => true, 'data' => [
                'account_name' => 'SPANHAUL TEST COMPANY', 'account_number' => '0123456789',
            ]]),
            'api.paystack.co/subaccount' => Http::response(['status' => true, 'data' => [
                'subaccount_code' => 'ACCT_companytest', 'account_name' => 'SPANHAUL TEST COMPANY',
            ]]),
        ]);

        $this->actingAs($this->admin)->post(route('company.paystack.connect'), [
            'business_name' => 'Spanhaul Test Company',
            'bank_code' => '999',
            'account_number' => '0123456789',
            'confirm_account' => true,
        ])->assertSessionHasNoErrors();

        $company = $this->company->fresh();
        $this->assertSame('connected', $company->paystack_connection_status);
        $this->assertSame('test', $company->paystack_mode);
        $this->assertSame('ACCT_companytest', $company->paystack_subaccount_code);
        $this->assertSame('6789', $company->paystack_account_last4);
        $this->assertStringNotContainsString('0123456789', json_encode($company->getAttributes()));
    }

    public function test_paystack_checkout_and_signed_webhook_settle_once_to_the_company_bill(): void
    {
        $this->enablePaystack();
        $this->company->update([
            'paystack_subaccount_code' => 'ACCT_companytest',
            'paystack_connection_status' => 'connected',
            'paystack_mode' => 'test',
            'paystack_connected_at' => now(),
        ]);
        $bill = $this->confirmedBill();
        Http::fake(fn ($request) => Http::response(['status' => true, 'data' => [
            'authorization_url' => 'https://checkout.paystack.com/test-access',
            'access_code' => 'test-access',
            'reference' => $request['reference'],
        ]]));

        $digits = preg_replace('/\D+/', '', $this->customer->phone);
        $response = $this->withSession(['customer_phone_digits' => $digits])
            ->withHeader('X-Inertia', 'true')
            ->post(route('customer.bills.pay', $bill), ['email' => $this->customer->email]);
        $response->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://checkout.paystack.com/test-access');
        $this->withSession(['customer_phone_digits' => $digits])
            ->withHeader('X-Inertia', 'true')
            ->post(route('customer.bills.pay', $bill), ['email' => $this->customer->email])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.paystack.com/test-access');
        $this->assertDatabaseCount('importer_payments', 1);

        $payment = ImporterPayment::firstOrFail();
        $this->assertSame('1000.00', (string) $payment->amount);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/transaction/initialize')
            && $request['amount'] === 100000
            && $request['currency'] === 'GHS'
            && $request['subaccount'] === 'ACCT_companytest'
            && $request['bearer'] === 'subaccount'
            && $request['reference'] === $payment->reference);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 456789,
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => 100000,
                'currency' => 'GHS',
                'channel' => 'mobile_money',
                'paid_at' => now()->toIso8601String(),
                'subaccount' => ['subaccount_code' => 'ACCT_companytest'],
            ],
        ];
        $json = json_encode($payload);
        $signature = hash_hmac('sha512', $json, 'sk_test_spanhaul_paystack_secret');
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature];

        $this->call('POST', route('webhooks.paystack'), [], [], [], $headers, $json)->assertOk();
        $this->call('POST', route('webhooks.paystack'), [], [], [], $headers, $json)->assertOk();

        $this->assertSame('success', $payment->fresh()->status);
        $this->assertSame('1000.00', (string) $bill->fresh()->amount_paid);
        $this->assertSame('paid', $bill->fresh()->settlementStatus());
        $this->assertSame(1, Notification::where('event_type', 'payment_received')->where('consolidation_id', $bill->id)->count());

        $refundPayload = [
            'event' => 'refund.processed',
            'data' => [
                'status' => 'processed',
                'transaction_reference' => $payment->reference,
                'refund_reference' => 'RFND-test-400',
                'amount' => 40000,
                'currency' => 'GHS',
            ],
        ];
        $refundJson = json_encode($refundPayload);
        $refundHeaders = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $refundJson, 'sk_test_spanhaul_paystack_secret'),
        ];
        $this->call('POST', route('webhooks.paystack'), [], [], [], $refundHeaders, $refundJson)->assertOk();
        $this->call('POST', route('webhooks.paystack'), [], [], [], $refundHeaders, $refundJson)->assertOk();
        $this->assertSame('part_refunded', $payment->fresh()->status);
        $this->assertSame('400.00', (string) $payment->fresh()->refunded_amount);
        $this->assertSame('600.00', (string) $bill->fresh()->amount_paid);
        $this->assertSame('part_paid', $bill->fresh()->settlementStatus());
        $this->assertSame(1, Notification::where('event_type', 'payment_refunded')->where('consolidation_id', $bill->id)->count());

        // A late callback or duplicate success notification after a refund must
        // never add the original charge to the bill a second time.
        app(PaymentSettlementService::class)->settle(
            $payment->fresh(['company', 'customer', 'consolidation']),
            $payload['data'],
        );
        $this->assertSame('part_refunded', $payment->fresh()->status);
        $this->assertSame('600.00', (string) $bill->fresh()->amount_paid);

        $this->actingAs($this->admin)->put(route('consolidations.update', $bill), [
            'amount_paid' => 500,
            'payment_note' => 'Attempted correction',
        ])->assertSessionHasErrors('amount_paid');
        $this->assertSame('600.00', (string) $bill->fresh()->amount_paid);
    }

    public function test_invalid_or_mismatched_paystack_webhooks_cannot_change_a_balance(): void
    {
        $this->enablePaystack();
        $this->company->update(['paystack_subaccount_code' => 'ACCT_companytest', 'paystack_connection_status' => 'connected', 'paystack_mode' => 'test']);
        $bill = $this->confirmedBill();
        $payment = ImporterPayment::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'consolidation_id' => $bill->id,
            'reference' => 'SPH-MISMATCH',
            'amount' => 1000,
            'currency' => 'GHS',
            'status' => 'pending',
            'payer_email' => $this->customer->email,
        ]);
        $payload = ['event' => 'charge.success', 'data' => [
            'reference' => $payment->reference, 'status' => 'success', 'amount' => 100, 'currency' => 'GHS',
        ]];
        $json = json_encode($payload);

        $this->call('POST', route('webhooks.paystack'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'wrong',
        ], $json)->assertUnauthorized();
        $this->call('POST', route('webhooks.paystack'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $json, 'sk_test_spanhaul_paystack_secret'),
        ], $json)->assertOk();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('0.00', (string) $bill->fresh()->amount_paid);
    }

    private function confirmedBill(array $overrides = []): Consolidation
    {
        return Consolidation::create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'BILL-'.strtoupper(fake()->bothify('###??')),
            'total_cbm' => 2,
            'rate_per_cbm' => 500,
            'charge_amount' => 1000,
            'amount_paid' => 0,
            'currency' => 'GHS',
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'bill_due_at' => now()->addWeek(),
            'created_by' => $this->admin->id,
        ], $overrides));
    }

    private function enablePaystack(): void
    {
        config([
            'services.paystack.enabled' => true,
            'services.paystack.secret_key' => 'sk_test_spanhaul_paystack_secret',
            'services.paystack.base_url' => 'https://api.paystack.co',
            'services.paystack.fee_bearer' => 'subaccount',
        ]);
    }
}
