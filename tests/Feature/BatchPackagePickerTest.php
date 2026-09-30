<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Adding cargo to a shipment from the Shipments page itself.
 *
 * The menu on that page used to offer one blunt action — "attach received
 * cargo" — which swept up every waiting package of the shipment's method with
 * no choice at all. The owner asked to pick: a list of the packages that have
 * no shipment yet, tick the ones he wants, add them.
 *
 * What matters here is not the panel but the rule behind it, which is the same
 * one attach() has always used: received and verified, no shipment yet, this
 * shipment's own air/sea method, this company only. And one more thing the
 * blunt action never had to face — if the desk ticks a set and one of them
 * cannot go, nothing is attached at all, because attaching three of four and
 * saying nothing is how cargo goes missing between two screens.
 */
class BatchPackagePickerTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $china;

    protected Warehouse $warehouse;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $this->warehouse = Warehouse::where('code', 'CAN-01')->firstOrFail();
        $this->customer = Customer::where('company_id', $this->admin->company_id)->firstOrFail();

        // The seeder has no China desk account; the receiving tests build one.
        $this->china = User::create([
            'company_id' => $this->admin->company_id, 'name' => 'China Desk',
            'email' => 'china-picker@techengysolutions.com', 'phone' => '+86 20 0000 0000',
            'role' => 'china_warehouse', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    /** A received, verified package with no shipment — ready to be loaded. */
    private function received(string $tracking, string $method = 'air', ?Customer $customer = null, ?int $companyId = null): Package
    {
        $customer ??= $this->customer;

        return Package::create([
            'company_id' => $companyId ?? $this->admin->company_id,
            'customer_id' => $customer->id,
            'warehouse_id' => $this->warehouse->id,
            'courier_tracking_number' => $tracking,
            'secure_token' => \Illuminate\Support\Str::random(32),
            'internal_package_id' => 'GT-'.$tracking,
            'shipping_mark' => $customer->customer_code,
            'shipping_method' => $method,
            'expected_quantity' => 2,
            'current_status' => 'received_verified_china',
            'received_at' => now(),
        ]);
    }

    private function batch(string $reference = 'AIR-PICK-01', string $method = 'air', string $status = 'open_for_assignment'): ShipmentBatch
    {
        return ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => $reference, 'shipping_method' => $method,
            'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => $status,
            'created_by' => $this->admin->id,
        ]);
    }

    /* ── who is offered ─────────────────────────────────────────────── */

    /**
     * The list is a priority order, not a filter.
     *
     * Until 30 September 2026 this test asserted that a sea package was not
     * offered on an air shipment at all. The owner changed the rule that day: the
     * importer's stated method is the priority, so the carton that agrees leads
     * the list, and one stated otherwise is still offered — marked, last, and
     * loadable only when the desk insists (ShipmentMethodPriorityTest holds the
     * insisting itself). What has not changed is that cargo already loaded, cargo
     * nobody received and another company's cargo are not offered at all.
     */
    public function test_the_picker_offers_received_unshipped_packages_with_the_importers_method_first(): void
    {
        $waiting = $this->received('PICK-001');
        $this->received('PICK-SEA-1', 'sea');
        $already = $this->received('PICK-ON-A-BATCH');
        $already->update(['shipment_batch_id' => $this->batch('AIR-OTHER-01')->id]);
        $unreceived = Package::create([
            'company_id' => $this->admin->company_id, 'customer_id' => $this->customer->id,
            'courier_tracking_number' => 'PICK-NOT-YET', 'secure_token' => \Illuminate\Support\Str::random(32),
            'internal_package_id' => 'GT-PICK-NOT-YET', 'shipping_method' => 'air',
            'current_status' => 'expected', 'expected_quantity' => 1,
        ]);

        $batch = $this->batch('AIR-PICK-02');

        $response = $this->actingAs($this->admin)->getJson(route('batches.candidates', $batch))->assertOk();

        $rows = $response->json('packages');
        $trackings = array_column($rows, 'tracking');

        $this->assertContains('PICK-001', $trackings);
        $this->assertContains('PICK-SEA-1', $trackings, 'it is offered and marked, not hidden — the desk decides');
        $this->assertNotContains('PICK-ON-A-BATCH', $trackings, 'cargo already loaded on a shipment is not free');
        $this->assertNotContains('PICK-NOT-YET', $trackings, 'cargo nobody has received cannot be loaded');

        $agrees = array_column(array_filter($rows, fn (array $row) => $row['agrees']), 'tracking');
        $differs = array_column(array_filter($rows, fn (array $row) => ! $row['agrees']), 'tracking');

        $this->assertContains('PICK-001', $agrees);
        $this->assertContains('PICK-SEA-1', $differs, 'the row says which method the importer stated');
        $this->assertNotContains('PICK-001', $differs);

        // The importer's own method comes first: no disagreeing row may sit above
        // an agreeing one. This is the priority the owner asked for, in order.
        $lastAgreeing = max(array_keys(array_map(fn (array $row) => $row['agrees'], $rows)));
        $this->assertFalse($rows[$lastAgreeing]['agrees']);
        $firstAgreeing = array_search(true, array_map(fn (array $row) => $row['agrees'], $rows), true);
        if (array_search(false, array_map(fn (array $row) => $row['agrees'], $rows), true) !== false) {
            $firstDisagreeing = array_search(false, array_map(fn (array $row) => $row['agrees'], $rows), true);
            $this->assertLessThan($firstDisagreeing, $firstAgreeing, 'an agreeing row leads every disagreeing one');
        }

        // The seed itself ships a few received air packages with no shipment, so
        // the counts are asserted against the list rather than a fixed number:
        // what matters is the rule, and that every offered row really is free.
        $this->assertSame(count($trackings), $response->json('total_waiting') + $response->json('total_other_method'));
        $this->assertSame(count($agrees), $response->json('total_waiting'));
        $this->assertSame(count($differs), $response->json('total_other_method'));
        $this->assertNotEmpty($trackings);
        foreach ($rows as $row) {
            $this->assertGreaterThanOrEqual(1, $row['cartons'], 'every row states how many cartons it is');
            $this->assertSame(
                $row['agrees'],
                $row['declared_method'] === 'air',
                "a row agrees exactly when the importer stated this shipment's own method"
            );
        }
        $this->assertSame($batch->reference, $response->json('batch.reference'));
        $this->assertSame('air', $response->json('batch.shipping_method'));
    }

    public function test_the_picker_never_offers_another_companys_cargo(): void
    {
        $other = \App\Models\Company::create(['name' => 'Other Freight', 'slug' => 'other-freight', 'status' => 'active']);
        $otherCustomer = Customer::create([
            'company_id' => $other->id, 'customer_code' => 'C-9001', 'name' => 'Other Importer',
            'phone' => '+233 24 000 0000', 'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $theirPackage = Package::create([
            'company_id' => $other->id, 'customer_id' => $otherCustomer->id,
            'courier_tracking_number' => 'THEIRS-001', 'secure_token' => \Illuminate\Support\Str::random(32),
            'internal_package_id' => 'GT-THEIRS-001', 'shipping_method' => 'air',
            'expected_quantity' => 1, 'current_status' => 'received_verified_china', 'received_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->getJson(route('batches.candidates', $this->batch('AIR-PICK-03')))->assertOk();

        $this->assertNotContains('THEIRS-001', array_column($response->json('packages'), 'tracking'));

        // And it cannot be added by naming it directly, either.
        $this->actingAs($this->admin)
            ->post(route('batches.attach', $this->batch('AIR-PICK-04')), ['ids' => [$theirPackage->id]])
            ->assertSessionHasErrors('ids');
        $this->assertNull($theirPackage->refresh()->shipment_batch_id);
    }

    public function test_the_picker_searches_by_tracking_mark_or_importer(): void
    {
        $this->received('PICKFIND-001');
        $this->received('ZZZ-999');
        $batch = $this->batch('AIR-PICK-05');

        $byTracking = $this->actingAs($this->admin)->getJson(route('batches.candidates', $batch).'?q=PICKFIND')->assertOk();
        $this->assertSame(['PICKFIND-001'], array_column($byTracking->json('packages'), 'tracking'));

        $byMark = $this->actingAs($this->admin)->getJson(route('batches.candidates', $batch).'?q='.$this->customer->customer_code)->assertOk();
        $this->assertContains('PICKFIND-001', array_column($byMark->json('packages'), 'tracking'));

        $byName = $this->actingAs($this->admin)->getJson(route('batches.candidates', $batch).'?q='.urlencode($this->customer->name))->assertOk();
        $this->assertContains('PICKFIND-001', array_column($byName->json('packages'), 'tracking'));

        $none = $this->actingAs($this->admin)->getJson(route('batches.candidates', $batch).'?q=NOSUCHTHING')->assertOk();
        $this->assertSame([], $none->json('packages'));
    }

    /* ── what happens when they are added ───────────────────────────── */

    public function test_ticking_a_few_packages_adds_exactly_those_and_leaves_the_rest_waiting(): void
    {
        $one = $this->received('ADD-001');
        $two = $this->received('ADD-002');
        $three = $this->received('ADD-003');
        $batch = $this->batch('AIR-PICK-06');

        $this->actingAs($this->admin)
            ->post(route('batches.attach', $batch), ['ids' => [$one->id, $three->id]])
            ->assertRedirect()
            ->assertSessionHas('success', '2 package(s) added to '.$batch->reference.'.');

        $this->assertSame($batch->id, $one->refresh()->shipment_batch_id);
        $this->assertSame($batch->id, $three->refresh()->shipment_batch_id);
        $this->assertNull($two->refresh()->shipment_batch_id, 'an unticked package must stay where it was');
    }

    public function test_a_ticked_set_with_one_package_that_cannot_go_attaches_nothing(): void
    {
        $fine = $this->received('MIX-001');
        $seaPackage = $this->received('MIX-SEA', 'sea');
        $batch = $this->batch('AIR-PICK-07');

        $this->actingAs($this->admin)
            ->post(route('batches.attach', $batch), ['ids' => [$fine->id, $seaPackage->id]])
            ->assertSessionHasErrors('ids');

        $this->assertNull($fine->refresh()->shipment_batch_id, 'a half-applied attach is worse than a refusal');
        $this->assertNull($seaPackage->refresh()->shipment_batch_id);
        $this->assertSame(0, $batch->packages()->count());
    }

    public function test_adding_nothing_is_refused_and_attaching_everything_still_works(): void
    {
        $one = $this->received('ALL-001');
        $two = $this->received('ALL-002');

        $empty = $this->batch('AIR-PICK-08');
        $this->actingAs($this->admin)->post(route('batches.attach', $empty), ['ids' => []])->assertSessionHasErrors('ids');
        $this->assertSame(0, $empty->packages()->count());

        // No list at all keeps the old meaning: everything the warehouse is holding.
        $all = $this->batch('AIR-PICK-09');
        $this->actingAs($this->admin)->post(route('batches.attach', $all))->assertRedirect();
        $this->assertSame($all->id, $one->refresh()->shipment_batch_id);
        $this->assertSame($all->id, $two->refresh()->shipment_batch_id);
    }

    public function test_a_closed_shipment_takes_no_more_cargo_through_either_door(): void
    {
        $package = $this->received('CLOSED-001');
        $batch = $this->batch('AIR-PICK-10', 'air', 'closed');

        $this->actingAs($this->china)->post(route('batches.attach', $batch), ['ids' => [$package->id]])->assertStatus(422);

        $this->assertNull($package->refresh()->shipment_batch_id);
    }

    public function test_the_picker_shows_the_importer_and_the_carton_count_the_manifest_will_print(): void
    {
        $package = $this->received('COUNT-001');
        $package->update(['received_quantity' => 4]);

        $response = $this->actingAs($this->admin)->getJson(route('batches.candidates', $this->batch('AIR-PICK-11')))->assertOk();
        $row = collect($response->json('packages'))->firstWhere('tracking', 'COUNT-001');

        $this->assertSame(4, $row['cartons'], 'the picker must count cartons the way the manifest does');
        $this->assertSame($this->customer->name, $row['customer']);
        $this->assertSame($this->customer->customer_code, $row['mark']);
    }
}
