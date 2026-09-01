<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Consolidations: several of one importer's packages grouped into a single
 * chargeable unit priced per CBM.
 */
class ConsolidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('role', 'company_admin')->firstOrFail();
        $this->company = Company::firstOrFail();
        $this->customer = Customer::firstOrFail();
    }

    /** A measured carton: 100 x 50 x 40 cm = 0.2 m3 each, times the cartons. */
    /** $customerId false = unidentified cargo; omitted = the main importer. */
    private function measuredPackage(string $tracking, int|false|null $customerId = null, int $cartons = 2): Package
    {
        return Package::create([
            'company_id' => $this->company->id,
            'customer_id' => $customerId === false ? null : ($customerId ?? $this->customer->id),
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CONS-T-'.Str::upper(Str::random(4)),
            'courier_tracking_number' => $tracking,
            'description' => 'Measured cartons',
            'expected_quantity' => $cartons,
            'received_quantity' => $cartons,
            'length_cm' => 100,
            'width_cm' => 50,
            'height_cm' => 40,
            'current_status' => 'received_verified_china',
        ]);
    }

    public function test_a_package_volume_is_computed_from_carton_dimensions(): void
    {
        $package = $this->measuredPackage('DIM-001');

        // 1.0 x 0.5 x 0.4 m = 0.2 m3 per carton, two cartons.
        $this->assertSame(0.4, $package->cbm);
    }

    public function test_staff_can_group_one_importers_packages_into_a_consolidation(): void
    {
        $one = $this->measuredPackage('GROUP-001');
        $two = $this->measuredPackage('GROUP-002');

        $this->actingAs($this->admin)
            ->post(route('consolidations.store'), ['ids' => [$one->id, $two->id]])
            ->assertSessionHasNoErrors();

        $consolidation = Consolidation::firstOrFail();

        $this->assertSame($this->customer->id, $consolidation->customer_id);
        $this->assertSame('0.800', $consolidation->total_cbm);
        $this->assertStringStartsWith('CONS-', $consolidation->reference);
        $this->assertFalse($consolidation->cbm_overridden);
        $this->assertSame($consolidation->id, $one->fresh()->consolidation_id);
        $this->assertSame($consolidation->id, $two->fresh()->consolidation_id);
    }

    public function test_packages_at_different_statuses_cannot_share_a_consolidation(): void
    {
        $here = $this->measuredPackage('STAGE-001');
        $gone = $this->measuredPackage('STAGE-002');
        $gone->update(['current_status' => 'in_transit']);

        $this->actingAs($this->admin)
            ->post(route('consolidations.store'), ['ids' => [$here->id, $gone->id]])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('consolidations', 0);
    }

    public function test_packages_of_two_importers_cannot_share_a_consolidation(): void
    {
        $other = Customer::where('id', '!=', $this->customer->id)->firstOrFail();
        $one = $this->measuredPackage('MIX-001');
        $two = $this->measuredPackage('MIX-002', $other->id);

        $this->actingAs($this->admin)
            ->post(route('consolidations.store'), ['ids' => [$one->id, $two->id]])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('consolidations', 0);
        $this->assertNull($one->fresh()->consolidation_id);
    }

    public function test_unidentified_cargo_cannot_be_consolidated(): void
    {
        $loose = $this->measuredPackage('LOOSE-001', false);

        $this->actingAs($this->admin)
            ->post(route('consolidations.store'), ['ids' => [$loose->id]])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('consolidations', 0);
    }

    public function test_a_package_belongs_to_at_most_one_consolidation(): void
    {
        $one = $this->measuredPackage('ONCE-001');

        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);

        $two = $this->measuredPackage('ONCE-002');

        $this->actingAs($this->admin)
            ->post(route('consolidations.store'), ['ids' => [$one->id, $two->id]])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('consolidations', 1);
    }

    public function test_pricing_is_volume_times_rate_unless_overridden(): void
    {
        $one = $this->measuredPackage('PRICE-001');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('consolidations.update', $consolidation), [
                'rate_per_cbm' => 250,
                'currency' => 'GHS',
            ])
            ->assertSessionHasNoErrors();

        $consolidation = $consolidation->fresh();
        $this->assertSame(100.0, $consolidation->computedCharge()); // 0.4 m3 x 250

        // An agreed price wins over the arithmetic.
        $this->actingAs($this->admin)
            ->put(route('consolidations.update', $consolidation), ['charge_amount' => 180])
            ->assertSessionHasNoErrors();

        $this->assertSame('180.00', (string) $consolidation->fresh()->charge_amount);
    }

    public function test_a_manual_volume_is_flagged_and_recompute_restores_the_math(): void
    {
        $one = $this->measuredPackage('VOL-001');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('consolidations.update', $consolidation), ['total_cbm' => 1.5])
            ->assertSessionHasNoErrors();

        $this->assertTrue($consolidation->fresh()->cbm_overridden);

        $this->actingAs($this->admin)
            ->post(route('consolidations.recompute', $consolidation))
            ->assertSessionHasNoErrors();

        $consolidation = $consolidation->fresh();
        $this->assertFalse($consolidation->cbm_overridden);
        $this->assertSame('0.400', $consolidation->total_cbm);
    }

    public function test_removing_a_package_frees_it_and_recomputes_the_volume(): void
    {
        $one = $this->measuredPackage('RM-001');
        $two = $this->measuredPackage('RM-002');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id, $two->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('consolidations.packages.remove', [$consolidation, $one]))
            ->assertSessionHasNoErrors();

        $this->assertNull($one->fresh()->consolidation_id);
        $this->assertSame('0.400', $consolidation->fresh()->total_cbm);
    }

    public function test_ungrouping_frees_every_package_and_deletes_the_consolidation(): void
    {
        $one = $this->measuredPackage('UG-001');
        $two = $this->measuredPackage('UG-002');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id, $two->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('consolidations.destroy', $consolidation))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('consolidations', 0);
        $this->assertNull($one->fresh()->consolidation_id);
        $this->assertNull($two->fresh()->consolidation_id);
    }

    public function test_confirming_marks_the_consolidation_ready_for_billing(): void
    {
        $one = $this->measuredPackage('CF-001');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();
        $consolidation->update(['rate_per_cbm' => 250]);

        $this->actingAs($this->admin)
            ->post(route('consolidations.confirm', $consolidation))
            ->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $consolidation->fresh()->status);
    }

    public function test_confirming_requires_a_customer_charge_and_records_settlement_safely(): void
    {
        $one = $this->measuredPackage('PAY-001');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('consolidations.confirm', $consolidation))
            ->assertSessionHasErrors('charge_amount');

        $consolidation->update(['charge_amount' => 1000]);
        $this->actingAs($this->admin)
            ->post(route('consolidations.confirm', $consolidation))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)
            ->put(route('consolidations.update', $consolidation), [
                'amount_paid' => 400,
                'payment_note' => 'Mobile money receipt MM-100',
            ])->assertSessionHasNoErrors();

        $this->assertSame('part_paid', $consolidation->fresh()->settlementStatus());
        $this->assertSame(600.0, $consolidation->fresh()->outstandingAmount());
        $this->assertNull($consolidation->fresh()->paid_at);
        $this->actingAs($this->admin)
            ->post(route('consolidations.destroy', $consolidation))
            ->assertSessionHasErrors('consolidation');
        $this->assertDatabaseHas('consolidations', ['id' => $consolidation->id]);

        $this->actingAs($this->admin)
            ->put(route('consolidations.update', $consolidation), ['amount_paid' => 1200])
            ->assertSessionHasErrors('amount_paid');
        $this->assertSame('400.00', (string) $consolidation->fresh()->amount_paid);

        $this->actingAs($this->admin)
            ->put(route('consolidations.update', $consolidation), ['amount_paid' => 1000])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $consolidation->fresh()->settlementStatus());
        $this->assertNotNull($consolidation->fresh()->paid_at);
    }

    public function test_customer_portal_shows_only_confirmed_finance_without_internal_pricing(): void
    {
        $confirmed = Consolidation::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-CUSTOMER',
            'total_cbm' => 2,
            'rate_per_cbm' => 300,
            'charge_amount' => 600,
            'amount_paid' => 200,
            'payment_note' => 'Private receipt detail',
            'status' => 'confirmed',
            'notes' => 'Private staff note',
            'created_by' => $this->admin->id,
        ]);
        Consolidation::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-DRAFT',
            'total_cbm' => 1,
            'charge_amount' => 100,
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);

        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $this->customer));
        $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Dashboard')
            ->has('charges', 1)
            ->where('charges.0.reference', $confirmed->reference)
            ->where('charges.0.charge', 600)
            ->where('charges.0.paid', 200)
            ->where('charges.0.outstanding', 400)
            ->where('charges.0.status', 'part_paid')
            ->missing('charges.0.rate_per_cbm')
            ->missing('charges.0.payment_note')
            ->missing('charges.0.notes'));
    }

    public function test_another_companys_staff_cannot_open_a_consolidation(): void
    {
        $one = $this->measuredPackage('XCO-001');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $otherCompany = Company::create([
            'name' => 'Rival Freight', 'slug' => 'rival-freight',
            'contact_name' => 'Rival', 'contact_email' => 'rival@test.test',
            'contact_phone' => '+233 20 999 0000', 'status' => 'active', 'plan' => 'pilot',
            'staff_limit' => 5, 'activated_at' => now(),
        ]);
        $intruder = User::create([
            'company_id' => $otherCompany->id, 'name' => 'Intruder', 'email' => 'intruder@test.test',
            'role' => 'company_admin', 'is_active' => true, 'email_verified_at' => now(),
            'password' => Hash::make('ChangeMe!2026'),
        ]);

        $this->actingAs($intruder)->get(route('consolidations.show', $consolidation))->assertNotFound();
    }

    public function test_staff_packages_page_filters_by_registration_date(): void
    {
        $old = $this->measuredPackage('DATE-OLD');
        // created_at is not mass-assignable; set it directly.
        $old->created_at = now()->subDays(40);
        $old->save();
        $new = $this->measuredPackage('DATE-NEW');

        // Everything the seeder made is brand new, so a "to" filter from
        // three weeks back can only match the deliberately aged package.
        $this->actingAs($this->admin)
            ->get(route('packages.index', ['to' => now()->subDays(21)->toDateString()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Packages/Index')
                ->has('packages.data', 1)
                ->where('packages.data.0.courier_tracking_number', 'DATE-OLD'));
    }

    public function test_consolidation_pages_render(): void
    {
        $one = $this->measuredPackage('PG-001');
        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)->get(route('consolidations.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Consolidations/Index')
                ->has('consolidations.data', 1)
                ->where('consolidations.data.0.reference', $consolidation->reference));

        $this->actingAs($this->admin)->get(route('consolidations.show', $consolidation))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Consolidations/Show')
                ->where('consolidation.id', $consolidation->id)
                ->has('packages', 1)
                ->where('computedCbm', 0.4));
    }
}
