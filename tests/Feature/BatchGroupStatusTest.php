<?php

namespace Tests\Feature;

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Support\PackageTotals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Three owner instructions, 26 September 2026:
 *
 *   1. "When items are added to a shipment batch, that batch should show the
 *      real number of items added to it."
 *   2. "The batch should also be possible to change status and update customers
 *      of their consolidated packages instead of sending them sms individually
 *      for all packages — they get sms for a consolidated group of packages."
 *   3. "In the app, I tell the exact packages and their tracking numbers which
 *      are part of that group and say its status... when packages get
 *      consolidated, they can't act as individually anymore, they act as one
 *      package in many."
 */
class BatchGroupStatusTest extends TestCase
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

    /** A batch carrying cargo, with the given carton count on each package. */
    private function batchWithCartons(array $cartons, string $status = 'received_verified_china'): ShipmentBatch
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->customer->company_id,
            'reference' => 'AIR-'.Str::upper(Str::random(5)),
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => $status,
            'created_by' => $this->admin->id,
        ]);

        foreach ($cartons as $index => $count) {
            Package::create([
                'company_id' => $this->customer->company_id,
                'customer_id' => $this->customer->id,
                'shipment_batch_id' => $batch->id,
                'secure_token' => (string) Str::uuid(),
                'internal_package_id' => 'CGH-'.Str::upper(Str::random(6)),
                'courier_tracking_number' => '77'.random_int(100000000, 999999999),
                'description' => 'Test goods',
                'shipping_method' => 'air',
                'received_quantity' => $count,
                'current_status' => 'received_verified_china',
            ]);
        }

        return $batch;
    }

    /** Clear the seeded batches (and detach their cargo) so counts are exact. */
    private function withoutSeededBatches(): void
    {
        Package::query()->update(['shipment_batch_id' => null]);
        ShipmentBatch::query()->delete();
    }

    /** Put the customer's packages into one consolidated group. */
    private function consolidate(Package ...$packages): Consolidation
    {
        $consolidation = Consolidation::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-'.Str::upper(Str::random(5)),
            'total_cbm' => 1,
            'rate_per_cbm' => 300,
            'charge_amount' => 300,
            'status' => 'confirmed',
            'created_by' => $this->admin->id,
        ]);

        foreach ($packages as $package) {
            $package->forceFill(['consolidation_id' => $consolidation->id])->saveQuietly();
        }

        return $consolidation;
    }

    /**
     * The owner's number: what is really on the batch. Three records holding
     * 4 + 2 + 1 cartons is seven cartons, and the printed load manifest has
     * always said seven. The screen used to say three.
     */
    public function test_the_batch_list_shows_cartons_beside_packages(): void
    {
        // The seeded batches would otherwise sit beside this one in the list.
        $this->withoutSeededBatches();
        $batch = $this->batchWithCartons([4, 2, 1]);

        $this->actingAs($this->admin)->get(route('batches.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Batches/Index')
            ->has('batches.data', 1)
            ->where('batches.data.0.reference', $batch->reference)
            ->where('batches.data.0.packages_count', 3)
            ->where('batches.data.0.cartons_count', 7));

        // Three ways of counting the same cargo must agree: the rule the
        // paperwork uses, the SQL the screens use, and the total itself.
        $php = PackageTotals::of($batch->packages()->get())['cartons'];
        $sql = (int) Package::where('shipment_batch_id', $batch->id)
            ->selectRaw(PackageTotals::cartonsSql().' as cartons')->value('cartons');

        $this->assertSame(7, $php);
        $this->assertSame($php, $sql, 'PackageTotals::of() and PackageTotals::cartonsSql() must not drift apart');
    }

    /**
     * The owner, 29 September 2026, looking at a SEA shipment's card that showed
     * only "10.00 kg": *"prioritize cbm if the package is sea."*
     *
     * The list could not obey him, because it never asked for the volume. Now it
     * does — and the number it shows is the same volume the package records
     * carry and the paperwork prints, so a card cannot advertise one figure
     * while the manifest totals another.
     */
    public function test_the_batch_list_carries_the_volume_a_sea_row_leads_with(): void
    {
        $this->withoutSeededBatches();

        $batch = ShipmentBatch::create([
            'company_id' => $this->customer->company_id,
            'reference' => 'SEA-VOL-1',
            'shipping_method' => 'sea',
            'origin' => 'Guangzhou',
            'destination' => 'Tema',
            'status' => 'received_verified_china',
            'created_by' => $this->admin->id,
        ]);

        // 4 cartons of 100×80×50 cm = 1.600 CBM, and 2 of 50×40×30 = 0.120 CBM.
        foreach ([['4', 100, 80, 50, 900.0], ['2', 50, 40, 30, 120.0]] as [$cartons, $l, $w, $h, $weight]) {
            Package::create([
                'company_id' => $this->customer->company_id,
                'customer_id' => $this->customer->id,
                'shipment_batch_id' => $batch->id,
                'secure_token' => (string) Str::uuid(),
                'internal_package_id' => 'CGH-'.Str::upper(Str::random(6)),
                'courier_tracking_number' => '77'.random_int(100000000, 999999999),
                'description' => 'Test goods',
                'shipping_method' => 'sea',
                'received_quantity' => (int) $cartons,
                'actual_weight' => $weight,
                'length_cm' => $l, 'width_cm' => $w, 'height_cm' => $h,
                'current_status' => 'received_verified_china',
            ]);
        }

        $this->actingAs($this->admin)->get(route('batches.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Batches/Index')
            ->where('batches.data.0.reference', 'SEA-VOL-1')
            ->where('batches.data.0.shipping_method', 'sea')
            ->where('batches.data.0.cartons_count', 6)
            ->where('batches.data.0.packages_sum_actual_weight', fn ($value) => abs((float) $value - 1020.0) < 0.01)
            ->where('batches.data.0.packages_sum_cbm', fn ($value) => abs((float) $value - 1.72) < 0.001));

        // The screen's volume and the records' own volumes are one number.
        $records = round((float) $batch->packages()->get()->sum(fn (Package $package) => $package->cbm), 3);
        /* Aliased away from `cbm`: Package has a `cbm` accessor, and a model
           hydrated with only that column would recompute it from dimensions the
           query never selected — reading zero off a correct sum. */
        $sql = round((float) $batch->packages()
            ->selectRaw('COALESCE(SUM('.Package::volumeExpression('packages').'), 0) as package_volume')
            ->value('package_volume'), 3);

        $this->assertSame(1.72, $records, 'the package records say 1.600 + 0.120 CBM');
        $this->assertSame($records, $sql, 'the list must sum the same volume expression the records use');
    }

    /**
     * The number has to move the moment cargo is added — that is the whole
     * point of "show the real number of items added to it".
     */
    public function test_adding_items_updates_the_numbers_the_batch_shows(): void
    {
        $this->withoutSeededBatches();
        $batch = $this->batchWithCartons([2], 'open_for_assignment');
        $waiting = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-WAITING1',
            'courier_tracking_number' => '778800110022',
            'description' => 'Waiting cargo',
            'shipping_method' => 'air',
            'received_quantity' => 5,
            'current_status' => 'received_verified_china',
        ]);

        $this->actingAs($this->admin)->post(route('batches.attach', $batch))->assertSessionHasNoErrors();

        $this->assertSame($batch->id, $waiting->fresh()->shipment_batch_id);

        // "Attach received cargo" takes everything received and waiting, which
        // is the point of the button — so the assertion is not a fixed total
        // but the rule itself: what the screen shows is what is on the batch.
        $onBatch = $batch->fresh()->packages()->get();
        $cartons = PackageTotals::of($onBatch)['cartons'];

        $this->assertTrue($onBatch->contains(fn (Package $row): bool => $row->id === $waiting->id));
        $this->assertGreaterThanOrEqual(12, $cartons, 'the 5-carton package joined the 2-carton one already on the batch');
        $this->assertGreaterThan(3, $onBatch->count());

        $this->actingAs($this->admin)->get(route('batches.index'))->assertInertia(fn (Assert $page) => $page
            ->where('batches.data.0.reference', $batch->reference)
            ->where('batches.data.0.packages_count', $onBatch->count())
            ->where('batches.data.0.cartons_count', $cartons));
    }

    /**
     * The text is about the group, not about our internal batch. The importer
     * holds the group code (it is printed on every carton in it) and has never
     * seen the batch reference — naming it in an SMS is naming nothing.
     */
    public function test_a_batch_stage_change_sends_one_message_for_the_whole_group(): void
    {
        $this->customer->update(['preferred_channels' => ['sms'], 'communication_consent' => true, 'phone' => '0244000111']);
        $batch = $this->batchWithCartons([], 'loaded');
        $packages = collect(range(1, 5))->map(fn (int $n) => Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-GROUP'.$n,
            'courier_tracking_number' => '43532249'.$n.'0000',
            'description' => 'Grouped goods',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]));
        $consolidation = $this->consolidate(...$packages->all());

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('batches.advance', $batch))->assertSessionHasNoErrors();

        $messages = Notification::where('customer_id', $this->customer->id)->get();

        // One message for five cartons, not five messages — and it is the
        // group's message: tied to the consignment, named by its code.
        $this->assertCount(1, $messages, 'a consolidated group must be announced once, not once per package');
        $message = $messages->first();
        $this->assertSame($consolidation->id, $message->consolidation_id);
        $this->assertSame($batch->id, $message->shipment_batch_id);
        $this->assertStringContainsString($consolidation->reference, $message->rendered_message);
        $this->assertStringNotContainsString($batch->reference, $message->rendered_message, 'the importer has never seen our internal batch code');
        $this->assertStringContainsString('5 packages', $message->rendered_message);
    }

    /**
     * A group holding one carton still has to read like a sentence: "1 package",
     * never "1 packages".
     */
    public function test_a_group_of_one_is_counted_in_the_singular(): void
    {
        $this->customer->update(['preferred_channels' => ['sms'], 'communication_consent' => true, 'phone' => '0244000333']);
        $batch = $this->batchWithCartons([], 'loaded');
        $only = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-ONE1',
            'courier_tracking_number' => '600600600600',
            'description' => 'One carton group',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]);
        $this->consolidate($only);

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('batches.advance', $batch))->assertSessionHasNoErrors();

        $sms = Notification::where('customer_id', $this->customer->id)->where('channel', 'sms')->firstOrFail();
        $this->assertStringContainsString('1 package)', $sms->rendered_message);
        $this->assertStringNotContainsString('1 packages', $sms->rendered_message);
    }

    /**
     * A group can hold two hundred cartons, so the text says the group, its
     * size and its stage — never a list of numbers. The itemised answer lives
     * in the app, where a list can be read.
     */
    public function test_a_group_text_carries_no_tracking_numbers_and_the_app_row_does(): void
    {
        $this->customer->update(['preferred_channels' => ['sms', 'app'], 'communication_consent' => true, 'phone' => '0244000222']);
        $batch = $this->batchWithCartons([], 'loaded');
        $packages = collect(range(1, 15))->map(fn (int $n) => Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-BIG'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'courier_tracking_number' => '55'.str_pad((string) $n, 10, '0', STR_PAD_LEFT),
            'description' => 'Bulk goods',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]));
        $consolidation = $this->consolidate(...$packages->all());

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('batches.advance', $batch))->assertSessionHasNoErrors();

        $rows = Notification::where('customer_id', $this->customer->id)->get();
        $sms = $rows->firstWhere('channel', 'sms');
        $inApp = $rows->firstWhere('channel', 'app');

        $this->assertNotNull($sms);
        $this->assertNotNull($inApp);

        // The text: the group, how big it is, and where it is now.
        $this->assertStringContainsString($consolidation->reference, $sms->rendered_message);
        $this->assertStringContainsString('15 packages', $sms->rendered_message);
        $this->assertStringNotContainsString('550000000001', $sms->rendered_message);

        // The app copy carries the detail — twelve shown, the rest counted,
        // exactly as every other long list in this product behaves.
        $this->assertStringContainsString('550000000001', $inApp->rendered_message);
        $this->assertStringContainsString('and 3 more', $inApp->rendered_message);
    }

    /**
     * No regression: cargo that was never consolidated keeps the message it
     * has always had, in the same shape, for the same reasons. A batch can
     * carry both, and the two must not bleed into each other.
     */
    public function test_loose_cargo_keeps_the_original_batch_message(): void
    {
        $this->customer->update(['preferred_channels' => ['app'], 'communication_consent' => true]);
        $batch = $this->batchWithCartons([], 'loaded');

        $grouped = collect(range(1, 2))->map(fn (int $n) => Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-MIX'.$n,
            'courier_tracking_number' => '99000000000'.$n,
            'description' => 'Grouped',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]));
        $consolidation = $this->consolidate(...$grouped->all());

        $loose = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-LOOSE1',
            'courier_tracking_number' => '112233445566',
            'description' => 'Loose cargo',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]);

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('batches.advance', $batch))->assertSessionHasNoErrors();

        $rows = Notification::where('customer_id', $this->customer->id)->get();
        $this->assertCount(2, $rows, 'one message for the group, one for the loose cargo');

        $groupRow = $rows->firstWhere('consolidation_id', $consolidation->id);
        $looseRow = $rows->first(fn (Notification $row): bool => $row->consolidation_id === null);

        $this->assertNotNull($groupRow);
        $this->assertStringContainsString($consolidation->reference, $groupRow->rendered_message);

        // The loose row is the old message: the batch reference and the
        // tracking numbers, unchanged.
        $this->assertNotNull($looseRow);
        $this->assertStringContainsString($batch->reference, $looseRow->rendered_message);
        $this->assertStringContainsString('112233445566', $looseRow->rendered_message);
    }

    /**
     * The screen half of the same rule: the importer's own portal shows each
     * group, every carton inside it with its tracking number, and the stage
     * the group has reached.
     */
    public function test_the_importer_portal_shows_the_group_with_its_cartons_and_stage(): void
    {
        $this->customer->update(['preferred_locale' => 'en']);
        $batch = $this->batchWithCartons([], 'in_transit');
        $grouped = collect(range(1, 3))->map(fn (int $n) => Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-PORT'.$n,
            'courier_tracking_number' => '44770090000'.$n,
            'description' => 'Portal goods',
            'shipping_method' => 'air',
            'received_quantity' => 2,
            'current_status' => $n === 3 ? 'received_verified_china' : 'in_transit',
        ]));
        $consolidation = $this->consolidate(...$grouped->all());

        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $this->customer));

        $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Dashboard')
            ->has('consolidations', 1)
            ->where('consolidations.0.reference', $consolidation->reference)
            ->where('consolidations.0.cartons', 6)
            ->has('consolidations.0.packages', 3)
            ->where('consolidations.0.packages.0.tracking', '447700900001')
            ->where('consolidations.0.packages.0.status', 'in_transit')
            // A group is only as far along as its slowest carton, and the page
            // says which stage that is.
            ->where('consolidations.0.stage', 'received_verified_china')
            ->where('consolidations.0.all_at_one_stage', false)
            ->where('consolidations.0.stage_label', 'Received & verified'));
    }

    /**
     * A draft group is staff's working copy — the importer sees a group once
     * it has left the desk, never mid-preparation.
     */
    public function test_a_draft_group_is_not_shown_to_the_importer(): void
    {
        $batch = $this->batchWithCartons([]);
        $package = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-DRAFT1',
            'courier_tracking_number' => '300300300300',
            'description' => 'Draft group goods',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]);

        $draft = Consolidation::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-DRAFTING',
            'total_cbm' => 1,
            'charge_amount' => 100,
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);
        $package->forceFill(['consolidation_id' => $draft->id])->saveQuietly();

        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $this->customer));

        $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Dashboard')
            ->has('consolidations', 0));
    }
}
