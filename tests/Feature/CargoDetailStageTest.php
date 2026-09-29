<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Where a company records cargo details.
 *
 * Some offices weigh and measure each carton in China as it arrives; others do it
 * when the cargo reaches Ghana, and the China desk only logs what came in. The
 * company chooses, and both halves have to work: the receiving desk must not
 * demand numbers that office does not take, and the Ghana desk must be able to
 * record them later so the bill still has a volume to charge on.
 */
class CargoDetailStageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function company(): Company
    {
        return Company::firstOrFail();
    }

    private function staff(Company $company, string $role): User
    {
        return User::create([
            'company_id' => $company->id,
            'name' => ucfirst($role).' Tester',
            'email' => $role.'.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function package(Company $company, array $overrides = []): Package
    {
        return Package::create(array_merge([
            'company_id' => $company->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-DET-'.Str::random(5),
            'courier_tracking_number' => (string) random_int(43000000000000, 43999999999999),
            'shipping_mark' => 'GT(DET-01)',
            'expected_quantity' => 3,
            'current_status' => 'package_expected',
        ], $overrides));
    }

    // ------------------------------------------------------- the receiving desk

    public function test_a_company_that_measures_in_ghana_receives_a_carton_without_weights(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $warehouse = Warehouse::query()->where('company_id', $company->id)->firstOrFail();
        $package = $this->package($company);

        $this->actingAs($this->staff($company, 'china_warehouse'))
            ->post(route('receive.store', $package), ['warehouse_id' => $warehouse->id])
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('received_verified_china', $package->current_status, 'the carton is received and the importer notified');
        $this->assertNull($package->actual_weight, 'no weight was invented at the desk');
        $this->assertNull($package->length_cm);
        $this->assertNull($package->warehouse_location);
        $this->assertSame('unverified', $package->condition, 'nobody has opened the carton yet');
    }

    public function test_a_company_that_measures_in_china_is_still_asked_for_the_numbers(): void
    {
        $company = $this->company();
        $warehouse = Warehouse::query()->where('company_id', $company->id)->firstOrFail();
        $package = $this->package($company);

        $this->actingAs($this->staff($company, 'china_warehouse'))
            ->post(route('receive.store', $package), ['warehouse_id' => $warehouse->id])
            ->assertSessionHasErrors(['actual_weight', 'received_quantity', 'condition', 'warehouse_location']);

        $this->assertSame('package_expected', $package->fresh()->current_status, 'and nothing was received');
    }

    // ----------------------------------------------------------- the Ghana desk

    public function test_the_worklist_shows_only_arrived_cartons_missing_details(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);

        $waiting = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()->subDays(3)]);
        $this->package($company, [
            'current_status' => 'arrived_ghana', 'received_at' => now()->subDays(2),
            'actual_weight' => 12.5, 'length_cm' => 60, 'width_cm' => 40, 'height_cm' => 40,
        ]);
        // Still in China: not this desk's work yet.
        $this->package($company, ['current_status' => 'received_verified_china']);

        $response = $this->actingAs($this->staff($company, 'ghana_operations'))
            ->get(route('packages.details'))
            ->assertOk();

        $props = $response->viewData('page')['props'];
        $this->assertSame(1, $props['waiting']);
        $this->assertCount(1, $props['rows']);
        $this->assertSame($waiting->internal_package_id, $props['rows'][0]['internal_package_id']);
        $this->assertSame(3, $props['rows'][0]['arrived_days_ago']);
    }

    public function test_the_worklist_tells_an_empty_desk_apart_from_a_finished_one(): void
    {
        /* Two different facts produce the same empty list, and the screen used to
           say the wrong one for the common case. The owner, opening this screen
           on his own account on 29 September 2026, was told "Every arrived carton
           has its details recorded. Nothing is waiting" — while in truth nothing
           of his had arrived in Ghana at all (nine cartons: three in the China
           warehouse, six loaded for shipment). "Given is done" is a fine
           sentence when it is true, and a misleading one when the desk has never
           seen any cargo. The page now receives both counts. */
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $staff = $this->staff($company, 'ghana_operations');

        // The demo company's own cartons are measured and out of the way; this
        // test is about the two shapes of an EMPTY worklist, so start from none.
        Package::where('company_id', $company->id)->delete();

        // Everything is still in China: nothing waiting, nothing arrived either.
        $this->package($company, ['current_status' => 'received_verified_china']);
        $this->package($company, ['current_status' => 'in_transit']);

        $props = $this->actingAs($staff)->get(route('packages.details'))->assertOk()->viewData('page')['props'];
        $this->assertSame(0, $props['waiting']);
        $this->assertSame(0, $props['arrived'], 'no carton has reached Ghana yet');

        // One lands without details: it is this desk's work, and the desk knows cargo is here.
        $carton = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $props = $this->actingAs($staff)->get(route('packages.details'))->assertOk()->viewData('page')['props'];
        $this->assertSame(1, $props['waiting']);
        $this->assertSame(1, $props['arrived']);

        // Measured: waiting is empty again, but a carton has still been here.
        $this->actingAs($staff)->post(route('packages.details.store', $carton), [
            'actual_weight' => 9, 'length_cm' => 30, 'width_cm' => 30, 'height_cm' => 30,
        ])->assertSessionHasNoErrors();

        $props = $this->actingAs($staff)->get(route('packages.details'))->assertOk()->viewData('page')['props'];
        $this->assertSame(0, $props['waiting']);
        $this->assertSame(1, $props['arrived'], 'the measured carton is still in Ghana');
    }

    public function test_recording_details_fills_in_the_volume_without_moving_the_cargo(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $this->assertSame(0.0, (float) $package->cbm, 'nothing to bill on until the carton is measured');

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->post(route('packages.details.store', $package), [
                'received_quantity' => 2,
                'actual_weight' => 18.5,
                'length_cm' => 60, 'width_cm' => 40, 'height_cm' => 50,
                'warehouse_location' => 'A-12',
            ])
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('arrived_ghana', $package->current_status, 'measuring a carton does not move it');
        $this->assertSame('18.50', (string) $package->actual_weight);
        $this->assertSame('A-12', $package->warehouse_location);
        // 0.6 × 0.4 × 0.5 = 0.12 CBM per carton, two cartons.
        $this->assertSame(0.24, round($package->cbm, 3));
    }

    public function test_a_china_warehouse_role_cannot_work_the_ghana_desk(): void
    {
        $company = $this->company();
        $this->actingAs($this->staff($company, 'china_warehouse'))
            ->get(route('packages.details'))
            ->assertForbidden();
    }

    public function test_another_companys_carton_cannot_be_edited_through_the_worklist(): void
    {
        $company = $this->company();
        $other = Company::create([
            'name' => 'Other Carrier', 'slug' => 'other-'.Str::random(5),
            'contact_name' => 'O', 'contact_email' => 'o@carrier.test', 'contact_phone' => '+233 20 000 3333',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
        $theirPackage = $this->package($other, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        // Another company's carton is not merely refused, it is not found: the
        // model's company scope hides it, so nothing leaks about who owns it.
        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->post(route('packages.details.store', $theirPackage), ['actual_weight' => 5])
            ->assertNotFound();

        $this->assertNull($theirPackage->fresh()->actual_weight);
    }

    // --------------------------------------------------------------- the choice

    public function test_the_company_saves_where_it_records_details(): void
    {
        $company = $this->company();
        $admin = $this->staff($company, 'company_admin');

        $this->actingAs($admin)
            ->put(route('company.settings.update'), ['cargo_detail_stage' => 'ghana'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ghana', $company->fresh()->cargo_detail_stage);

        $this->actingAs($admin)
            ->put(route('company.settings.update'), ['cargo_detail_stage' => 'nowhere'])
            ->assertSessionHasErrors('cargo_detail_stage');
        $this->assertSame('ghana', $company->fresh()->cargo_detail_stage, 'the old answer stands');

        $this->actingAs($admin)
            ->put(route('company.settings.update'), ['cargo_detail_stage' => 'both'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($company->fresh()->recordsDetailsInChina());
        $this->assertTrue($company->fresh()->recordsDetailsInGhana());
    }

    // ------------------------------------------------------------- the photos

    public function test_a_carton_can_be_photographed_while_it_is_measured(): void
    {
        Storage::fake('public');
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $photo = 'data:image/jpeg;base64,'.base64_encode(random_bytes(4096));

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->postJson(route('packages.details.photo', $package), ['photo' => $photo])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('photos', 1);

        $attachment = $package->attachments()->where('type', 'cargo_detail')->firstOrFail();
        $this->assertTrue(Storage::disk('public')->exists($attachment->path), 'the image is stored');
        $this->assertSame(4096, (int) $attachment->size_bytes);
        $this->assertFalse($attachment->customer_visible, 'warehouse photos stay staff material');

        // A photo records a carton; it does not move it.
        $this->assertSame('arrived_ghana', $package->fresh()->current_status);
    }

    public function test_a_file_that_is_not_a_photo_is_refused(): void
    {
        Storage::fake('public');
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->postJson(route('packages.details.photo', $package), ['photo' => 'not-an-image'])
            ->assertStatus(422);

        $this->assertSame(0, $package->attachments()->count());
    }

    public function test_another_companys_carton_cannot_be_photographed(): void
    {
        Storage::fake('public');
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $other = Company::create([
            'name' => 'Other Carrier', 'slug' => 'other-'.Str::random(5),
            'contact_name' => 'O', 'contact_email' => 'o@carrier.test', 'contact_phone' => '+233 20 000 3333',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
        $theirPackage = $this->package($other, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->postJson(route('packages.details.photo', $theirPackage), [
                'photo' => 'data:image/jpeg;base64,'.base64_encode(random_bytes(4096)),
            ])
            ->assertNotFound();

        $this->assertSame(0, $theirPackage->attachments()->count());
    }

    public function test_the_worklist_says_which_cartons_already_have_a_photo(): void
    {
        Storage::fake('public');
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->postJson(route('packages.details.photo', $package), [
                'photo' => 'data:image/jpeg;base64,'.base64_encode(random_bytes(4096)),
            ])
            ->assertOk();

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->get(route('packages.details'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Packages/Details')
                ->where('rows.0.id', $package->id)
                ->where('rows.0.photos', 1));
    }
}
