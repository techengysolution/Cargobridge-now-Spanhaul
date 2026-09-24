<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\CreditTopup;
use App\Models\Customer;
use App\Models\Package;
use App\Models\SmsGatewayBalance;
use App\Models\User;
use App\Services\MoneySafetyService;
use App\Services\SmsGatewayService;
use App\Services\SystemMonitor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Money safety: the two warnings that stop money quietly leaking away.
 *
 * 1. The SMS account running dry — importer updates then fail silently, and
 *    the first anyone hears about it is a phone call from an angry importer.
 * 2. A company's prepaid credit running out — discovered at invoice time.
 *
 * These tests pin the behaviour that matters: who is warned, when, and that
 * the warnings never fire on a healthy account.
 */
class MoneySafetyWarningsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        // A configured gateway and fixed warning lines, so these tests never
        // depend on whatever .env happens to hold.
        config([
            'services.sms.provider' => 'arkesel',
            'services.sms.api_key' => 'test-key-not-a-credential',
            'services.sms.balance_warning' => 200,
            'services.sms.balance_critical' => 50,
        ]);
    }

    private function company(): Company
    {
        return Company::firstOrFail();
    }

    private function admin(Company $company): User
    {
        return User::create([
            'company_id' => $company->id,
            'name' => 'Owner Admin',
            'email' => 'admin.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => 'company_admin',
            'email_verified_at' => now(),
        ]);
    }

    private function warehouseStaff(Company $company): User
    {
        return User::create([
            'company_id' => $company->id,
            'name' => 'Warehouse',
            'email' => 'wh.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => 'china_warehouse',
            'email_verified_at' => now(),
        ]);
    }

    // ------------------------------------------------- balance bookkeeping

    public function test_the_balance_asked_of_the_provider_is_stored(): void
    {
        Http::fake([
            '*/sms/api*' => Http::response(['balance' => 812, 'user' => 'Joshua Binka', 'country' => 'Ghana']),
        ]);

        $snapshot = app(SmsGatewayService::class)->fetchBalance();

        $this->assertSame('812.00', $snapshot->balance);
        $this->assertSame('check-balance', $snapshot->source);
        $this->assertSame('Joshua Binka', $snapshot->account);
        $this->assertDatabaseHas('sms_gateway_balances', ['source' => 'check-balance', 'account' => 'Joshua Binka']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'action=check-balance'));
    }

    public function test_a_send_records_the_balance_it_reports_without_a_second_call(): void
    {
        Http::fake([
            '*/sms/api*' => Http::response(['code' => 'ok', 'message' => 'Successfully Sent', 'balance' => 138, 'user' => 'Joshua Binka']),
        ]);

        app(SmsGatewayService::class)->send('+233 24 000 8002', 'Your cargo has arrived.');

        $this->assertDatabaseHas('sms_gateway_balances', ['balance' => 138, 'source' => 'send']);
        Http::assertSentCount(1);
    }

    public function test_a_balance_is_not_asked_for_more_often_than_configured(): void
    {
        config()->set('services.sms.balance_refresh_minutes', 180);
        SmsGatewayBalance::record(500, 'check-balance', 'Tester');

        Http::fake(['*/sms/api*' => Http::response(['balance' => 499])]);

        app(SmsGatewayService::class)->refreshBalance();

        // Still fresh: the provider must not be called on every page or tick.
        Http::assertNothingSent();

        app(SmsGatewayService::class)->refreshBalance(force: true);
        Http::assertSentCount(1);
    }

    public function test_balance_states_follow_the_configured_lines(): void
    {
        config()->set('services.sms.balance_warning', 200);
        config()->set('services.sms.balance_critical', 50);

        $service = app(SmsGatewayService::class);

        $this->assertSame('unknown', $service->balanceStatus()['state'], 'no reading is not a problem to report');

        foreach ([[900, 'ok'], [200, 'low'], [51, 'low'], [50, 'critical'], [0, 'critical']] as [$balance, $expected]) {
            SmsGatewayBalance::query()->delete();
            SmsGatewayBalance::record($balance, 'check-balance');

            $this->assertSame($expected, app(SmsGatewayService::class)->balanceStatus()['state'], "balance {$balance}");
        }
    }

    // ------------------------------------------------------ company warnings

    public function test_a_healthy_account_produces_no_warnings(): void
    {
        SmsGatewayBalance::record(5000, 'check-balance');

        $this->assertSame([], app(MoneySafetyService::class)->warnings($this->company()));
    }

    public function test_a_low_balance_warns_the_company_in_plain_words(): void
    {
        SmsGatewayBalance::record(120, 'check-balance');

        $warnings = app(MoneySafetyService::class)->warnings($this->company());

        $this->assertCount(1, $warnings);
        $this->assertSame('sms_balance', $warnings[0]['key']);
        $this->assertSame('warning', $warnings[0]['level']);
        $this->assertStringContainsString('120 message credits', $warnings[0]['detail']);
        $this->assertStringContainsString('running low', $warnings[0]['title']);
    }

    public function test_an_empty_balance_is_critical_and_says_updates_may_stop(): void
    {
        SmsGatewayBalance::record(10, 'check-balance');

        $warnings = app(MoneySafetyService::class)->warnings($this->company());

        $this->assertSame('critical', $warnings[0]['level']);
        $this->assertStringContainsString('may stop today', $warnings[0]['title']);
    }

    public function test_a_company_that_never_prepaid_is_not_told_its_credit_is_low(): void
    {
        SmsGatewayBalance::record(5000, 'check-balance');
        $company = $this->company();

        // This company has usage but no top-ups: it is on the pilot/statement
        // path and has no credit to run out of.
        $this->assertGreaterThan(0, app(\App\Services\UsageBillingService::class)->estimate($company, now()->startOfMonth(), now())['total']);
        $this->assertSame('ok', app(\App\Services\UsageBillingService::class)->creditHealth($company)['state']);
    }

    public function test_prepaid_credit_that_cannot_cover_the_month_warns_the_company(): void
    {
        SmsGatewayBalance::record(5000, 'check-balance');
        $company = $this->company();

        // A prepaid company with GHS 1.00 left and a month running at a
        // non-zero rate: the shortfall is the point of the warning.
        CreditTopup::create(['company_id' => $company->id, 'amount' => 1.00, 'bonus' => 0, 'is_annual' => false]);
        $company->packages()->update(['consolidation_id' => null]);

        $health = app(\App\Services\UsageBillingService::class)->creditHealth($company);
        $this->assertContains($health['state'], ['low', 'exhausted'], 'GHS 1.00 cannot cover a month with usage');

        $warnings = app(MoneySafetyService::class)->warnings($company);
        $credit = collect($warnings)->firstWhere('key', 'usage_credit');

        $this->assertNotNull($credit);
        $this->assertStringContainsString('Prepaid usage credit', $credit['title']);
    }

    // ------------------------------------------------------------ dashboard

    public function test_an_admin_sees_the_warning_on_the_dashboard(): void
    {
        SmsGatewayBalance::record(90, 'check-balance');
        $company = $this->company();

        $this->actingAs($this->admin($company))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('warnings.0.key', 'sms_balance')
                ->etc());
    }

    public function test_warehouse_staff_are_not_given_warnings_they_cannot_act_on(): void
    {
        SmsGatewayBalance::record(90, 'check-balance');
        $company = $this->company();

        // A warehouse clerk in China cannot top up an SMS account or a credit
        // balance; showing them a banner only invites a phone call.
        $this->assertSame('china_warehouse', $this->warehouseStaff($company)->role);
        $response = $this->actingAs($this->warehouseStaff($company))->get(route('dashboard'))->assertOk();
        $props = $response->viewData('page')['props'];
        $this->assertSame([], $props['warnings']);
    }

    public function test_the_usage_page_shows_the_warning_and_the_messaging_balance(): void
    {
        SmsGatewayBalance::record(120, 'check-balance', 'Joshua Binka');
        $company = $this->company();

        $this->actingAs($this->admin($company))
            ->get(route('usage.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Usage/Index')
                ->where('warnings.0.key', 'sms_balance')
                ->where('smsAccount.state', 'low')
                ->where('smsAccount.balance', 120)
                ->etc());
    }

    // ------------------------------------------------------- platform owner

    public function test_the_monitor_reports_the_sms_balance_in_the_gateway_check(): void
    {
        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'service' => 'spanhaul']),
            '*/sms/api*' => Http::response(['balance' => 1200, 'user' => 'Tester']),
        ]);

        $run = app(SystemMonitor::class)->run(false);
        $check = collect($run->checks)->firstWhere('label', 'SMS gateway');

        $this->assertTrue($check['ok']);
        $this->assertStringContainsString('1200 credits left', $check['detail']);
    }

    public function test_a_low_balance_fails_the_monitor_check_so_the_owner_is_alerted(): void
    {
        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'service' => 'spanhaul']),
            '*/sms/api*' => Http::response(['balance' => 80, 'user' => 'Tester']),
        ]);

        $run = app(SystemMonitor::class)->run(false);
        $check = collect($run->checks)->firstWhere('label', 'SMS gateway');

        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('80 message credits left', $check['detail']);
        $this->assertStringContainsString('Top up', $check['detail']);
        $this->assertContains('SMS gateway', collect($run->checks)->where('ok', false)->pluck('label')->all());
    }

    public function test_the_monitor_reports_a_company_whose_credit_is_running_dry(): void
    {
        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'service' => 'spanhaul']),
            '*/sms/api*' => Http::response(['balance' => 5000, 'user' => 'Tester']),
        ]);

        $company = $this->company();
        CreditTopup::create(['company_id' => $company->id, 'amount' => 1.00, 'bonus' => 0, 'is_annual' => false]);

        $run = app(SystemMonitor::class)->run(false);
        $check = collect($run->checks)->firstWhere('label', 'Company credit');

        $this->assertNotNull($check, 'the credit check must be part of every run');
        $this->assertFalse($check['ok'], 'a prepaid company with GHS 1.00 left is not healthy');
        $this->assertStringContainsString($company->name, $check['detail']);
    }

    public function test_the_monitor_stays_quiet_about_credit_when_nobody_prepays(): void
    {
        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'service' => 'spanhaul']),
            '*/sms/api*' => Http::response(['balance' => 5000, 'user' => 'Tester']),
        ]);

        $run = app(SystemMonitor::class)->run(false);
        $check = collect($run->checks)->firstWhere('label', 'Company credit');

        $this->assertTrue($check['ok']);
        $this->assertStringContainsString('No prepaid company is running low', $check['detail']);
    }
}
