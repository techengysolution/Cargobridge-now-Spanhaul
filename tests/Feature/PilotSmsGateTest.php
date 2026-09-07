<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Services\CustomerNotificationService;
use App\Services\SmsMessagingGate;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The free-pilot SMS allowance.
 *
 * Every company starts on a one-month pilot with a fixed number of free
 * business-update SMS. Once those are used up — or the month ends — and the
 * company is not on a paid plan, SMS is switched off and customer updates are
 * delivered in-app instead, until the account is upgraded. Login/OTP codes are
 * never counted or capped, so sign-in keeps working.
 */
class PilotSmsGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        // Force the default channel to SMS so the gate is what decides the fallback.
        config(['services.notifications.default_channels' => ['sms']]);
    }

    private function company(): Company
    {
        return Company::firstOrFail();
    }

    public function test_a_free_pilot_company_can_send_sms_within_the_window(): void
    {
        $company = $this->company();
        $company->update(['activated_at' => now()->subDays(2)]);

        $this->assertTrue(app(SmsMessagingGate::class)->allowed($company));
        $this->assertFalse(app(SmsMessagingGate::class)->pilotInfo($company)['app_only']);
    }

    public function test_sms_switches_off_once_the_pilot_window_ends(): void
    {
        $company = $this->company();
        // Activated long enough ago that the 30-day pilot has lapsed.
        $company->update(['activated_at' => now()->subDays(60)]);

        $this->assertFalse(app(SmsMessagingGate::class)->allowed($company));
        $this->assertTrue(app(SmsMessagingGate::class)->pilotInfo($company)['app_only']);
    }

    public function test_sms_switches_off_when_the_free_allowance_is_used_up(): void
    {
        $free = (int) config('billing.pilot.free_sms', 50);
        $company = $this->company();
        $company->update(['activated_at' => now()->subDays(2)]);
        $customer = Customer::firstOrFail();

        for ($i = 0; $i < $free; $i++) {
            Notification::create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'channel' => 'sms',
                'event_type' => 'warehouse_receipt',
                'idempotency_key' => 'pilot-seed-'.$i,
                'recipient' => '0240000001',
                'rendered_message' => 'Test message',
                'created_at' => now(),
            ]);
        }

        $this->assertFalse(app(SmsMessagingGate::class)->allowed($company));
        $info = app(SmsMessagingGate::class)->pilotInfo($company);
        $this->assertSame($free, $info['free_limit']);
        $this->assertSame($free, $info['used']);
        $this->assertSame(0, $info['remaining']);
        $this->assertTrue($info['app_only']);
    }

    public function test_login_codes_do_not_count_toward_the_free_allowance(): void
    {
        $company = $this->company();
        $company->update(['activated_at' => now()->subDays(2)]);

        Notification::create([
            'company_id' => $company->id,
            'customer_id' => Customer::firstOrFail()->id,
            'channel' => 'sms',
            'event_type' => 'customer_login_code',
            'idempotency_key' => 'login-code-1',
            'recipient' => '0240000002',
            'rendered_message' => 'Your code: 123456',
            'created_at' => now(),
        ]);

        $info = app(SmsMessagingGate::class)->pilotInfo($company);
        $this->assertSame(0, $info['used']);
        $this->assertTrue(app(SmsMessagingGate::class)->allowed($company));
    }

    public function test_an_active_subscription_turns_sms_back_on_even_after_the_pilot_window(): void
    {
        $company = $this->company();
        $company->update(['activated_at' => now()->subDays(90)]);

        CompanySubscription::create([
            'company_id' => $company->id,
            'plan' => 'pro',
            'currency' => 'GHS',
            'amount' => 0,
            'billing_cycle' => 'monthly',
            'is_active' => true,
            'renews_on' => now()->addMonth(),
        ]);

        $this->assertTrue(app(SmsMessagingGate::class)->allowed($company));
        $this->assertFalse(app(SmsMessagingGate::class)->pilotInfo($company)['app_only']);
    }

    public function test_customer_updates_deliver_in_app_when_sms_is_capped(): void
    {
        Queue::fake();
        $company = $this->company();
        $company->update(['activated_at' => now()->subDays(60)]); // SMS denied

        $customer = Customer::firstOrFail();
        $customer->update(['preferred_channels' => null, 'phone' => '0240000009', 'communication_consent' => true]);
        $package = Package::where('customer_id', $customer->id)->firstOrFail();

        $sent = app(CustomerNotificationService::class)->sendBulkReceipt(collect([$package]));

        $this->assertSame(1, $sent);
        $notification = Notification::where('customer_id', $customer->id)
            ->where('event_type', 'warehouse_receipt')
            ->where('channel', 'app')
            ->latest('id')->firstOrFail();
        $this->assertSame('app', $notification->channel);
        $this->assertSame('delivered', $notification->delivery_status);
        $this->assertSame($customer->email ?: ('customer:'.$customer->id), $notification->recipient);
        Queue::assertNothingPushed(); // the app fallback queues no SMS job
    }

    public function test_a_paid_plan_name_the_company_is_on_uncaps_sms(): void
    {
        config(['billing.pilot.paid_plans' => ['pro']]);
        $company = $this->company();
        $company->update(['activated_at' => now()->subDays(90), 'plan' => 'pro']);

        $this->assertTrue(app(SmsMessagingGate::class)->allowed($company));
    }
}
