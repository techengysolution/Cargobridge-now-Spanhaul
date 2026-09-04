<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\User;
use App\Services\UsageBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsageBillingTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('role', 'system_admin')->firstOrFail();
        $this->admin = User::where('role', 'company_admin')->firstOrFail();
    }

    /** 3 fresh shipments, 4 delivered SMS, 1 failed SMS (never billable). */
    private function makeUsage(Company $company): void
    {
        Package::where('company_id', $company->id)->delete();
        Notification::where('company_id', $company->id)->delete();

        foreach (range(1, 3) as $i) {
            Package::create([
                'company_id' => $company->id,
                'internal_package_id' => "CGH-USE-00{$i}",
                'courier_tracking_number' => "UT0000000{$i}CN",
                'secure_token' => Str::random(24),
                'shipping_method' => 'sea',
                'current_status' => 'package_expected',
            ]);
        }

        $customer = Customer::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
        foreach (range(1, 4) as $i) {
            Notification::create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'event_type' => 'warehouse_receipt',
                'channel' => 'sms',
                'recipient' => '0240000000',
                'rendered_message' => 'test',
                'delivery_status' => 'delivered',
                'idempotency_key' => "use-sms-{$i}",
            ]);
        }
        Notification::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'event_type' => 'warehouse_receipt',
            'channel' => 'sms',
            'recipient' => '0240000000',
            'rendered_message' => 'failed one',
            'delivery_status' => 'failed',
            'idempotency_key' => 'use-sms-failed',
        ]);
    }

    public function test_estimate_meters_shipments_and_only_delivered_sms(): void
    {
        $company = $this->admin->company;
        $this->makeUsage($company);

        $estimate = app(UsageBillingService::class)->estimate($company, now()->startOfMonth(), now());

        $this->assertSame(3, $estimate['shipments']);
        $this->assertSame(4, $estimate['sms_count']);
        $this->assertSame(3.0, $estimate['shipments_amount']);
        $this->assertSame(0.4, $estimate['sms_amount']);
        $this->assertSame(3.4, $estimate['total']);
        $this->assertSame(0, $estimate['rebate_percent']);
    }

    public function test_volume_rebates_discount_the_shipment_unit(): void
    {
        $service = app(UsageBillingService::class);

        $this->assertSame(1.0, $service->shipmentPricing(1999)['rate']);
        $this->assertSame(0.75, $service->shipmentPricing(2000)['rate']);
        $this->assertSame(25, $service->shipmentPricing(2000)['rebate_percent']);
        $this->assertSame(0.5, $service->shipmentPricing(5000)['rate']);
        $this->assertSame(50, $service->shipmentPricing(5000)['rebate_percent']);
    }

    public function test_closing_a_period_applies_credit_and_is_idempotent(): void
    {
        $company = $this->admin->company;
        $this->makeUsage($company);
        $service = app(UsageBillingService::class);

        $service->recordTopup($company, 100, 'momo-ref-1', $this->owner->id);
        $this->assertSame(110.0, $service->creditBalance($company), 'top-up must carry the +10% bonus');

        $statement = $service->closePeriod($company, now()->startOfMonth(), $this->owner->id);
        $this->assertSame(3.4, (float) $statement->total);
        $this->assertSame(3.4, (float) $statement->credits_applied);
        $this->assertSame('paid', $statement->status);
        $this->assertSame(106.6, $service->creditBalance($company));

        $again = $service->closePeriod($company, now()->startOfMonth(), $this->owner->id);
        $this->assertSame($statement->id, $again->id);
        $this->assertSame(1, $company->usageStatements()->count());
    }

    public function test_company_admin_sees_usage_page_but_not_other_companies(): void
    {
        $this->actingAs($this->admin)->get(route('usage.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Usage/Index')
                ->where('company.id', $this->admin->company_id)
                ->has('usage.current')
                ->has('usage.statements'));

        $otherAdmin = User::where('role', 'company_admin')->where('company_id', '!=', $this->admin->company_id)->first();
        if ($otherAdmin) {
            $this->actingAs($otherAdmin)->get(route('usage.index'))
                ->assertInertia(fn (Assert $page) => $page->where('company.id', $otherAdmin->company_id));
        }
    }

    public function test_non_admin_staff_cannot_open_usage_page(): void
    {
        $china = User::create([
            'company_id' => $this->admin->company_id,
            'name' => 'China Desk',
            'email' => 'china-usage@test.local',
            'role' => 'china_warehouse',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->actingAs($china)->get(route('usage.index'))->assertForbidden();
    }

    public function test_owner_can_issue_statement_and_record_topup_from_control_portal(): void
    {
        $company = $this->admin->company;
        $this->makeUsage($company);

        $this->actingAs($this->owner)
            ->post(route('owner.billing.topups.store', $company), ['amount' => 50, 'reference' => 'bank-1'])
            ->assertSessionHas('success');
        $this->assertSame(55.0, app(UsageBillingService::class)->creditBalance($company));

        $this->actingAs($this->owner)
            ->post(route('owner.billing.close', $company), ['period_start' => now()->startOfMonth()->toDateString()])
            ->assertSessionHas('success');
        $this->assertSame(1, $company->usageStatements()->count());

        // A company admin must not be able to issue statements.
        $this->actingAs($this->admin)
            ->post(route('owner.billing.close', $company), ['period_start' => now()->startOfMonth()->toDateString()])
            ->assertForbidden();
    }
}
