<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The owner, 29 September 2026, explaining the two words himself:
 *
 *   "The consolidate group simply is a group of packages that belongs to one
 *    owner, that same owner can have other packages but not part of the
 *    consolidation meanwhile both the single item and the consolidated item
 *    will be in the same shipment batch. The shipment batch is which comes
 *    together to fill a container. This goods may come from different importer.
 *    A shipment batch may have multiple consolidated carton of goods from
 *    different importers whose items have been consolidated.
 *
 *    A consolidated package then must be treated like how a package will be
 *    treated but in a different way. So this means we should be able to assign
 *    a consolidated goods to a shipment batch. When I press on a shipment batch
 *    it should be able to open that batch and give me items of that batch."
 *
 * And the two decisions he confirmed:
 *   · one carton of the group not ready  -> REFUSE THE WHOLE GROUP, NAME THE CARTON
 *   · cargo may come off again           -> A CARTON, AND A WHOLE GROUP
 */
class BatchConsolidationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('role', 'company_admin')->firstOrFail();
        $this->customer = Customer::firstOrFail();
    }

    private function package(array $overrides = []): Package
    {
        static $n = 0;
        $n++;

        return Package::create(array_merge([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-CONS-'.$n,
            'courier_tracking_number' => '77'.random_int(100000000, 999999999),
            'description' => 'Grouped goods',
            'shipping_method' => 'air',
            'received_quantity' => 2,
            'actual_weight' => 12.5,
            'length_cm' => 50, 'width_cm' => 40, 'height_cm' => 30,
            'current_status' => 'received_verified_china',
        ], $overrides));
    }

    private function consolidation(Package ...$packages): Consolidation
    {
        $consolidation = Consolidation::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-T'.Str::upper(Str::random(4)),
            'total_cbm' => 0.12,
            'rate_per_cbm' => 300,
            'charge_amount' => 36,
            'status' => 'confirmed',
            'created_by' => $this->admin->id,
        ]);

        foreach ($packages as $package) {
            $package->forceFill(['consolidation_id' => $consolidation->id])->saveQuietly();
        }

        return $consolidation;
    }

    private function secondCompany(): Company
    {
        return Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-'.Str::random(4),
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 2222',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    private function batch(string $method = 'air', string $status = 'loading'): ShipmentBatch
    {
        return ShipmentBatch::create([
            'company_id' => $this->customer->company_id,
            'reference' => 'SHP-'.Str::upper(Str::random(5)),
            'shipping_method' => $method,
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => $status,
            'created_by' => $this->admin->id,
        ]);
    }

    // ── assigning a whole group ────────────────────────────────────────────

    public function test_a_whole_group_goes_onto_a_shipment_in_one_action(): void
    {
        $group = $this->consolidation($a = $this->package(), $b = $this->package(), $c = $this->package());
        $batch = $this->batch();

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $batch->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        foreach ([$a, $b, $c] as $package) {
            $this->assertSame($batch->id, $package->fresh()->shipment_batch_id, 'every carton of the group must move');
        }
    }

    public function test_one_carton_not_ready_refuses_the_whole_group_and_names_it(): void
    {
        $ready = $this->package();
        $notReady = $this->package(['current_status' => 'expected_in_china', 'internal_package_id' => 'CGH-NOTREADY']);
        $group = $this->consolidation($ready, $notReady);
        $batch = $this->batch();

        $response = $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $batch->id])
            ->assertRedirect();

        $error = session('errors')->first('shipment_batch_id');
        $this->assertStringContainsString('Nothing was moved', (string) $error);
        $this->assertStringContainsString('CGH-NOTREADY', (string) $error, 'the refusal must name the carton');

        $this->assertNull($ready->fresh()->shipment_batch_id, 'the ready carton must not move either');
        $this->assertNull($notReady->fresh()->shipment_batch_id);
    }

    public function test_a_carton_already_on_another_shipment_is_named_with_its_shipment(): void
    {
        $elsewhere = $this->batch();
        $onAnother = $this->package(['shipment_batch_id' => $elsewhere->id]);
        $group = $this->consolidation($this->package(), $onAnother);
        $target = $this->batch();

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $target->id]);

        $error = (string) session('errors')->first('shipment_batch_id');
        $this->assertStringContainsString($elsewhere->reference, $error, 'the desk is told which shipment holds it');
        $this->assertSame($elsewhere->id, $onAnother->fresh()->shipment_batch_id, 'nothing moved');
    }

    public function test_an_air_group_will_not_go_on_a_sea_shipment(): void
    {
        $group = $this->consolidation($this->package(['shipping_method' => 'air']));
        $ship = $this->batch('sea');

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $ship->id]);

        $this->assertStringContainsString('AIR', (string) session('errors')->first('shipment_batch_id'));
        $this->assertSame(0, $group->packages()->whereNotNull('shipment_batch_id')->count());
    }

    public function test_another_companys_shipment_cannot_be_used(): void
    {
        $group = $this->consolidation($this->package());
        $other = ShipmentBatch::create([
            'company_id' => $this->secondCompany()->id,
            'reference' => 'OTHER-1', 'shipping_method' => 'air',
            'origin' => 'x', 'destination' => 'y', 'status' => 'loading',
        ]);

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $other->id]);

        $this->assertStringContainsString('could not be found', (string) session('errors')->first('shipment_batch_id'));
        $this->assertSame(0, $group->packages()->whereNotNull('shipment_batch_id')->count());
    }

    public function test_a_whole_group_can_be_added_from_the_shipment_page_too(): void
    {
        $group = $this->consolidation($this->package(), $this->package());
        $batch = $this->batch();

        $this->actingAs($this->admin)
            ->post(route('batches.groups.attach', [$batch, $group]))
            ->assertSessionHas('success');

        $this->assertSame(2, $batch->packages()->count());
    }

    // ── opening a shipment ────────────────────────────────────────────────

    public function test_opening_a_shipment_gives_its_items_grouped_by_importer(): void
    {
        $other = Customer::create([
            'company_id' => $this->customer->company_id,
            'customer_code' => 'C-9002', 'name' => 'Second Importer', 'phone' => '+233 24 000 9002',
            'location' => 'Kumasi', 'is_active' => true,
        ]);

        $batch = $this->batch();

        // Our importer: one consolidated group of three, plus a loose single.
        $group = $this->consolidation(
            $this->package(['shipment_batch_id' => $batch->id]),
            $this->package(['shipment_batch_id' => $batch->id]),
            $this->package(['shipment_batch_id' => $batch->id]),
        );
        $single = $this->package(['shipment_batch_id' => $batch->id, 'internal_package_id' => 'CGH-SINGLE']);

        // Another importer's group on the same container.
        $otherGroup = Consolidation::create([
            'company_id' => $other->company_id, 'customer_id' => $other->id,
            'reference' => 'CONS-OTHER', 'total_cbm' => 0.5, 'rate_per_cbm' => 300,
            'charge_amount' => 150, 'status' => 'confirmed', 'created_by' => $this->admin->id,
        ]);
        $otherPackage = $this->package([
            'customer_id' => $other->id, 'shipment_batch_id' => $batch->id,
            'consolidation_id' => $otherGroup->id, 'internal_package_id' => 'CGH-OTHER-1',
        ]);

        $this->actingAs($this->admin)
            ->get(route('batches.show', $batch))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Batches/Show')
                ->where('batch.reference', $batch->reference)
                ->where('cargo.totals.packages', 5)
                ->has('cargo.importers', 2)
                // Two importers on one container, each with their own cargo:
                // the first has a group (3 cartons of a kind) and a single.
                ->where('cargo.importers.0.groups.0.reference', $group->reference)
                ->where('cargo.importers.0.groups.0.packages_count', 3)
                ->where('cargo.importers.0.groups.0.cartons', 6)
                ->has('cargo.importers.0.singles', 1)
                ->where('cargo.importers.0.singles.0.internal_id', 'CGH-SINGLE')
                ->where('cargo.importers.1.groups.0.reference', 'CONS-OTHER')
                // The measure that leads is the cargo's own (air -> weight).
                ->where('leadMeasure', 'weight'));
    }

    public function test_another_companys_shipment_cannot_be_opened(): void
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->secondCompany()->id,
            'reference' => 'PRIVATE-1', 'shipping_method' => 'air',
            'origin' => 'x', 'destination' => 'y', 'status' => 'loading',
        ]);

        /* 404, not 403: BelongsToCompany's global scope means another company's
           shipment does not exist as far as this user is concerned — the
           Screen never learns that a record is there to be forbidden from.
           (PrintableDocumentsTest asserts the same for a foreign manifest.) */
        $this->actingAs($this->admin)->get(route('batches.show', $batch))->assertNotFound();
    }

    // ── taking cargo off again ────────────────────────────────────────────

    public function test_removing_one_carton_leaves_the_rest_of_the_shipment(): void
    {
        $batch = $this->batch();
        $stay = $this->package(['shipment_batch_id' => $batch->id]);
        $go = $this->package(['shipment_batch_id' => $batch->id]);
        $this->consolidation($stay, $go);

        $this->actingAs($this->admin)
            ->delete(route('batches.packages.detach', [$batch, $go]))
            ->assertSessionHas('success');

        $this->assertNull($go->fresh()->shipment_batch_id);
        $this->assertSame($batch->id, $stay->fresh()->shipment_batch_id);
    }

    public function test_removing_a_whole_group_takes_all_its_cartons_off_at_once(): void
    {
        $batch = $this->batch();
        $group = $this->consolidation(
            $this->package(['shipment_batch_id' => $batch->id]),
            $this->package(['shipment_batch_id' => $batch->id]),
        );
        $single = $this->package(['shipment_batch_id' => $batch->id, 'internal_package_id' => 'CGH-KEEP']);

        $this->actingAs($this->admin)
            ->delete(route('batches.groups.detach', [$batch, $group]))
            ->assertSessionHas('success');

        $this->assertSame(0, $group->packages()->whereNotNull('shipment_batch_id')->count());
        $this->assertSame($batch->id, $single->fresh()->shipment_batch_id, 'a loose carton of another importer stays');
    }

    public function test_a_removed_carton_can_be_added_back(): void
    {
        $batch = $this->batch();
        $group = $this->consolidation($this->package(['shipment_batch_id' => $batch->id]));

        $this->actingAs($this->admin)->delete(route('batches.groups.detach', [$batch, $group]));
        $this->assertSame(0, $batch->packages()->count());

        $this->actingAs($this->admin)
            ->post(route('batches.groups.attach', [$batch, $group]))
            ->assertSessionHas('success');

        $this->assertSame(1, $batch->packages()->count(), 'the round trip must work — a mistake is reversible');
    }

    public function test_a_closed_shipment_takes_cargo_neither_on_nor_off(): void
    {
        $batch = $this->batch('air', 'closed');
        $group = $this->consolidation($this->package(['shipment_batch_id' => $batch->id]));
        $free = $this->package();

        $this->actingAs($this->admin)
            ->post(route('batches.groups.attach', [$batch, $this->consolidation($free)]))
            ->assertSessionHasErrors('group');
        $this->assertNull($free->fresh()->shipment_batch_id);

        $this->actingAs($this->admin)
            ->delete(route('batches.groups.detach', [$batch, $group]))
            ->assertStatus(422);
        $this->assertSame($batch->id, $group->packages()->first()->shipment_batch_id);
    }

    /**
     * Every open shipment is offered, the importer's own method first.
     *
     * This test used to assert the opposite of the method rule the owner set on
     * 30 September 2026: that a shipment of the other method was listed as unable
     * to take the group. It no longer is — the desk is warned and may insist (see
     * ShipmentMethodPriorityTest for the insisting itself). What still stands is
     * that a CLOSED shipment is not offered, and that the one whose method the
     * importer stated leads the list.
     */
    public function test_the_group_page_offers_every_open_shipment_with_the_importers_method_first(): void
    {
        $group = $this->consolidation($this->package(['shipping_method' => 'air']));
        $wrongMethod = $this->batch('sea');
        $fits = $this->batch('air');
        $closed = $this->batch('air', 'closed');

        $this->actingAs($this->admin)
            ->get(route('consolidations.show', $group))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('shipment.choices', function ($choices) use ($fits, $wrongMethod, $closed) {
                    $choices = collect($choices);
                    $fit = $choices->firstWhere('id', $fits->id);
                    $wrong = $choices->firstWhere('id', $wrongMethod->id);

                    $this->assertNotNull($fit);
                    $this->assertNotNull($wrong, 'The other method is offered too — a warning, not a wall.');

                    /* Sorted, not filtered: every open shipment of this company is
                       offered, and the one whose method the importer stated comes
                       before the one the desk would have to overrule. */
                    $this->assertLessThan(
                        $choices->search(fn (array $c) => $c['id'] === $wrongMethod->id),
                        $choices->search(fn (array $c) => $c['id'] === $fits->id),
                        'The importer\'s own method leads the list.'
                    );

                    $this->assertTrue($fit['agrees']);
                    $this->assertSame(0, $fit['against_method']);

                    $this->assertFalse($wrong['agrees']);
                    $this->assertSame(1, $wrong['against_method']);
                    $this->assertStringContainsString('this shipment is SEA', (string) $wrong['against_sentence']);

                    $this->assertNull($choices->firstWhere('id', $closed->id), 'A closed shipment can take nothing, so it is not offered.');

                    return true;
                })
                ->where('shipment.unchosen', 1)
                ->where('shipment.can_assign', true));
    }

    public function test_bulk_take_off_removes_only_the_ticked_cartons_on_this_shipment(): void
    {
        $batch = $this->batch('air', 'loading');
        $ticked = $this->package(['shipment_batch_id' => $batch->id]);
        $kept = $this->package(['shipment_batch_id' => $batch->id]);
        $elsewhere = $this->package();

        $this->actingAs($this->admin)
            ->post(route('batches.packages.detachMany', $batch), ['ids' => [$ticked->id, $elsewhere->id]])
            ->assertSessionHas('success');

        $this->assertNull($ticked->fresh()->shipment_batch_id);
        $this->assertSame($batch->id, $kept->fresh()->shipment_batch_id, 'an unticked carton stays on the shipment');
        $this->assertNull($elsewhere->fresh()->shipment_batch_id, 'a carton that was never on this shipment is not moved');
    }
}
