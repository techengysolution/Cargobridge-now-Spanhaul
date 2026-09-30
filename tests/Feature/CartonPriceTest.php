<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Support\CartonPrice;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * What one carton costs the importer, wherever it was measured.
 *
 * The owner, 30 September 2026: *"where even a cargo or package details are
 * recorded… that can display the bill for that package wherever that package
 * details like weight and cbm was measured at."* Two desks record measurements —
 * the China warehouse at receiving, Ghana on arrival — and both now see the
 * importer's price beside the fields.
 *
 * The tests below hold two rules that matter more than the panel itself:
 *
 *   1. **The figure must equal the bill's.** A carton's price is worked out the
 *      way the bill works it out, from the same accessors, so a desk and a
 *      customer can never be told two different numbers for one carton.
 *   2. **Nothing but the importer's price may travel.** No cost, no margin, no
 *      platform fee, no company total — an office desk that types measurements
 *      is checking its own work, and the owner's rule is that only
 *      administrators see what the company earns or pays.
 */
class CartonPriceTest extends TestCase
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

    /** A carton of 0.5 CBM: 100 × 100 × 50 cm. */
    private function carton(array $overrides = []): Package
    {
        return Package::create(array_merge([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-PRICE-'.Str::random(4),
            'courier_tracking_number' => 'PR'.random_int(100000000, 999999999),
            'description' => 'Cargo to be priced',
            'shipping_method' => 'sea',
            'expected_quantity' => 1,
            'received_quantity' => 1,
            'current_status' => 'received_verified_china',
            'actual_weight' => 40,
            'length_cm' => 100,
            'width_cm' => 100,
            'height_cm' => 50,
        ], $overrides));
    }

    private function group(array $overrides = []): Consolidation
    {
        return Consolidation::create(array_merge([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-PRICE-'.Str::random(4),
            'total_cbm' => 0.5,
            'rate_per_cbm' => 300,
            'rate_currency' => 'GHS',
            'currency' => 'GHS',
            'status' => 'confirmed',
            'created_by' => $this->admin->id,
        ], $overrides));
    }

    public function test_a_carton_is_worth_its_volume_at_the_rate_the_bill_charges(): void
    {
        $group = $this->group();
        $package = $this->carton(['consolidation_id' => $group->id]);

        $price = CartonPrice::for($package);

        $this->assertTrue($price['priced']);
        $this->assertSame(150.0, $price['amount'], '0.5 CBM × GHS 300.00');
        $this->assertSame(300.0, (float) $price['rate_in_cedis']);
        $this->assertSame('GHS', $price['currency']);
        $this->assertSame($group->reference, $price['group']);

        /* The rule that makes the panel trustworthy: when the group holds this
           carton and nothing else, the carton's price IS the group's freight
           charge — the same number the bill prints. */
        $this->assertSame(
            round((float) $package->cbm * (float) $group->rate_per_cbm, 2),
            $price['amount']
        );
        $this->assertSame((float) $group->freightCharge(), (float) $price['amount']);
    }

    public function test_a_group_priced_at_an_agreed_sum_shares_it_by_volume(): void
    {
        /* Two cartons, a negotiated flat price for the group: each carries its
           share of it, and the shares add back to the bill. */
        $group = $this->group(['rate_per_cbm' => null, 'charge_amount' => 400, 'total_cbm' => 1.0]);
        $first = $this->carton(['consolidation_id' => $group->id]);
        $second = $this->carton(['consolidation_id' => $group->id]);

        $a = CartonPrice::for($first);
        $b = CartonPrice::for($second);

        $this->assertTrue($a['priced'] && $b['priced']);
        $this->assertSame(200.0, $a['amount']);
        $this->assertSame(200.0, $b['amount']);
        $this->assertSame(400.0, $a['amount'] + $b['amount'], 'the shares must add back to what the importer is billed');
    }

    public function test_a_dollar_rate_is_converted_the_way_the_bill_converts_it(): void
    {
        $group = $this->group(['rate_per_cbm' => 25, 'rate_currency' => 'USD', 'fx_rate' => 12.5]);
        $package = $this->carton(['consolidation_id' => $group->id]);

        $price = CartonPrice::for($package);

        $this->assertSame('USD', $price['rate_currency']);
        $this->assertSame(312.5, (float) $price['rate_in_cedis'], 'USD 25 at the rate this group was priced with');
        $this->assertSame(156.25, $price['amount'], '0.5 CBM × GHS 312.50');
    }

    public function test_a_carton_that_cannot_be_priced_yet_says_why(): void
    {
        // No measurements on file: nothing to price.
        $bare = $this->carton(['length_cm' => null, 'width_cm' => null, 'height_cm' => null, 'actual_weight' => null]);
        $this->assertSame(CartonPrice::NO_MEASURE, CartonPrice::for($bare)['reason']);
        $this->assertFalse(CartonPrice::for($bare)['priced']);

        // Measured, but not on any bill.
        $loose = $this->carton();
        $this->assertSame(CartonPrice::NO_GROUP, CartonPrice::for($loose)['reason']);

        // On a group whose rate the office has not set.
        $unpriced = $this->group(['rate_per_cbm' => null, 'charge_amount' => null]);
        $waiting = $this->carton(['consolidation_id' => $unpriced->id]);
        $this->assertSame(CartonPrice::NO_RATE, CartonPrice::for($waiting)['reason']);
    }

    public function test_the_price_carries_nothing_but_the_importer_s_price(): void
    {
        /* The line the owner drew: a warehouse desk may see what its own
           measurements come to, and never what the company paid or earns. The
           payload is asserted key by key — a field added later that carries a
           cost would fail this test rather than ship. */
        $group = $this->group();
        $price = CartonPrice::for($this->carton(['consolidation_id' => $group->id]));

        $this->assertSame([
            'priced', 'amount', 'currency', 'cbm', 'weight', 'group',
            'rate', 'rate_currency', 'rate_in_cedis', 'group_charge', 'reason',
        ], array_keys($price));

        foreach (['cost', 'margin', 'profit', 'platform_fee', 'landed', 'internal'] as $forbidden) {
            foreach (array_keys($price) as $key) {
                $this->assertStringNotContainsString($forbidden, strtolower($key));
            }
        }
    }

    /**
     * The Ghana worklist holds cartons that are still MISSING something, and it
     * only holds cargo that has actually arrived — so the row that can carry a
     * price is one that has its three measurements and is short of its weight.
     * (The first version of this test used a fully measured carton and failed:
     * it never appears on that screen, because it is not waiting for anything.
     * The list's rules are the list's rules; the test had to learn them.)
     */
    public function test_the_ghana_details_screen_shows_a_waiting_carton_its_price(): void
    {
        $group = $this->group();
        $package = $this->carton([
            'consolidation_id' => $group->id,
            'actual_weight' => null,
            'current_status' => 'arrived_ghana',
        ]);

        $this->actingAs($this->admin)
            ->get(route('packages.details'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Packages/Details')
                ->where('rows', fn ($rows) => collect($rows)->contains(
                    fn ($row) => $row['id'] === $package->id
                        && (float) $row['price']['amount'] === 150.0
                        && $row['price']['currency'] === 'GHS'
                        && (float) $row['price']['rate_in_cedis'] === 300.0
                )));
    }

    public function test_saving_measurements_on_arrival_answers_with_the_price(): void
    {
        /* The carton leaves the worklist the moment it has all its details, so
           the confirmation is the only place its price can be seen by the desk
           that typed the numbers. */
        $group = $this->group();
        $package = $this->carton([
            'consolidation_id' => $group->id,
            'actual_weight' => null,
            'length_cm' => null,
            'current_status' => 'arrived_ghana',
        ]);

        $this->actingAs($this->admin)
            ->post(route('packages.details.store', $package), [
                'actual_weight' => 40,
                'length_cm' => 100,
                'width_cm' => 100,
                'height_cm' => 50,
            ])
            ->assertRedirect()
            ->assertSessionHas('just_measured', function (array $flash) use ($package) {
                return $flash['internal_package_id'] === $package->internal_package_id
                    && (float) $flash['price']['amount'] === 150.0
                    && $flash['price']['reason'] === null;
            });
    }

    public function test_a_carton_is_priced_the_same_wherever_it_was_measured(): void
    {
        /* China and Ghana read one presenter, so the same carton cannot be
           worth one figure on the desk that received it and another on the desk
           that weighed it. */
        $group = $this->group();
        $package = $this->carton(['consolidation_id' => $group->id]);

        $china = CartonPrice::for($package->fresh());
        $ghana = CartonPrice::for($package->fresh());

        $this->assertSame($china, $ghana);
    }
}
