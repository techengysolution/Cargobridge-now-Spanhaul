<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\CreditTopup;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\UsageStatement;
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
                // Billing reads what the gateway did, not what the status says
                // (Notification::scopeReached).
                'sent_at' => now(),
                'provider_reference' => "ark-{$i}",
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
        /* What is measured here is METERING — shipments, and only the messages
           that actually went out. The free pilot allowance is a separate
           promise with its own tests (PlatformCostTest: "the free pilot
           allowance is never charged"), so it is switched off for this one and
           the arithmetic under test stays visible. */
        config(['billing.pilot.free_sms' => 0]);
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
        // Credit, totals and idempotency — the free pilot allowance has its own
        // tests and is switched off here so the statement arithmetic is plain.
        config(['billing.pilot.free_sms' => 0]);
        $this->makeUsage($company);
        $service = app(UsageBillingService::class);

        $service->recordTopup($company, 100, 'momo-ref-1', $this->owner->id, true);
        $this->assertSame(110.0, $service->creditBalance($company), 'an annual prepay must carry the +10% bonus');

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
            ->post(route('owner.billing.topups.store', $company), ['amount' => 50, 'reference' => 'bank-1', 'is_annual' => true])
            ->assertSessionHas('success');
        $this->assertSame(55.0, app(UsageBillingService::class)->creditBalance($company));

        $this->actingAs($this->owner)
            ->post(route('owner.billing.close', $company), ['period_start' => now()->startOfMonth()->toDateString()])
            ->assertSessionHas('success');
        $this->assertSame(1, $company->usageStatements()->count());

        /* A company admin must not be able to issue statements. The browser in
           this test has just been the owner's, and one session cookie carries
           every portal, so the session is cleared first: what is being asserted
           is the clean case — a company account on the console's address is
           refused THERE, on the console's own sign-in page, and writes nothing
           (owner, 29 September 2026: *"It shouldn't open either … the control"*;
           the rule is PortalStaysOnItsHostTest). */
        $this->flushSession();

        $statementsBefore = $company->usageStatements()->count();

        $this->actingAs($this->admin)
            ->post(route('owner.billing.close', $company), ['period_start' => now()->startOfMonth()->toDateString()])
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');

        $this->assertSame(
            $statementsBefore,
            $company->usageStatements()->count(),
            'a company admin issued a statement on the console'
        );
    }

    public function test_annual_prepay_earns_the_bonus_but_a_one_off_does_not(): void
    {
        $company = $this->admin->company;
        $service = app(UsageBillingService::class);

        $service->recordTopup($company, 100, 'annual-1', $this->owner->id, true);
        $this->assertSame(110.0, $service->creditBalance($company), 'annual prepay must carry +10%');

        $service->recordTopup($company, 100, 'onoff-1', $this->owner->id, false);
        $this->assertSame(210.0, $service->creditBalance($company), 'a one-off top-up must earn no bonus');

        $oneOff = $company->creditTopups()->where('reference', 'onoff-1')->firstOrFail();
        $this->assertFalse($oneOff->is_annual);
        $this->assertSame(0.0, (float) $oneOff->bonus);

        $annual = $company->creditTopups()->where('reference', 'annual-1')->firstOrFail();
        $this->assertTrue($annual->is_annual);
        $this->assertSame(10.0, (float) $annual->bonus);
    }

    private function makePackages(Company $company, Customer $customer, int $n): array
    {
        $packages = [];
        for ($i = 1; $i <= $n; $i++) {
            $packages[] = Package::create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'internal_package_id' => "CGH-CON-{$customer->id}-{$i}",
                'courier_tracking_number' => "CON{$customer->id}-{$i}CN",
                'secure_token' => Str::random(24),
                'shipping_method' => 'air',
                'current_status' => 'received_verified_china',
            ]);
        }

        return $packages;
    }

    private function makeConsolidation(Company $company, Customer $customer, array $packages, string $status): Consolidation
    {
        $consolidation = Consolidation::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'reference' => 'CONS-'.Str::random(5),
            'total_cbm' => 0,
            'status' => $status,
            'confirmed_at' => $status === 'confirmed' ? now() : null,
            'created_by' => $this->admin->id,
        ]);

        // Chunked: one in-list update for 2,000 ids exceeds the SQL variable
        // limit of the SQLite build behind PHP 8.4.
        collect($packages)->pluck('id')
            ->chunk(500)
            ->each(fn ($ids) => Package::whereIn('id', $ids->all())
                ->update(['consolidation_id' => $consolidation->id]));

        return $consolidation;
    }

    public function test_billable_units_count_each_confirmed_consolidation_as_one(): void
    {
        $company = $this->admin->company;
        $customer = Customer::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
        $service = app(UsageBillingService::class);
        Package::where('company_id', $company->id)->delete();
        Consolidation::where('company_id', $company->id)->delete();

        // 100 packages of one importer confirmed into a single consolidation.
        $this->makeConsolidation($company, $customer, $this->makePackages($company, $customer, 100), 'confirmed');

        $units = $service->billableUnits($company, now()->startOfMonth(), now());
        $this->assertSame(0, $units['packages'], 'all 100 packages are inside a confirmed group');
        $this->assertSame(1, $units['consolidations']);
        $this->assertSame(1, $units['total'], 'one confirmed consolidation must meter as ONE unit');
        $this->assertSame(1, $service->estimate($company, now()->startOfMonth(), now())['shipments']);
    }

    public function test_a_draft_consolidation_still_counts_its_packages_individually(): void
    {
        $company = $this->admin->company;
        $customer = Customer::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
        $service = app(UsageBillingService::class);
        Package::where('company_id', $company->id)->delete();
        Consolidation::where('company_id', $company->id)->delete();

        $this->makeConsolidation($company, $customer, $this->makePackages($company, $customer, 5), 'draft');

        $units = $service->billableUnits($company, now()->startOfMonth(), now());
        $this->assertSame(5, $units['packages'], 'a draft group is not yet a single billable unit');
        $this->assertSame(0, $units['consolidations']);
    }

    public function test_the_rebate_applies_to_billable_units_after_consolidation(): void
    {
        $company = $this->admin->company;
        $customer = Customer::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
        $service = app(UsageBillingService::class);
        Package::where('company_id', $company->id)->delete();
        Consolidation::where('company_id', $company->id)->delete();

        // 2,000 packages confirmed into one group meter as a SINGLE unit, so
        // they do not reach the 2,000-tier rebate. The unit count drives the
        // tier, and mixing in many packages keeps the bill to one unit.
        $this->makeConsolidation($company, $customer, $this->makePackages($company, $customer, 2000), 'confirmed');

        $units = $service->billableUnits($company, now()->startOfMonth(), now());
        $this->assertSame(1, $units['total'], '2,000 packages collapsed to one confirmed consolidation');
        $this->assertSame(1.0, $service->shipmentPricing($units['total'])['rate'],
            'one unit does not reach the 2,000 tier even though 2,000 packages moved');

        // The tier itself still exists — it is just reached in units, not packages.
        $this->assertSame(0.75, $service->shipmentPricing(2000)['rate']);
    }

    public function test_backfill_legacy_breakdown_is_non_destructive_and_idempotent(): void
    {
        $company = $this->admin->company;
        $service = app(UsageBillingService::class);

        // A statement issued before the feature: shipment count is the raw
        // per-package total, and the new breakdown columns are still 0/0.
        $statement = UsageStatement::create([
            'company_id' => $company->id,
            'period_start' => now()->startOfMonth()->subMonths(2)->toDateString(),
            'period_end' => now()->startOfMonth()->subMonths(2)->endOfMonth()->toDateString(),
            'shipments' => 120,
            'packages_count' => 0,
            'consolidations_count' => 0,
            'sms_count' => 30,
            'whatsapp_count' => 10,
            'shipment_rate' => 1.00,
            'sms_rate' => 0.10,
            'whatsapp_rate' => 0.20,
            'shipments_amount' => 120.00,
            'sms_amount' => 3.00,
            'whatsapp_amount' => 2.00,
            'total' => 125.00,
            'credits_applied' => 125.00,
            'status' => 'paid',
            'issued_by' => $this->owner->id,
        ]);

        // A top-up that earned a bonus under the old "every top-up" rule, and a
        // plain one that earned nothing.
        $bonused = CreditTopup::create([
            'company_id' => $company->id, 'amount' => 100, 'bonus' => 10, 'is_annual' => false, 'reference' => 'legacy-annual',
        ]);
        $plain = CreditTopup::create([
            'company_id' => $company->id, 'amount' => 100, 'bonus' => 0, 'is_annual' => false, 'reference' => 'legacy-plain',
        ]);

        $result = $service->backfillLegacyHistory();

        $this->assertSame(1, $result['statements']);
        $this->assertSame(1, $result['topups'], 'only the bonused top-up is flagged annual; the plain one is untouched');

        // The breakdown now splits the untouched total truthfully.
        $fresh = $statement->fresh();
        $this->assertSame(120, $fresh->packages_count, 'legacy shipment total becomes the packages component');
        $this->assertSame(0, $fresh->consolidations_count);
        $this->assertSame((float) 120, (float) $fresh->shipments, 'the billable total is never changed');
        $this->assertSame((float) 125.00, (float) $fresh->total, 'the total is never changed');
        $this->assertSame((float) 125.00, (float) $fresh->credits_applied, 'credits applied is never changed');
        $this->assertSame('paid', $fresh->status, 'the status is never changed');

        // The bonus figure is left intact; only the annual flag is inferred.
        $this->assertSame((float) 10.00, (float) $bonused->fresh()->bonus);
        $this->assertTrue($bonused->fresh()->is_annual, 'a bonused top-up is flagged as the annual prepay it represents');
        $this->assertFalse($plain->fresh()->is_annual, 'an unbonsued top-up is not flagged annual');

        // Running it again changes nothing (idempotent).
        $second = $service->backfillLegacyHistory();
        $this->assertSame(0, $second['statements'] + $second['topups']);
    }
}
