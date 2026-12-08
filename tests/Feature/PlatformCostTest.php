<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PlatformCostService;
use App\Services\UsageBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * What a package costs the platform, and what reaches the importer's bill.
 *
 * The owner's ask of 28 September 2026: "add the cost of the sms to every
 * package and the volume rebate to every package in a batch" — with the
 * commercial model he settled the same evening. Only the SMS cost may be passed
 * to an importer, the platform fee (GHS 1.00, rebated to 0.75 / 0.50 on monthly
 * volume) is the company's own cost unless the company chooses to distribute it
 * too, and BOTH are switches in the company's own settings, off until it says
 * otherwise. Raised the same night: the free pilot allowance is 100 messages,
 * not 50, and the statement must never charge for one of them.
 *
 * The numbers are the ones in his pricing document (PRICING-STRUCTURE v2):
 * GHS 1.00 per shipment unit, GHS 0.05 per SMS, GHS 0.20 per WhatsApp.
 */
class PlatformCostTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected Customer $customer;

    protected Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->company = Company::firstOrFail();
        $this->admin = $this->staff('company_admin');
        $this->customer = Customer::where('company_id', $this->company->id)->firstOrFail();
        $this->warehouse = Warehouse::where('company_id', $this->company->id)->firstOrFail();
    }

    private function staff(string $role, ?Company $company = null): User
    {
        return User::create([
            'company_id' => ($company ?: $this->company)->id,
            'name' => ucfirst($role).' User',
            'email' => $role.'.'.Str::random(8).'@carrier.test',
            'phone' => '+233 20 111 1111',
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    private function package(array $overrides = []): Package
    {
        return Package::create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'courier_tracking_number' => 'PC-'.Str::upper(Str::random(6)),
            'internal_package_id' => 'GT-PC-'.Str::upper(Str::random(5)),
            'secure_token' => Str::random(32),
            'shipping_mark' => 'GT(COST-ACCRA-01)',
            'shipping_method' => 'air',
            'description' => 'Cartons',
            'expected_quantity' => 1,
            'received_quantity' => 1,
            'actual_weight' => 10,
            'current_status' => 'received_china',
            'received_at' => now(),
        ], $overrides));
    }

    /** A message that really went out, attributed the way the senders attribute them. */
    private function message(string $event, array $attributes = [], ?string $when = null): Notification
    {
        return Notification::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'event_type' => $event,
            'channel' => 'sms',
            'recipient' => (string) $this->customer->phone,
            'rendered_message' => 'Update',
            'idempotency_key' => hash('sha256', $event.Str::random(12)),
            'delivery_status' => 'sent',
            /* The two facts billing reads: the gateway answered, and there is a
               message id. A fixture without them describes a text that never
               left the platform — see Notification::scopeReached(). */
            'sent_at' => $when ? now()->parse($when) : now(),
            'provider_reference' => 'ark-'.Str::lower(Str::random(10)),
            'created_at' => $when ? now()->parse($when) : now(),
            'updated_at' => $when ? now()->parse($when) : now(),
        ] + $attributes);
    }

    /** A confirmed consolidation holding the given packages. */
    private function consolidation(array $packages, array $overrides = []): Consolidation
    {
        $consolidation = Consolidation::create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-COST-'.Str::upper(Str::random(4)),
            'status' => 'confirmed',
            'currency' => 'GHS',
            'rate_per_cbm' => 900,
            'rate_currency' => 'GHS',
            'total_cbm' => 1.0,
            'charge_amount' => 900,
            'created_by' => $this->admin->id,
            'confirmed_at' => now(),
        ], $overrides));

        foreach ($packages as $package) {
            $package->update(['consolidation_id' => $consolidation->id]);
        }

        return $consolidation;
    }

    private function costs(): PlatformCostService
    {
        return app(PlatformCostService::class);
    }

    public function test_a_message_about_three_cartons_is_a_third_each_and_the_shares_add_up(): void
    {
        // The free pilot allowance is a billing question, not an attribution
        // one: this test is about how a message divides, so the messages here
        // are billable from the first one.
        config(['billing.pilot.free_sms' => 0]);
        [$first, $second, $third] = [$this->package(), $this->package(), $this->package()];

        // One message about the first carton alone, one covering all three.
        $this->message('warehouse_receipt', ['package_id' => $first->id]);
        $this->message('package_registered', ['covered_package_ids' => [$first->id, $second->id, $third->id]]);

        $a = $this->costs()->packageCost($first->fresh());
        $b = $this->costs()->packageCost($second->fresh());
        $c = $this->costs()->packageCost($third->fresh());

        $this->assertEqualsWithDelta(1.33, $a['sms_messages'], 0.01, 'the named message is the first carton’s alone');
        $this->assertEqualsWithDelta(0.33, $b['sms_messages'], 0.01);
        $this->assertEqualsWithDelta(0.33, $c['sms_messages'], 0.01);

        // Two messages were sent, so two messages are charged — no more.
        $total = $a['sms_messages'] + $b['sms_messages'] + $c['sms_messages'];
        $this->assertEqualsWithDelta(2.0, $total, 0.02, 'the shares must add back to exactly what the company pays for');
        $this->assertEqualsWithDelta(0.10, $a['sms_amount'] + $b['sms_amount'] + $c['sms_amount'], 0.02);
    }

    public function test_a_login_code_is_never_laid_on_a_carton(): void
    {
        $package = $this->package();
        $this->message('customer_login_code', [
            'recipient' => '+233 20 000 0000',
        ]);

        $cost = $this->costs()->packageCost($package);

        $this->assertSame(0.0, (float) $cost['sms_messages'], 'a login code is not a package cost');
        $summary = $this->costs()->companySummary($this->company);
        $this->assertSame(1, $summary['unattached_messages'], 'it is reported as company-level instead');
        $this->assertSame(0.0, (float) $summary['unattached_amount'], 'and, being free, it carries no amount');
        /* Counted separately as well, so the screen can say what it is: the
           owner's instruction, 30 September 2026 — "Do not bill sign in
           codes" — is unreadable if a code is added to the announcements the
           company does carry. */
        $this->assertSame(1, $summary['service_messages'], 'a sign-in code is counted as what it is');
    }

    public function test_the_volume_rebate_applies_to_every_package_in_a_batch(): void
    {
        // The seeded month already carries shipments, so the tier is set
        // relative to the volume this company is actually at — the rebate is a
        // monthly volume rule and the test must not fight the fixture.
        $baseline = $this->costs()->effectiveRate($this->company)['shipments_this_month'];
        config(['billing.shipment_rebates' => [$baseline + 2 => 0.75, $baseline + 10 => 0.50]]);

        $batch = ShipmentBatch::create([
            'company_id' => $this->company->id,
            'reference' => 'BATCH-COST-01',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => 'open_for_assignment',
            'created_by' => $this->admin->id,
        ]);

        $first = $this->package(['shipment_batch_id' => $batch->id]);
        $second = $this->package(['shipment_batch_id' => $batch->id]);

        $rate = $this->costs()->effectiveRate($this->company);
        $this->assertEqualsWithDelta(0.75, $rate['rate'], 0.001, 'two shipments this month earn the first rebate');
        $this->assertSame(25, $rate['rebate_percent']);
        $this->assertTrue($rate['provisional'], 'mid-month the tier is not settled yet');

        $cost = $this->costs()->batchCost($batch, $this->company);
        $this->assertSame(2, $cost['packages']);
        $this->assertEqualsWithDelta(1.50, $cost['unit_amount'], 0.001, 'both packages carry the rebated rate');
        $this->assertEqualsWithDelta(0.50, $cost['saved_by_rebate'], 0.001);
        $this->assertSame(0.0, (float) $cost['saved_by_shipment'], 'loose parcels each pay their own unit, so there is nothing to consolidate');
        foreach ($cost['lines'] as $line) {
            $this->assertEqualsWithDelta(0.75, $line['unit_share'], 0.001, 'every package in the batch, not just the first');
        }
    }

    public function test_the_consolidation_discount_is_not_reported_as_a_rebate(): void
    {
        // Two parcels that ship together pay ONE shipment unit between them.
        // That saving is the consolidation, not the monthly volume rebate, and
        // on 28 September 2026 one figure called "saved by rebate" was showing
        // it — "rebate saved GHS 2.00" for a company on the list rate with no
        // rebate at all. The owner reads these panels; a discount he did not
        // grant must not be named after one he did.
        config(['billing.shipment_rebates' => []]);

        $batch = ShipmentBatch::create([
            'company_id' => $this->company->id,
            'reference' => 'BATCH-CONS-01',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => 'open_for_assignment',
            'created_by' => $this->admin->id,
        ]);

        $first = $this->package(['shipment_batch_id' => $batch->id]);
        $second = $this->package(['shipment_batch_id' => $batch->id]);
        $this->consolidation([$first, $second]);

        $rate = $this->costs()->effectiveRate($this->company);
        $this->assertSame(0, $rate['rebate_percent'], 'no rebate is in force for this company');

        $cost = $this->costs()->batchCost($batch, $this->company);
        $this->assertEqualsWithDelta(1.00, $cost['unit_amount'], 0.001, 'one unit for the shipment, not one per parcel');
        $this->assertSame(0.0, (float) $cost['saved_by_rebate'], 'a company with no rebate has no rebate saving');
        $this->assertEqualsWithDelta(1.00, $cost['saved_by_shipment'], 0.001, 'the parcel that did not pay its own unit');
        foreach ($cost['lines'] as $line) {
            $this->assertEqualsWithDelta(0.50, $line['unit_share'], 0.001, 'each parcel carries half of the one unit');
        }

        $summary = $this->costs()->companySummary($this->company);
        $this->assertArrayHasKey('saved_by_shipment', $summary);
        $this->assertGreaterThanOrEqual(1.00, $summary['saved_by_shipment']);
    }

    public function test_the_free_pilot_allowance_is_never_charged(): void
    {
        config(['billing.pilot.free_sms' => 2]);
        $package = $this->package();
        for ($i = 0; $i < 3; $i++) {
            $this->message('batch_status_update', ['package_id' => $package->id], now()->subMinutes(30 - $i)->toDateTimeString());
        }

        $billing = app(UsageBillingService::class);
        $split = $billing->smsBilling($this->company, now()->startOfMonth(), now()->endOfMonth());

        $this->assertSame(3, $split['sent']);
        $this->assertSame(2, $split['free'], 'the first two business messages are the free allowance');
        $this->assertSame(1, $split['billable'], 'only the third is billed');

        // And the statement is priced on the billable count, not the sent count.
        $estimate = $billing->estimate($this->company, now()->startOfMonth(), now()->endOfMonth());
        $this->assertSame(1, $estimate['sms_count']);
        $this->assertSame(2, $estimate['sms_free_count']);
        $this->assertEqualsWithDelta(0.05, $estimate['sms_amount'], 0.001);

        // The package view shows the same split: two free, one billable.
        $cost = $this->costs()->packageCost($package);
        $this->assertEqualsWithDelta(2.0, $cost['free_messages'], 0.01);
        $this->assertEqualsWithDelta(1.0, $cost['sms_messages'], 0.01);
        $this->assertEqualsWithDelta(0.05, $cost['sms_amount'], 0.001);
    }

    public function test_the_bill_carries_the_sms_cost_only_when_the_company_switches_it_on(): void
    {
        $package = $this->package();
        $consolidation = $this->consolidation([$package]);
        $this->message('batch_status_update', ['package_id' => $package->id]);

        // Default: off. The importer's bill says nothing about messages.
        $this->assertFalse((bool) $this->company->fresh()->importer_bill_show_sms);
        $html = $this->actingAs($this->admin)
            ->get(route('documents.bill', $consolidation))->assertOk()->getContent();
        $this->assertStringNotContainsString('Digital updates', $html);

        // The company switches it on, in its own settings.
        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'importer_bill_show_sms' => true,
        ])->assertRedirect();
        $this->assertTrue((bool) $this->company->fresh()->importer_bill_show_sms);

        // Issuing the bill fixes the figure on it.
        $this->actingAs($this->admin)->post(route('consolidations.bill.send', $consolidation), [
            'bill_due_at' => now()->addDays(7)->toDateString(),
        ])->assertRedirect();

        $consolidation->refresh();
        $this->assertEqualsWithDelta(0.05, (float) $consolidation->passthrough_sms_amount, 0.001);
        $this->assertSame(1, (int) $consolidation->passthrough_sms_messages);
        $this->assertEqualsWithDelta(900.05, (float) $consolidation->finalCharge(), 0.001, 'what the importer owes includes it');

        $html = $this->actingAs($this->admin)
            ->get(route('documents.bill', $consolidation))->assertOk()->getContent();
        $this->assertStringContainsString('Digital updates', $html);
        $this->assertStringContainsString('0.05', $html);
    }

    public function test_the_platform_fee_reaches_the_importer_only_if_the_company_distributes_it(): void
    {
        $package = $this->package();
        $consolidation = $this->consolidation([$package]);

        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'importer_bill_show_platform_fee' => true,
        ])->assertRedirect();

        $this->actingAs($this->admin)->post(route('consolidations.bill.send', $consolidation), [
            'bill_due_at' => now()->addDays(7)->toDateString(),
        ])->assertRedirect();

        $consolidation->refresh();
        $this->assertEqualsWithDelta(1.00, (float) $consolidation->passthrough_platform_amount, 0.001);
        $this->assertEqualsWithDelta(901.00, (float) $consolidation->finalCharge(), 0.001);

        $html = $this->actingAs($this->admin)
            ->get(route('documents.bill', $consolidation))->assertOk()->getContent();
        $this->assertStringContainsString('Platform fee', $html);
    }

    public function test_a_bill_a_customer_has_seen_does_not_change_when_more_messages_go_out(): void
    {
        $package = $this->package();
        $consolidation = $this->consolidation([$package]);
        $this->company->update(['importer_bill_show_sms' => true]);
        $this->message('batch_status_update', ['package_id' => $package->id]);

        $this->actingAs($this->admin)->post(route('consolidations.bill.send', $consolidation), [
            'bill_due_at' => now()->addDays(7)->toDateString(),
        ])->assertRedirect();

        $consolidation->refresh();
        $issued = (float) $consolidation->passthrough_sms_amount;
        $this->assertEqualsWithDelta(0.05, $issued, 0.001);

        // Two more messages after the bill went out.
        $this->message('customs_released', ['package_id' => $package->id]);
        $this->message('eta_delay_alert', ['package_id' => $package->id]);

        $consolidation->refresh();
        $this->assertEqualsWithDelta($issued, (float) $consolidation->passthrough_sms_amount, 0.001,
            'the issued bill is fixed: later messages belong to the next bill');
        $this->assertEqualsWithDelta(900.05, (float) $consolidation->finalCharge(), 0.001);
    }

    public function test_only_the_company_admin_sees_the_per_package_cost(): void
    {
        $package = $this->package();

        $this->actingAs($this->admin)
            ->get(route('packages.show', $package))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('platformCost.package_id', $package->id));

        $operations = $this->staff('ghana_operations');
        $this->actingAs($operations)
            ->get(route('packages.show', $package))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('platformCost', null));
    }

    /*
     * ── "Is everything charged once the free messages run out?" ──────────
     *
     * The owner asked exactly that on 28 September 2026, having seen a small
     * SMS figure on a company that still had most of its free hundred in hand.
     * The answer is in these four tests, and none of them is about the display:
     * they pin what the statement bills and what the importer's bill carries.
     */

    /** Every business message past the hundredth is charged, at the unit price. */
    public function test_every_business_message_after_the_free_hundred_is_charged(): void
    {
        $billing = app(UsageBillingService::class);

        // Spend the allowance exactly: one hundred messages went out.
        foreach (range(1, 100) as $i) {
            $this->message('warehouse_receipt', [], now()->subMinutes(300 - $i)->toDateTimeString());
        }

        $spent = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(100, $spent['sent']);
        $this->assertSame(100, $spent['free'], 'the first hundred business messages are the promise');
        $this->assertSame(0, $spent['billable']);

        // Three more go out: all three are charged.
        foreach (range(1, 3) as $i) {
            $this->message('package_loaded');
        }

        $after = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(103, $after['sent']);
        $this->assertSame(100, $after['free']);
        $this->assertSame(3, $after['billable'], 'nothing is grandfathered once the allowance is gone');
        $this->assertSame(0.15, round($after['billable'] * (float) config('billing.units.sms', 0.05), 2));

        $estimate = $billing->estimate($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(0.15, $estimate['sms_amount']);
    }

    /**
     * Sign-in codes are free — and they spend nothing of the allowance.
     *
     * The owner, 28 September 2026, having first agreed they were charged:
     * "But sign codes should not be charged for." The rule behind it is his
     * own: "A login code must never be blocked by a marketing allowance
     * running out – that's a safety rule, not a billing choice." So a company
     * that signs importers in all month loses neither money nor the hundred
     * business updates it was promised.
     */
    public function test_a_login_code_is_free_and_spends_none_of_the_allowance(): void
    {
        $billing = app(UsageBillingService::class);

        foreach (range(1, 6) as $i) {
            $this->message('customer_login_code');
        }

        $sms = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(6, $sms['sent']);
        $this->assertSame(6, $sms['free'], 'a sign-in code is free in its own right');
        $this->assertSame(0, $sms['billable'], 'and is not charged for');
        $this->assertSame(6, $sms['service']);

        // The allowance is untouched: the next hundred business updates are free.
        foreach (range(1, 100) as $i) {
            $this->message('warehouse_receipt');
        }

        $sms = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(106, $sms['sent']);
        $this->assertSame(106, $sms['free'], 'a hundred business updates plus six sign-ins');
        $this->assertSame(0, $sms['billable']);
        $this->assertSame(0.0, $billing->estimate($this->company, now()->subDay(), now()->addMinute())['sms_amount']);

        // Past the hundred, only business updates are charged — never the codes.
        foreach (range(1, 5) as $i) {
            $this->message('warehouse_receipt');
        }
        foreach (range(1, 4) as $i) {
            $this->message('customer_login_code');
        }

        $sms = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(5, $sms['billable'], 'five business updates past the allowance');
        $this->assertSame(0.25, app(UsageBillingService::class)->estimate($this->company, now()->subDay(), now()->addMinute())['sms_amount']);
    }

    /** What the importer's bill carries agrees: a sign-in code is never billed. */
    public function test_a_login_code_never_reaches_an_importer_bill(): void
    {
        $package = $this->package();

        $this->message('customer_login_code', ['package_id' => $package->id]);
        $this->message('warehouse_receipt', ['package_id' => $package->id]);

        config(['billing.pilot.free_sms' => 0]);
        $cost = app(PlatformCostService::class)->packageCost($package);

        $this->assertSame(1.0, (float) $cost['sms_messages'], 'only the business update is on the parcel');
        $this->assertSame(0.05, round((float) $cost['sms_amount'], 2));
    }

    /**
     * A message the gateway took is charged even if the customer later reads it
     * in the portal. Found live: one message carried both `sent_at` and a
     * provider id and was marked read, and billing could not see it.
     */
    public function test_a_message_that_was_sent_is_charged_even_if_it_is_later_marked_read(): void
    {
        config(['billing.pilot.free_sms' => 0]);
        $billing = app(UsageBillingService::class);

        $this->message('warehouse_receipt', [
            'delivery_status' => 'read',
            'provider_reference' => 'ark-live-1',
        ]);

        $sms = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(1, $sms['sent']);
        $this->assertSame(1, $sms['billable']);
    }

    /** A text that never left the platform is never charged, and never burns the allowance. */
    public function test_a_message_that_never_went_out_is_not_charged_and_does_not_use_the_allowance(): void
    {
        $billing = app(UsageBillingService::class);

        // The historical shape, straight off the live account: the portal marked
        // a queued SMS as read before it was ever sent.
        foreach (range(1, 2) as $i) {
            Notification::create([
                'company_id' => $this->company->id,
                'customer_id' => $this->customer->id,
                'event_type' => 'package_registered',
                'channel' => 'sms',
                'recipient' => (string) $this->customer->phone,
                'rendered_message' => 'Update',
                'delivery_status' => 'read',
                'idempotency_key' => 'never-sent-'.$i,
            ]);
        }
        // And a preview: the simulate path writes sent_at but no gateway id.
        Notification::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'event_type' => 'warehouse_receipt',
            'channel' => 'sms',
            'recipient' => (string) $this->customer->phone,
            'rendered_message' => 'Preview',
            'delivery_status' => 'delivered',
            'sent_at' => now(),
            'idempotency_key' => 'preview-1',
        ]);

        $sms = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(0, $sms['sent'], 'none of these three reached a phone');
        $this->assertSame(0, $sms['billable']);

        // The whole hundred is still in hand.
        foreach (range(1, 100) as $i) {
            $this->message('warehouse_receipt');
        }
        $sms = $billing->smsBilling($this->company, now()->subDay(), now()->addMinute());
        $this->assertSame(100, $sms['free']);
        $this->assertSame(0, $sms['billable']);
    }

    /** The importer's bill is built from the same messages the company is billed for. */
    public function test_a_read_message_still_reaches_the_importers_bill(): void
    {
        $package = $this->package();

        $sent = $this->message('warehouse_receipt', ['package_id' => $package->id]);
        $read = $this->message('warehouse_receipt', [
            'package_id' => $package->id,
            'delivery_status' => 'read',
            'provider_reference' => 'ark-live-2',
        ]);

        $candidates = app(PlatformCostService::class)
            ->candidateMessages($this->company, now()->subDay())
            ->pluck('id')
            ->all();

        $this->assertContains($sent->id, $candidates);
        $this->assertContains($read->id, $candidates, 'a read message is a message the platform paid for');
    }

    public function test_the_two_switches_start_off(): void
    {
        $fresh = Company::create([
            'name' => 'New Carrier', 'slug' => 'new-carrier-'.Str::random(5),
            'status' => 'active', 'plan' => 'pilot',
        ]);

        $this->assertFalse((bool) $fresh->importer_bill_show_sms);
        $this->assertFalse((bool) $fresh->importer_bill_show_platform_fee);
        $this->assertSame(100, (int) config('billing.pilot.free_sms'), 'the free pilot allowance is 100 messages');
    }
}
