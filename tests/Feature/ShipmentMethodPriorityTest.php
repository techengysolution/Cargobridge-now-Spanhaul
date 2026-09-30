<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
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
 * The importer's stated method leads; the warehouse may overrule it, out loud.
 *
 * The owner, 30 September 2026, in his own words:
 *
 *   "because they get to select which shipment method, when an item is being
 *    added to a batch and this batch is sea, sea items should appear first, but
 *    if the warehouse decides to still take air to sea prompt first but allow it
 *    they insist. What the importers say the shipment method should be should
 *    always stay a priority when loading to a batch unless the warehouse still
 *    wants to do something else."
 *
 * And, asked what the record should say afterwards, he chose that the carton
 * CHANGES to the shipment's method — it really is travelling that way now, and a
 * record that says otherwise lies to the documents. Asked whether the same
 * prompt-and-allow covers a whole consolidated group he answered "Yes".
 *
 * These tests hold the three moves of that rule in place:
 *   · matching cartons/groups come FIRST in every list, and the others are marked;
 *   · ticking one prompts before anything moves, naming it;
 *   · insisting loads it — and only after every rule that does not bend is met.
 */
class ShipmentMethodPriorityTest extends TestCase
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
            'internal_package_id' => 'CGH-MP-'.$n,
            'courier_tracking_number' => '55'.random_int(100000000, 999999999),
            'description' => 'Carton for the method rule',
            'shipping_method' => 'air',
            'received_quantity' => 1,
            'actual_weight' => 8.5,
            'length_cm' => 40, 'width_cm' => 30, 'height_cm' => 20,
            'current_status' => 'received_verified_china',
            'received_at' => now(),
        ], $overrides));
    }

    private function consolidation(Package ...$packages): Consolidation
    {
        $consolidation = Consolidation::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-M'.Str::upper(Str::random(4)),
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

    /** A second shipping company, for the cross-company checks. */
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
            'reference' => 'SHP-M'.Str::upper(Str::random(5)),
            'shipping_method' => $method,
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => $status,
            'created_by' => $this->admin->id,
        ]);
    }

    private function activityNames(): array
    {
        return ActivityLog::query()->pluck('action')->all();
    }

    // ── the picker ─────────────────────────────────────────────────────────

    public function test_the_picker_lists_the_importers_method_first_and_marks_the_rest(): void
    {
        $ship = $this->batch('sea');

        /* The carton that agrees arrived LAST, so if the list were ordered by
           arrival alone it would sit at the bottom — proving the method is what
           brought it to the top. */
        $air = $this->package(['shipping_method' => 'air', 'received_at' => now()->subHour()]);
        $sea = $this->package(['shipping_method' => 'sea', 'received_at' => now()->subDays(3)]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('batches.candidates', $ship))
            ->assertOk();

        $packages = $response->json('packages');
        $byId = collect($packages)->keyBy('id');

        $this->assertSame($sea->id, $packages[0]['id'], 'The importer\'s own method comes first.');
        $this->assertTrue($byId[$sea->id]['agrees']);
        $this->assertSame('sea', $byId[$sea->id]['declared_method']);

        $this->assertFalse($byId[$air->id]['agrees'], 'A carton the importer said travels air is marked.');
        $this->assertSame('air', $byId[$air->id]['declared_method']);

        /* The counters are the desk's own summary of the list, so they are
           checked against the records rather than against a number that the
           seeded database could change. */
        $received = Package::where('company_id', $this->customer->company_id)
            ->whereNull('shipment_batch_id')
            ->where('current_status', 'received_verified_china');

        $this->assertSame((int) (clone $received)->where('shipping_method', 'sea')->count(), $response->json('total_waiting'));
        $this->assertSame((int) (clone $received)->where('shipping_method', '!=', 'sea')->count(), $response->json('total_other_method'));
        $this->assertSame(
            (int) (clone $received)->count(),
            $response->json('total_waiting') + $response->json('total_other_method'),
            'Together the two counters describe every received carton that is waiting.'
        );
    }

    public function test_the_picker_still_offers_the_other_method_so_the_desk_can_choose(): void
    {
        $ship = $this->batch('sea');
        $air = $this->package(['shipping_method' => 'air']);

        $ids = collect($this->actingAs($this->admin)
            ->getJson(route('batches.candidates', $ship))
            ->assertOk()
            ->json('packages'))->pluck('id');

        $this->assertTrue($ids->contains($air->id), 'Nothing is hidden from the desk — it is marked, not filtered away.');
    }

    // ── one carton the importer said travels differently ───────────────────

    public function test_ticking_a_carton_the_importer_said_travels_otherwise_prompts_before_moving_anything(): void
    {
        $ship = $this->batch('sea');
        $air = $this->package(['shipping_method' => 'air']);

        $this->actingAs($this->admin)
            ->post(route('batches.attach', $ship), ['ids' => [$air->id]]);

        $message = (string) session('errors')->first('ids');

        $this->assertStringContainsString('Nothing was moved.', $message);
        $this->assertStringContainsString('is AIR cargo and this shipment is SEA', $message);
        $this->assertStringContainsString($air->internal_package_id, $message, 'The prompt names the carton.');
        $this->assertStringContainsString('Load them anyway', $message, 'The desk is offered the decision.');

        $this->assertNull($air->fresh()->shipment_batch_id, 'Nothing moved.');
        $this->assertSame('air', $air->fresh()->shipping_method, 'And the importer\'s word still stands.');
    }

    public function test_the_desk_can_insist_and_then_the_cartons_record_follows_the_shipment(): void
    {
        $ship = $this->batch('sea');
        $air = $this->package(['shipping_method' => 'air']);
        $sea = $this->package(['shipping_method' => 'sea']);

        $this->actingAs($this->admin)
            ->post(route('batches.attach', $ship), ['ids' => [$sea->id, $air->id], 'insist' => true]);

        $this->assertSame($ship->id, $air->fresh()->shipment_batch_id);
        $this->assertSame($ship->id, $sea->fresh()->shipment_batch_id);

        /* The owner chose "the carton's record changes to the shipment's
           method": it is really travelling by sea now. */
        $this->assertSame('sea', $air->fresh()->shipping_method);
        $this->assertSame('sea', $sea->fresh()->shipping_method);

        $written = ActivityLog::query()->where('action', 'shipment.method_overridden')->get();
        $this->assertCount(1, $written, 'The overrule is written down for the next person who reads the record.');
        $this->assertStringContainsString('SEA', (string) $written->first()->description);
        $this->assertStringContainsString($air->internal_package_id, (string) $written->first()->description);

        $this->assertStringContainsString('against the method the importer stated', (string) session('success'));
    }

    public function test_insisting_does_not_bend_the_rules_that_do_not_bend(): void
    {
        $ship = $this->batch('sea');
        $notYetReceived = $this->package(['shipping_method' => 'air', 'current_status' => 'package_expected']);

        $this->actingAs($this->admin)
            ->post(route('batches.attach', $ship), ['ids' => [$notYetReceived->id], 'insist' => true]);

        $message = (string) session('errors')->first('ids');

        $this->assertStringContainsString('Nothing was moved', $message);
        $this->assertStringContainsString($notYetReceived->internal_package_id, $message, 'The tick that was wrong is named, not merely counted.');
        $this->assertStringContainsString('has not been received and verified at the China warehouse yet', $message);
        $this->assertNull($notYetReceived->fresh()->shipment_batch_id);
        $this->assertSame('air', $notYetReceived->fresh()->shipping_method, 'An insistence is not a licence to bend everything.');
    }

    // ── a whole consolidated group ─────────────────────────────────────────

    public function test_a_group_whose_importer_said_otherwise_prompts_and_then_loads_whole_on_insist(): void
    {
        $group = $this->consolidation(
            $a = $this->package(['shipping_method' => 'air']),
            $b = $this->package(['shipping_method' => 'air']),
        );
        $ship = $this->batch('sea');

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $ship->id]);

        $message = (string) session('errors')->first('shipment_batch_id');

        $this->assertStringContainsString('Nothing was moved.', $message);
        $this->assertStringContainsString('2 cartons the importer says travel AIR and this shipment is SEA', $message);
        $this->assertSame(0, $group->packages()->whereNotNull('shipment_batch_id')->count());

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $ship->id, 'insist' => true]);

        $this->assertSame(2, $group->packages()->where('shipment_batch_id', $ship->id)->count(), 'The group moves as ONE unit.');
        $this->assertSame(2, $group->packages()->where('shipping_method', 'sea')->count(), 'Both cartons follow the shipment.');
        $this->assertSame(1, ActivityLog::query()->whereIn('action', ['consolidation.attached_to_shipment'])->count());
        $this->assertStringContainsString('Method changed to SEA', (string) ActivityLog::query()->where('action', 'consolidation.attached_to_shipment')->first()->description);
    }

    public function test_the_group_warning_counts_only_the_cartons_that_actually_differ(): void
    {
        /* Three cartons on a SEA shipment: two the importer said travel AIR and
           one already sea. The warning is about the two — naming the carton that
           already agrees would be noise, and naming the wrong number would make
           the desk doubt the rule. */
        $group = $this->consolidation(
            $this->package(['shipping_method' => 'air']),
            $this->package(['shipping_method' => 'air']),
            $sea = $this->package(['shipping_method' => 'sea']),
        );
        $ship = $this->batch('sea');

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $ship->id]);

        $message = (string) session('errors')->first('shipment_batch_id');

        $this->assertStringContainsString('2 cartons the importer says travel AIR', $message);
        $this->assertStringContainsString($group->reference, $message);
        $this->assertSame(0, $group->packages()->whereNotNull('shipment_batch_id')->count(), 'A warning moves nothing at all.');
        $this->assertNull($sea->fresh()->shipment_batch_id);
    }

    public function test_a_group_with_a_carton_that_is_not_ready_hears_about_the_carton_not_the_method(): void
    {
        $group = $this->consolidation(
            $this->package(['shipping_method' => 'air']),
            $notReady = $this->package(['shipping_method' => 'air', 'current_status' => 'package_expected']),
        );
        $ship = $this->batch('sea');

        $this->actingAs($this->admin)
            ->post(route('consolidations.shipment.attach', $group), ['shipment_batch_id' => $ship->id]);

        $message = (string) session('errors')->first('shipment_batch_id');

        $this->assertStringContainsString('has not been received and verified at the China warehouse yet', $message);
        $this->assertStringContainsString($notReady->internal_package_id, $message, 'The whole group is refused, and the carton is named.');
        $this->assertStringNotContainsString('AIR cargo', $message, 'The method question must not hide the real one.');
    }

    public function test_the_group_loads_from_the_shipment_page_under_the_same_rule(): void
    {
        $group = $this->consolidation($this->package(['shipping_method' => 'air']));
        $ship = $this->batch('sea');

        $this->actingAs($this->admin)
            ->post(route('batches.groups.attach', [$ship, $group]));

        $this->assertStringContainsString('travels AIR and this shipment is SEA', (string) session('errors')->first('group'));
        $this->assertSame(0, $group->packages()->whereNotNull('shipment_batch_id')->count());

        $this->actingAs($this->admin)
            ->post(route('batches.groups.attach', [$ship, $group]), ['insist' => true]);

        $this->assertSame(1, $group->packages()->where('shipment_batch_id', $ship->id)->count());
        $this->assertSame(1, $group->packages()->where('shipping_method', 'sea')->count());
    }

    // ── the two lists that offer a group ───────────────────────────────────

    public function test_the_shipment_page_offers_a_disagreeing_group_marked_and_behind_the_others(): void
    {
        $agrees = $this->consolidation($this->package(['shipping_method' => 'air']));
        $differs = $this->consolidation($this->package(['shipping_method' => 'sea']));
        $ship = $this->batch('air');

        $this->actingAs($this->admin)
            ->get(route('batches.show', $ship))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('addableGroups', function ($groups) use ($agrees, $differs) {
                    $groups = collect($groups);

                    // Both are offered — a method that differs is a warning, not a wall.
                    $this->assertSame(2, $groups->count());

                    // The importer's word first: the one that agrees leads.
                    $this->assertSame($agrees->id, $groups[0]['id']);
                    $this->assertTrue($groups[0]['agrees']);
                    $this->assertNull($groups[0]['against_sentence']);

                    $offered = $groups->firstWhere('id', $differs->id);
                    $this->assertFalse($offered['agrees']);
                    $this->assertSame(1, $offered['against_method']);
                    $this->assertStringContainsString('this shipment is AIR', (string) $offered['against_sentence']);
                    $this->assertSame('sea', $offered['declared_method']);

                    return true;
                }));
    }

    public function test_a_closed_shipment_offers_no_groups_at_all(): void
    {
        $this->consolidation($this->package(['shipping_method' => 'air']));
        $closed = $this->batch('air', 'closed');

        $this->actingAs($this->admin)
            ->get(route('batches.show', $closed))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('addableGroups', []));
    }

    // ── the list the desk actually works from ──────────────────────────────

    /**
     * The owner, 30 September 2026: "I see how to group items but I still can't
     * see how to add those groups to a batch or shipment." The list he was
     * looking at said nothing about where a group was. It does now, and these
     * hold that: the state of every row, the counter, and the filter that turns
     * the book into a worklist.
     */
    public function test_the_bills_list_says_where_every_group_is(): void
    {
        $loose = $this->consolidation($this->package(['shipping_method' => 'air']));
        $loaded = $this->consolidation($this->package(['shipping_method' => 'air']));
        $ship = $this->batch('air');
        $loaded->packages()->update(['shipment_batch_id' => $ship->id]);

        $mixed = $this->consolidation(
            $this->package(['shipping_method' => 'air']),
            $this->package(['shipping_method' => 'air']),
        );
        $mixed->packages()->limit(1)->update(['shipment_batch_id' => $ship->id]);

        $this->actingAs($this->admin)
            ->get(route('consolidations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('consolidations.data', function ($rows) use ($loose, $loaded, $mixed, $ship) {
                    $rows = collect($rows)->keyBy('id');

                    $this->assertSame('none', $rows[$loose->id]['shipment_state']);
                    $this->assertSame([], $rows[$loose->id]['on_shipments']);
                    $this->assertSame(1, $rows[$loose->id]['unchosen_count']);

                    $this->assertSame('all', $rows[$loaded->id]['shipment_state']);
                    $this->assertSame($ship->reference, $rows[$loaded->id]['on_shipments'][0]['reference']);
                    $this->assertSame('air', $rows[$loaded->id]['on_shipments'][0]['shipping_method']);
                    $this->assertSame(0, $rows[$loaded->id]['unchosen_count']);

                    // Partly loaded is its own state: the desk has to see this
                    // one, because the rest of the group is still on the floor.
                    $this->assertSame('partly', $rows[$mixed->id]['shipment_state']);
                    $this->assertSame(1, $rows[$mixed->id]['unchosen_count']);

                    return true;
                })
                ->where('canAssign', true)
                /* The strip above the list counts the whole book, not the page. */
                ->where('unassignedCount', fn ($count) => $count >= 2));
    }

    public function test_the_list_can_be_narrowed_to_the_groups_still_waiting_for_a_shipment(): void
    {
        $waiting = $this->consolidation($this->package(['shipping_method' => 'air']));
        $done = $this->consolidation($this->package(['shipping_method' => 'air']));
        $done->packages()->update(['shipment_batch_id' => $this->batch('air')->id]);

        $this->actingAs($this->admin)
            ->get(route('consolidations.index', ['shipment' => 'unassigned']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.shipment', 'unassigned')
                ->where('consolidations.data', function ($rows) use ($waiting, $done) {
                    $ids = collect($rows)->pluck('id');

                    $this->assertTrue($ids->contains($waiting->id), 'a group still waiting is exactly what this filter is for');
                    $this->assertFalse($ids->contains($done->id), 'a group already on a shipment is not waiting');

                    return true;
                }));
    }

    /**
     * The dialog on the list asks this endpoint for the shipments, and gets the
     * same choices, in the same order, with the same marks as the group's page —
     * one rule, one reading (BatchCargo), so the two screens cannot disagree.
     */
    public function test_the_list_picker_is_given_the_same_choices_as_the_group_page(): void
    {
        $group = $this->consolidation($this->package(['shipping_method' => 'air']));
        $agrees = $this->batch('air');
        $differs = $this->batch('sea');
        $closed = $this->batch('air', 'closed');

        $response = $this->actingAs($this->admin)
            ->getJson(route('consolidations.shipments', $group))
            ->assertOk();

        $choices = collect($response->json('choices'));

        /* Counted by rule, not by a fixed number: the seeded database ships open
           shipments of its own, so what matters is that every open shipment is
           offered, the closed one is not, and agreement leads. */
        $this->assertTrue($choices->contains('id', $agrees->id));
        $this->assertTrue($choices->contains('id', $differs->id));
        $this->assertFalse($choices->contains('id', $closed->id), 'a closed shipment can take nothing, so it is not offered');

        $agreesAt = $choices->search(fn (array $choice) => $choice['id'] === $agrees->id);
        $differsAt = $choices->search(fn (array $choice) => $choice['id'] === $differs->id);
        $this->assertLessThan($differsAt, $agreesAt, 'the shipment whose method agrees comes before the one it does not');

        $offered = $choices->firstWhere('id', $differs->id);
        $this->assertFalse($offered['agrees']);
        $this->assertSame('air', $offered['declared_method']);
        $this->assertStringContainsString('this shipment is SEA', (string) $offered['against_sentence']);

        $this->assertSame($group->reference, $response->json('group.reference'));
        $this->assertSame(1, $response->json('unchosen'));
        $this->assertTrue($response->json('can_assign'));
    }

    public function test_another_companys_list_picker_cannot_be_read(): void
    {
        $other = $this->secondCompany();
        $theirAdmin = User::where('company_id', $other->id)->first()
            ?? User::create([
                'company_id' => $other->id, 'name' => 'Their Admin', 'email' => 'their-admin@carrier.test',
                'password' => bcrypt('password'), 'role' => 'company_admin',
            ]);

        $group = $this->consolidation($this->package(['shipping_method' => 'air']));

        $this->actingAs($theirAdmin)
            ->getJson(route('consolidations.shipments', $group))
            ->assertNotFound();
    }
}
