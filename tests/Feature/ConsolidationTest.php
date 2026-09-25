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

    /**
     * What the importer pays is always cedis.
     *
     * The owner found this on the live site: a consolidation priced at 240/CBM
     * in cedis, 144.00 total, printed "USD 144.00" to the customer because the
     * pricing form let the customer-facing currency be changed on its own. The
     * dollar arithmetic is real and stays visible; the amount owed never moves
     * out of cedis.
     */
    public function test_a_customer_facing_charge_is_always_in_cedis(): void
    {
        $one = $this->measuredPackage('MONEY-001');

        $this->actingAs($this->admin)
            ->post(route('consolidations.store'), ['ids' => [$one->id]])
            ->assertSessionHasNoErrors();

        $consolidation = Consolidation::firstOrFail();

        // Even an explicit attempt to label the bill in dollars is ignored.
        $this->actingAs($this->admin)->put(route('consolidations.update', $consolidation), [
            'currency' => 'USD',
            'rate_per_cbm' => 240,
            'rate_currency' => 'GHS',
        ])->assertSessionHasNoErrors();

        $this->assertSame('GHS', $consolidation->fresh()->currency);
    }

    /** A dollar quote keeps its rate and still charges cedis. */
    public function test_a_dollar_quote_bills_the_cedi_equivalent(): void
    {
        $one = $this->measuredPackage('MONEY-002');

        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->actingAs($this->admin)->put(route('consolidations.update', $consolidation), [
            'rate_per_cbm' => 100,
            'rate_currency' => 'USD',
            'fx_rate' => 12.5,
        ])->assertSessionHasNoErrors();

        $consolidation->refresh();

        $this->assertSame('GHS', $consolidation->currency);
        $this->assertTrue($consolidation->quotedInDollars());
        // 0.4 CBM x 100 USD = 40 USD, at 12.50 = 500 cedis.
        $this->assertSame(500.0, $consolidation->finalCharge());
        $this->assertSame('GHS', $consolidation->chargeBreakdown()['currency']);
        $this->assertTrue($consolidation->chargeBreakdown()['converted']);
    }

    /** The screen tells staff which step is next instead of leaving a badge. */
    public function test_the_bill_reports_the_step_that_comes_next(): void
    {
        $one = $this->measuredPackage('STEP-001');

        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id]]);
        $consolidation = Consolidation::firstOrFail();

        $this->assertSame('confirmed', $consolidation->nextBillingStep()['key']);

        $consolidation->update(['status' => 'confirmed', 'charge_amount' => 120, 'confirmed_at' => now()]);
        $this->assertSame('sent', $consolidation->nextBillingStep()['key']);

        $consolidation->update(['bill_sent_at' => now()]);
        $this->assertSame('paid', $consolidation->nextBillingStep()['key']);

        $consolidation->update(['amount_paid' => 120]);
        $this->assertNull($consolidation->nextBillingStep());
        $this->assertTrue(collect($consolidation->billingProgress())->every(fn (array $step): bool => $step['done']));
    }

    /** The cartons' own stage is rolled up, not stored a second time. */
    public function test_cargo_progress_summarises_the_members(): void
    {
        $here = $this->measuredPackage('CARG-001');
        $gone = $this->measuredPackage('CARG-002');
        $gone->update(['current_status' => 'in_transit']);

        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$here->id]]);
        $consolidation = Consolidation::firstOrFail();
        $gone->update(['consolidation_id' => $consolidation->id]);

        $cargo = $consolidation->cargoProgress();

        $this->assertSame(2, $cargo['total']);
        // A group is only as far along as its slowest carton: one carton still
        // on the China bench means the shipment has not left, however far the
        // others have travelled. That is also the carton someone must chase.
        $this->assertSame('received_verified_china', $cargo['stage']);
        $this->assertFalse($cargo['all_at_one_stage']);
        $this->assertSame(1, $cargo['counts']['in_transit']);

        // Once every carton is at one stage, the group is that stage.
        $here->update(['current_status' => 'in_transit']);
        $this->assertSame('in_transit', $consolidation->cargoProgress()['stage']);
        $this->assertTrue($consolidation->cargoProgress()['all_at_one_stage']);
    }

    /** One barcode for the whole group, and the desk can act on it. */
    public function test_a_consolidation_prints_one_group_barcode_that_the_desk_can_scan(): void
    {
        $one = $this->measuredPackage('GRP-001', cartons: 3);
        $two = $this->measuredPackage('GRP-002', cartons: 2);

        $this->actingAs($this->admin)->post(route('consolidations.store'), ['ids' => [$one->id, $two->id]]);
        $consolidation = Consolidation::firstOrFail();

        $sheet = $this->actingAs($this->admin)
            ->get(route('documents.labels', $consolidation))
            ->assertOk();

        $html = $sheet->getContent();

        // The group code is on the sheet, once, encoding the group's reference.
        $this->assertStringContainsString('Group label', $html);
        $this->assertStringContainsString($consolidation->reference, $html);
        // Exactly one group barcode block — not one per carton. Counted on the
        // element, because the class name also appears in the stylesheet.
        $this->assertSame(1, substr_count($html, 'class="group-bc"'));
        // …and the per-carton labels are still there: a box travelling alone
        // still has to be identifiable.
        $this->assertSame(2, substr_count($html, 'class="label"'));
        $this->assertStringContainsString($one->courier_tracking_number, $html);

        // Scanning it at the desk resolves the group, not "nothing found".
        $this->actingAs($this->admin)
            ->get(route('receive.index', ['tracking' => $consolidation->reference]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Receive/Index')
                ->where('group.reference', $consolidation->reference)
                ->where('group.cartons', 5)
                ->has('group.awaiting', 0)
                ->has('group.all_trackings', 2));
    }

    /** A group barcode from another company is not a way in. */
    public function test_another_companys_group_barcode_does_not_resolve_here(): void
    {
        $other = Company::create([
            'name' => 'Coastal Freight', 'slug' => 'coastal-freight',
            'contact_name' => 'C', 'contact_email' => 'ops@coastal.test', 'contact_phone' => '+233 20 000 0999',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $foreignCustomer = Customer::create([
            'company_id' => $other->id, 'customer_code' => 'C-9901', 'shipping_mark' => 'CF(FOREIGN-9901)',
            'name' => 'Foreign Importer', 'phone' => '233200000999', 'is_active' => true,
        ]);

        $foreign = Consolidation::withoutGlobalScopes()->create([
            'company_id' => $other->id,
            'customer_id' => $foreignCustomer->id,
            'reference' => 'CONS-99001',
            'status' => 'draft',
            'total_cbm' => 0,
        ]);

        // The reference exists — just not for this company.
        $this->assertTrue(Consolidation::withoutGlobalScopes()->where('reference', $foreign->reference)->exists());

        $this->actingAs($this->admin)
            ->get(route('receive.index', ['tracking' => 'CONS-99001']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('group', null));

        // And an unknown reference is simply not found, never an error.
        $this->get(route('receive.index', ['tracking' => 'CONS-99999']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('group', null));
    }
}
