<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Who recorded a carton's weight and measurements, and when.
 *
 * The four numbers on a carton are what the importer is billed from, and two
 * offices handle the same carton: China logs what came in, Ghana weighs and
 * measures what arrives. The stamp answers the only question that matters when a
 * weight is disputed — who wrote this down, where, and on what day — and it is
 * written once, by the first desk to complete the numbers, so a later correction
 * from the other office changes the figures without taking credit for them.
 */
class PackageDetailsStampTest extends TestCase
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
            'name' => ucfirst(str_replace('_', ' ', $role)).' Tester',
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
            'internal_package_id' => 'CGH-STP-'.Str::random(5),
            'courier_tracking_number' => (string) random_int(43000000000000, 43999999999999),
            'shipping_mark' => 'GT(STAMP-01)',
            'expected_quantity' => 3,
            'current_status' => 'package_expected',
        ], $overrides));
    }

    /** The measurements a bill needs, in the shape the forms post them. */
    private function measurements(array $overrides = []): array
    {
        return array_merge([
            'actual_weight' => 18.5,
            'length_cm' => 60,
            'width_cm' => 40,
            'height_cm' => 50,
        ], $overrides);
    }

    // ------------------------------------------------------- the Ghana desk

    public function test_the_ghana_desk_stamps_the_date_and_the_person_who_measured(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()->subDays(2)]);
        $measurer = $this->staff($company, 'ghana_operations');

        $this->assertNull($package->details_completed_at, 'nothing is stamped before anyone measures');

        $this->actingAs($measurer)
            ->post(route('packages.details.store', $package), $this->measurements(['warehouse_location' => 'A-12']))
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('ghana', $package->details_source, 'the desk that did the work is named');
        $this->assertSame($measurer->id, $package->details_completed_by, 'and the person who did it');
        $this->assertNotNull($package->details_completed_at);
        $this->assertFalse($package->detailsPending(), 'a measured carton is no longer waiting');
    }

    public function test_a_carton_missing_one_measurement_is_not_stamped_as_complete(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);

        $this->actingAs($this->staff($company, 'ghana_operations'))
            ->post(route('packages.details.store', $package), $this->measurements(['height_cm' => null]))
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertNull($package->details_completed_at, 'three of four numbers is not a complete record');
        $this->assertNull($package->details_source);
        $this->assertTrue($package->detailsPending(), 'and the carton still asks for the tape measure');
    }

    public function test_a_correction_keeps_the_original_date_and_the_person_who_measured(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()->subDay()]);
        $measurer = $this->staff($company, 'ghana_operations');

        $this->actingAs($measurer)
            ->post(route('packages.details.store', $package), $this->measurements())
            ->assertSessionHasNoErrors();

        $stamped = $package->fresh()->details_completed_at;

        // The China desk notices the weight was read off the wrong scale and
        // corrects it through the package editor.
        $this->actingAs($this->staff($company, 'china_warehouse'))
            ->put(route('packages.update', $package), ['actual_weight' => 21.25])
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('21.25', (string) $package->actual_weight, 'the figure is corrected');
        $this->assertSame($measurer->id, $package->details_completed_by, 'but the measuring is still hers');
        $this->assertSame('ghana', $package->details_source, 'and still belongs to the Ghana desk');
        $this->assertSame(
            $stamped->timestamp,
            $package->details_completed_at->timestamp,
            'the date is when the carton was measured, not when it was last edited'
        );
    }

    // ------------------------------------------------------- the China desk

    public function test_the_china_desk_is_named_when_it_completes_the_measurements(): void
    {
        $company = $this->company();
        $warehouseStaff = $this->staff($company, 'china_warehouse');
        $package = $this->package($company, ['current_status' => 'received_verified_china', 'received_at' => now()]);

        $this->actingAs($warehouseStaff)
            ->put(route('packages.update', $package), $this->measurements())
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('china', $package->details_source);
        $this->assertSame($warehouseStaff->id, $package->details_completed_by);
        $this->assertNotNull($package->details_completed_at);
    }

    public function test_a_company_administrator_typing_the_numbers_in_does_not_invent_a_desk(): void
    {
        $company = $this->company();
        $package = $this->package($company, ['current_status' => 'received_verified_china', 'received_at' => now()]);
        $admin = $this->staff($company, 'company_admin');

        $this->actingAs($admin)
            ->put(route('packages.update', $package), $this->measurements())
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertNull($package->details_source, 'the desk is left blank rather than guessed at');
        $this->assertSame($admin->id, $package->details_completed_by, 'the person and the date are still recorded');
        $this->assertNotNull($package->details_completed_at);
    }

    // -------------------------------------------------- the pending signal

    public function test_a_carton_that_has_not_arrived_is_not_shown_as_waiting_to_be_measured(): void
    {
        $company = $this->company();

        $expected = $this->package($company, ['current_status' => 'package_expected']);
        $this->assertFalse($expected->detailsPending(), 'an expected carton has nothing to measure yet');

        $arrived = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()]);
        $this->assertTrue($arrived->detailsPending(), 'an arrived carton does');
    }

    // ------------------------------------------------------- the package page

    public function test_the_package_page_names_the_person_who_recorded_the_details(): void
    {
        $company = $this->company();
        $company->update(['cargo_detail_stage' => 'ghana']);
        $package = $this->package($company, ['current_status' => 'arrived_ghana', 'received_at' => now()->subDay()]);
        $measurer = $this->staff($company, 'ghana_operations');

        $this->actingAs($measurer)
            ->post(route('packages.details.store', $package), $this->measurements())
            ->assertSessionHasNoErrors();

        $this->actingAs($this->staff($company, 'company_admin'))
            ->get(route('packages.show', $package))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Packages/Show')
                ->where('package.details_source', 'ghana')
                ->where('package.details_completed_by_name', $measurer->name));
    }

    public function test_the_package_page_stays_quiet_about_a_carton_nobody_has_measured(): void
    {
        $company = $this->company();
        $package = $this->package($company, ['current_status' => 'received_verified_china', 'received_at' => now()]);

        $this->actingAs($this->staff($company, 'company_admin'))
            ->get(route('packages.show', $package))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Packages/Show')
                ->where('package.details_completed_at', null)
                ->where('package.details_completed_by_name', null));
    }
}
