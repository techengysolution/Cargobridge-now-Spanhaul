<?php

namespace Tests\Feature;

use App\Http\Controllers\ImporterPackageController;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The owner's "Batch 1" for the importer portal (26 September 2026), chosen
 * from notes/importer-portal-whats-missing-20260926.txt:
 *
 *   A · every package they own, searchable across the whole history, with the
 *       collected cargo in an archive — not just the newest twelve;
 *   B · a supplier's list pre-alerted in one action, every line answered;
 *   C · the journey of each carton, with the date it reached each stage.
 */
class ImporterPackagesExpansionTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Customer::firstOrFail();
        $this->owner = User::where('role', 'system_admin')->firstOrFail();
        // A clean slate of cargo, so "how many does the page say" is exact and
        // the seeded fleet cannot make a count pass or fail by accident.
        Package::query()->delete();
    }

    /**
     * Sign in to the portal the way an importer does: the phone this session
     * proved it owns drives every query on the page. Each request carries the
     * session, exactly as the other portal tests do it.
     */
    private function portal()
    {
        return $this->withSession([
            'customer_phone_digits' => preg_replace('/\D+/', '', (string) $this->customer->phone),
        ]);
    }

    private function makePackage(array $attributes = []): Package
    {
        return Package::create(array_merge([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-'.Str::upper(Str::random(6)),
            'courier_tracking_number' => (string) random_int(100000000, 999999999),
            'description' => 'Test goods',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ], $attributes));
    }

    /**
     * A · The whole history, not the newest twelve.
     *
     * The old ceiling was in the dashboard payload — `->latest()->limit(12)` —
     * so the search box could only ever search twelve cartons. This is the
     * owner's "an importer with 200 cartons cannot find carton 40".
     */
    public function test_the_list_shows_every_package_not_just_the_newest_twelve(): void
    {
        // Thirty older cartons, then two newest ones: the dashboard shows the
        // two, the new page must show all thirty-two.
        collect(range(1, 30))->each(fn (int $n) => $this->makePackage([
            'courier_tracking_number' => 'OLD-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
            'description' => 'Older cargo '.$n,
            'expected_at' => now()->subDays(30 - $n),
        ]));
        $this->makePackage(['courier_tracking_number' => 'NEW-111111', 'description' => 'Newest one']);
        $this->makePackage(['courier_tracking_number' => 'NEW-222222', 'description' => 'Second newest']);

        $this->portal()->get(route('customer.packages.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Packages')
            ->where('packages.total', 32)
            // 25 per page, so the first page is full and there is a second.
            ->where('packages.per_page', 25)
            ->where('packages.last_page', 2)
            ->has('packages.data', 25));
    }

    public function test_the_search_reaches_a_carton_that_is_not_on_the_first_page(): void
    {
        collect(range(1, 30))->each(fn (int $n) => $this->makePackage([
            'courier_tracking_number' => 'OLD-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
            'description' => 'Older cargo '.$n,
            'expected_at' => now()->subDays(30 - $n),
        ]));

        // A carton registered a month ago, far off the newest page.
        $this->portal()->get(route('customer.packages.index', ['q' => 'OLD-00001']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('packages.total', 1)
                ->where('packages.data.0.courier_tracking_number', 'OLD-00001'));

        // The digits alone find it too: nobody types the dashes off a carton.
        $this->portal()->get(route('customer.packages.index', ['q' => '00001']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('packages.total', 1)
                ->where('packages.data.0.courier_tracking_number', 'OLD-00001'));
    }

    public function test_search_matches_what_the_importer_has_in_front_of_them(): void
    {
        $this->makePackage([
            'courier_tracking_number' => 'YT893472501CN',
            'internal_package_id' => 'CGH-FIND-01',
            'description' => 'Beauty supplies',
            'shipping_mark' => 'GT(JOSHUA-TESHIE-005)',
        ]);

        foreach (['YT893472501CN', 'yt893472501cn', 'CGH-FIND-01', 'beauty', 'TESHIE'] as $term) {
            $this->portal()->get(route('customer.packages.index', ['q' => $term]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('packages.total', 1), "searching \"{$term}\" should find the carton");
        }

        // Spaces and dashes in a pasted number do not defeat it.
        $this->portal()->get(route('customer.packages.index', ['q' => '893 4725-01']))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 1));
    }

    public function test_another_importers_cargo_can_never_be_searched_into_view(): void
    {
        $other = Customer::where('id', '!=', $this->customer->id)->firstOrFail();
        Package::create([
            'company_id' => $other->company_id,
            'customer_id' => $other->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-THEIRS',
            'courier_tracking_number' => '999999999999',
            'description' => 'Not yours',
            'shipping_method' => 'air',
            'current_status' => 'in_transit',
        ]);
        $this->makePackage(['courier_tracking_number' => '111111111111']);

        $this->portal()->get(route('customer.packages.index', ['q' => '999999999999']))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 0));

        $this->portal()->get(route('customer.packages.index'))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 1));
    }

    public function test_collected_cargo_moves_to_its_own_archive(): void
    {
        $this->makePackage(['courier_tracking_number' => 'ACTIVE-0001', 'current_status' => 'in_transit']);
        $this->makePackage(['courier_tracking_number' => 'DONE-0001', 'current_status' => 'delivered']);
        $this->makePackage(['courier_tracking_number' => 'DONE-0002', 'current_status' => 'collected']);

        $this->portal()->get(route('customer.packages.index'))->assertInertia(fn (Assert $page) => $page
            ->where('packages.total', 1)
            ->where('packages.data.0.courier_tracking_number', 'ACTIVE-0001')
            ->where('facets.active', 1)
            ->where('facets.archive', 2));

        $this->portal()->get(route('customer.packages.index', ['view' => 'archive']))->assertInertia(fn (Assert $page) => $page
            ->where('packages.total', 2));
    }

    public function test_filters_narrow_by_stage_company_and_the_date_it_was_registered(): void
    {
        $this->makePackage(['courier_tracking_number' => 'AT-WH-01', 'current_status' => 'received_verified_china', 'expected_at' => now()->subDays(10)]);
        $this->makePackage(['courier_tracking_number' => 'AT-SEA-01', 'current_status' => 'in_transit', 'expected_at' => now()->subDays(2)]);
        $this->makePackage(['courier_tracking_number' => 'READY-01', 'current_status' => 'ready_for_collection', 'expected_at' => now()]);

        $this->portal()->get(route('customer.packages.index', ['status' => 'in_transit']))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 1)
                ->where('packages.data.0.courier_tracking_number', 'AT-SEA-01'));

        $this->portal()->get(route('customer.packages.index', ['status' => 'ready']))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 1)
                ->where('packages.data.0.courier_tracking_number', 'READY-01'));

        $this->portal()->get(route('customer.packages.index', ['from' => now()->subDays(5)->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 2));

        $this->portal()->get(route('customer.packages.index', ['from' => now()->subDays(20)->toDateString(), 'to' => now()->subDays(5)->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 1)
                ->where('packages.data.0.courier_tracking_number', 'AT-WH-01'));

        // A company this importer is not linked to is ignored, not obeyed —
        // the filter is a filter, never a way to widen the list.
        $other = Customer::where('id', '!=', $this->customer->id)->firstOrFail();
        $this->portal()->get(route('customer.packages.index', ['company' => $other->company_id]))
            ->assertInertia(fn (Assert $page) => $page->where('packages.total', 3));
    }

    /**
     * C · The journey: what happened to this carton, in order, with dates.
     */
    public function test_each_package_carries_its_journey_with_dates(): void
    {
        $package = $this->makePackage(['courier_tracking_number' => 'JOURNEY-01', 'current_status' => 'in_transit']);

        // The history the warehouse and the shipment wrote.
        foreach ([
            ['package_expected', 'Customer registration', now()->subDays(12)],
            ['received_verified_china', 'Guangzhou Warehouse', now()->subDays(9)],
            ['loaded_for_shipment', 'Guangzhou Warehouse', now()->subDays(4)],
            ['in_transit', 'Guangzhou', now()->subDays(3)],
        ] as [$status, $location, $when]) {
            $package->histories()->create([
                'company_id' => $package->company_id,
                'previous_status' => null,
                'new_status' => $status,
                'location' => $location,
                'source' => 'staff',
                'created_at' => $when,
            ]);
        }

        $this->portal()->get(route('customer.packages.index', ['q' => 'JOURNEY-01']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('packages.data.0.journey', 4)
                ->where('packages.data.0.journey.0.status', 'package_expected')
                ->where('packages.data.0.journey.0.location', 'Customer registration')
                ->where('packages.data.0.journey.3.status', 'in_transit')
                // Only what happened: a stage the carton has not reached is
                // absent rather than empty, which is what "at a glance" means.
                ->where('packages.data.0.journey', fn ($journey) => collect($journey)
                    ->pluck('status')
                    ->doesntContain('ready_for_collection')));
    }

    public function test_a_stage_recorded_twice_appears_once_in_the_journey(): void
    {
        $package = $this->makePackage(['courier_tracking_number' => 'TWICE-01', 'current_status' => 'in_transit']);

        foreach ([['in_transit', now()->subDays(5)], ['in_transit', now()->subDays(2)]] as [$status, $when]) {
            $package->histories()->create([
                'company_id' => $package->company_id,
                'previous_status' => null,
                'new_status' => $status,
                'location' => 'At sea',
                'source' => 'staff',
                'created_at' => $when,
            ]);
        }

        $this->portal()->get(route('customer.packages.index', ['q' => 'TWICE-01']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('packages.data.0.journey', 1)
                ->where('packages.data.0.journey.0.status', 'in_transit'));
    }

    /**
     * B · A supplier's list in one action.
     */
    public function test_a_pasted_list_is_registered_and_answered_line_by_line(): void
    {
        $response = $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => "YT893472501CN\n435322492298732\n435322492298733",
            'description' => 'Restaurant equipment',
            'expected_quantity' => 2,
        ]);

        $response->assertRedirect(route('customer.packages.index'));

        $report = session('bulk_report');
        $this->assertCount(3, $report['accepted']);
        $this->assertCount(0, $report['rejected']);

        foreach (['YT893472501CN', '435322492298732', '435322492298733'] as $number) {
            $package = Package::where('courier_tracking_number', $number)->firstOrFail();
            $this->assertSame($this->customer->id, $package->customer_id);
            $this->assertSame('package_expected', $package->current_status);
            $this->assertSame('air', $package->shipping_method);
            $this->assertSame(2, $package->expected_quantity);
            $this->assertSame('Restaurant equipment', $package->description);
        }
    }

    /**
     * The company picker on this screen posts the importer's own account id for
     * that shipping company, and it reads it from the facets the page is sent.
     * The facets carried the company's id and the importer's code but NOT their
     * `customer_id`, so the picker bound to nothing and every paste from this
     * screen was refused with "Select a shipping company to pre-alert your
     * list." — a sentence about a choice the importer had already made.
     */
    public function test_the_paste_form_is_sent_a_company_it_can_actually_choose(): void
    {
        $response = $this->portal()->get(route('customer.packages.index'));

        $response->assertOk();

        $companies = $response->viewData('page')['props']['facets']['companies'];

        $this->assertNotEmpty($companies, 'the picker needs at least one company');
        foreach ($companies as $company) {
            $this->assertSame($this->customer->id, $company['customer_id'],
                'the picker posts customer_id, so customer_id is what the page must carry');
        }
    }

    /**
     * The owner, 29 September 2026: "The bulk paste cannot have one quantity
     * same description. It should rather be rendered … the table has editable
     * spaces by each one item the importer can input instant what the item is
     * and maybe some other details shown in a row to each tracking number."
     *
     * Asked what belongs in a row he chose item, cartons, weight and how it
     * travels — so this is one paste, three cartons, three different answers,
     * and the point is that no two of them are the same.
     */
    public function test_every_line_of_a_paste_carries_its_own_details(): void
    {
        $response = $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => "YT893472501CN\n435322492298732\n435322492298733",
            'rows' => json_encode([
                ['number' => 'YT893472501CN', 'description' => 'Shoes, 2 pairs', 'expected_quantity' => 2, 'expected_weight' => 18.5, 'shipping_method' => 'sea'],
                ['number' => '435322492298732', 'description' => 'Phone cases', 'expected_quantity' => 1, 'expected_weight' => 3, 'shipping_method' => 'air'],
                ['number' => '435322492298733', 'description' => 'Spare tyres', 'expected_quantity' => 4, 'expected_weight' => 60],
            ]),
        ]);

        $response->assertRedirect(route('customer.packages.index'));
        $this->assertCount(3, session('bulk_report')['accepted']);

        $soap = Package::where('courier_tracking_number', 'YT893472501CN')->firstOrFail();
        $this->assertSame('Shoes, 2 pairs', $soap->description);
        $this->assertSame(2, (int) $soap->expected_quantity);
        $this->assertSame(18.5, (float) $soap->expected_weight);
        $this->assertSame('sea', $soap->shipping_method, 'a line can travel by sea on its own');

        $cases = Package::where('courier_tracking_number', '435322492298732')->firstOrFail();
        $this->assertSame('Phone cases', $cases->description);
        $this->assertSame(1, (int) $cases->expected_quantity);
        $this->assertSame(3.0, (float) $cases->expected_weight);
        $this->assertSame('air', $cases->shipping_method);

        /* Nothing typed against the third line: the paste-wide default still
           applies to it, exactly as it did before the table existed. */
        $tyres = Package::where('courier_tracking_number', '435322492298733')->firstOrFail();
        $this->assertSame('Spare tyres', $tyres->description);
        $this->assertSame(4, (int) $tyres->expected_quantity);
        $this->assertSame('air', $tyres->shipping_method, 'a line with no method of its own takes the list default');
    }

    /** A plain list of numbers — no table at all — behaves exactly as before. */
    public function test_a_paste_without_rows_still_registers_with_the_list_defaults(): void
    {
        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'sea',
            'numbers' => "YT893472501CN\n435322492298732",
            'description' => 'Household goods',
            'expected_quantity' => 5,
        ])->assertRedirect(route('customer.packages.index'));

        foreach (['YT893472501CN', '435322492298732'] as $number) {
            $package = Package::where('courier_tracking_number', $number)->firstOrFail();
            $this->assertSame('Household goods', $package->description);
            $this->assertSame(5, (int) $package->expected_quantity);
            $this->assertSame('sea', $package->shipping_method);
            $this->assertNull($package->expected_weight);
        }
    }

    /** A figure nobody could mean is dropped; the number still registers. */
    public function test_a_nonsense_figure_in_a_row_is_dropped_and_the_number_still_registers(): void
    {
        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => 'YT893472501CN',
            'rows' => json_encode([
                ['number' => 'YT893472501CN', 'description' => 'Shoes', 'expected_quantity' => 999999, 'expected_weight' => -4, 'shipping_method' => 'rocket'],
            ]),
        ])->assertRedirect(route('customer.packages.index'));

        $package = Package::where('courier_tracking_number', 'YT893472501CN')->firstOrFail();

        $this->assertSame('Shoes', $package->description, 'what was sensible is kept');
        $this->assertSame(1, (int) $package->expected_quantity, 'the paste default holds where the row made no sense');
        $this->assertNull($package->expected_weight, 'a negative weight is not a weight');
        $this->assertSame('air', $package->shipping_method, 'a method nobody offers is not a method');
    }

    /** A row keyed to a number that is not in the list adds nothing. */
    public function test_a_row_for_a_number_not_in_the_list_is_ignored(): void
    {
        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => 'YT893472501CN',
            'rows' => json_encode([
                ['number' => 'YT893472501CN', 'description' => 'Shoes', 'expected_quantity' => 2],
                ['number' => 'NOT-IN-THE-LIST-0001', 'description' => 'A carton nobody pasted', 'expected_quantity' => 9],
            ]),
        ])->assertRedirect(route('customer.packages.index'));

        $this->assertSame(0, Package::where('courier_tracking_number', 'NOT-IN-THE-LIST-0001')->count(),
            'the list decides what is registered, never a stray row');
    }

    /** Cargo the warehouse already had, claimed with details typed against it. */
    public function test_claiming_an_unowned_carton_fills_its_blanks_from_the_row(): void
    {
        $unowned = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => null,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-UNOWNED-1',
            'courier_tracking_number' => 'JT0017898832423',
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
            'received_at' => now(),
        ]);

        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => 'JT0017898832423',
            'rows' => json_encode([
                ['number' => 'JT0017898832423', 'description' => 'Shoes — my carton', 'expected_quantity' => 2, 'expected_weight' => 12.5],
            ]),
        ])->assertRedirect(route('customer.packages.index'));

        $fresh = $unowned->fresh();

        $this->assertSame($this->customer->id, $fresh->customer_id, 'the carton is claimed');
        $this->assertSame('Shoes — my carton', $fresh->description);
        $this->assertSame(2, (int) $fresh->expected_quantity);
        $this->assertSame(12.5, (float) $fresh->expected_weight);
    }

    /**
     * The owner's window, 30 September 2026: details are the importer's to
     * correct "until the carton is received in China". This is the correction,
     * through the same door the pencil in the list uses.
     */
    public function test_details_can_be_corrected_while_the_carton_is_still_expected(): void
    {
        $package = $this->makePackage([
            'current_status' => 'package_expected',
            'received_at' => null,
            'description' => 'Shoes',
            'expected_quantity' => 1,
        ]);

        $this->portal()->put(route('customer.packages.update', $package->id), [
            'courier_tracking_number' => $package->courier_tracking_number,
            'shipping_method' => 'sea',
            'description' => 'Shoes — 2 pairs, one box',
            'expected_quantity' => 3,
            'expected_weight' => 22.25,
        ])->assertRedirect();

        $fresh = $package->fresh();

        $this->assertSame('Shoes — 2 pairs, one box', $fresh->description);
        $this->assertSame(3, (int) $fresh->expected_quantity);
        $this->assertSame(22.25, (float) $fresh->expected_weight);
        $this->assertSame('sea', $fresh->shipping_method);
    }

    /** And once the warehouse has it, the record is theirs. */
    public function test_details_cannot_be_changed_after_the_warehouse_receives_the_carton(): void
    {
        $package = $this->makePackage([
            'current_status' => 'received_verified_china',
            'description' => 'Shoes',
            'expected_quantity' => 1,
        ]);

        $this->portal()->put(route('customer.packages.update', $package->id), [
            'courier_tracking_number' => $package->courier_tracking_number,
            'shipping_method' => 'sea',
            'description' => 'Something else entirely',
            'expected_quantity' => 9,
            'expected_weight' => 99,
        ])->assertStatus(422);

        $fresh = $package->fresh();

        $this->assertSame('Shoes', $fresh->description, 'a received carton keeps the record the desk made');
        $this->assertSame(1, (int) $fresh->expected_quantity);
        $this->assertNull($fresh->expected_weight);
        $this->assertSame('air', $fresh->shipping_method);
    }

    /** An importer's own carton, and nobody else's. */
    public function test_another_importers_carton_cannot_be_edited(): void
    {
        $other = Customer::where('id', '!=', $this->customer->id)->firstOrFail();

        $theirs = Package::create([
            'company_id' => $other->company_id,
            'customer_id' => $other->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-THEIRS-1',
            'courier_tracking_number' => 'JT0099999999999',
            'description' => 'Not yours',
            'shipping_method' => 'air',
            'current_status' => 'package_expected',
        ]);

        $this->portal()->put(route('customer.packages.update', $theirs->id), [
            'courier_tracking_number' => 'JT0099999999999',
            'shipping_method' => 'air',
            'description' => 'Mine now',
            'expected_quantity' => 1,
        ])->assertStatus(403);

        $this->assertSame('Not yours', $theirs->fresh()->description);
    }

    /** Every line is answered: a refusal nobody can see is a package lost. */
    public function test_refused_lines_come_back_with_their_reason(): void
    {
        $other = Customer::where('id', '!=', $this->customer->id)->firstOrFail();
        Package::create([
            'company_id' => $other->company_id,
            'customer_id' => $other->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-NOTMINE',
            'courier_tracking_number' => '123456789012',
            'description' => 'Someone else\'s',
            'shipping_method' => 'air',
            'current_status' => 'package_expected',
        ]);
        $this->makePackage(['courier_tracking_number' => '222233334444', 'current_status' => 'package_expected']);

        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => "123456789012\n222233334444\n555555555555\n555555555555\nAB",
        ])->assertRedirect(route('customer.packages.index'));

        $report = session('bulk_report');
        $this->assertCount(2, $report['accepted']);
        $this->assertCount(3, $report['rejected']);

        $reasons = collect($report['rejected'])->pluck('reason')->implode(' | ');
        $this->assertStringContainsString((string) $this->customer->company->name, $reasons);
        $this->assertStringContainsString('twice', $reasons);
        $this->assertStringContainsString('six digits', $reasons);

        // The line that was already the importer's own is reported as such and
        // not duplicated.
        $this->assertSame('already_mine', collect($report['accepted'])->firstWhere('number', '222233334444')['state']);
        $this->assertSame(1, Package::where('courier_tracking_number', '222233334444')->where('customer_id', $this->customer->id)->count());
        $this->assertSame(1, Package::where('courier_tracking_number', '123456789012')->where('customer_id', $other->id)->count());

    }

    /** A carton the warehouse already holds is claimed by the paste. */
    public function test_pasting_an_unowned_carton_claims_it(): void
    {
        $orphan = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => null,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-ORPHAN1',
            'courier_tracking_number' => '987654321098',
            'description' => 'Unmatched carton',
            'shipping_method' => 'air',
            'current_status' => 'unidentified_package',
        ]);

        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => '987654321098',
        ])->assertRedirect(route('customer.packages.index'));

        $report = session('bulk_report');
        $this->assertSame('claimed', $report['accepted'][0]['state']);
        $this->assertSame('CGH-ORPHAN1', $report['accepted'][0]['reference']);

        $orphan->refresh();
        $this->assertSame($this->customer->id, $orphan->customer_id);
        $this->assertSame('received_verified_china', $orphan->current_status);
    }

    /**
     * One message for the paste — never one per carton. This is the owner's
     * standing rule ("instead of sending them sms individually for all
     * packages"), applied to pre-alerts as well as batch moves.
     */
    public function test_a_paste_sends_one_summary_message_not_one_per_carton(): void
    {
        $this->customer->update(['preferred_channels' => ['sms'], 'communication_consent' => true, 'phone' => '0244000555']);
        Notification::query()->delete();

        $numbers = collect(range(1, 12))->map(fn (int $n) => '77'.str_pad((string) $n, 10, '0', STR_PAD_LEFT))->implode("\n");

        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => $numbers,
        ])->assertRedirect(route('customer.packages.index'));

        $rows = Notification::where('customer_id', $this->customer->id)->where('event_type', 'package_registered')->get();

        $this->assertCount(1, $rows, 'a paste of twelve must not send twelve texts');
        $message = $rows->first();
        $this->assertSame('sms', $message->channel);
        $this->assertStringContainsString('12', $message->rendered_message);
        $this->assertStringContainsString('registered', $message->rendered_message);
        // Nothing in the text pretends to list twelve numbers: the list is in
        // the account, which is the rule this product uses everywhere.
        $this->assertStringNotContainsString('880000000001', $message->rendered_message);
    }

    public function test_an_over_long_paste_is_refused_with_the_limit_explained(): void
    {
        $numbers = collect(range(1, 201))->map(fn (int $n) => '88'.str_pad((string) $n, 10, '0', STR_PAD_LEFT))->implode("\n");

        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $this->customer->id,
            'shipping_method' => 'air',
            'numbers' => $numbers,
        ])->assertSessionHasErrors('numbers');

        $this->assertSame(0, Package::where('courier_tracking_number', 'like', '88%')->count());
    }

    public function test_a_bulk_paste_cannot_register_cargo_against_another_company(): void
    {
        $other = Customer::where('id', '!=', $this->customer->id)->firstOrFail();

        $this->portal()->post(route('customer.packages.bulk'), [
            'customer_id' => $other->id,
            'shipping_method' => 'air',
            'numbers' => '400400400400',
        ])->assertSessionHasErrors('customer_id');

        $this->assertSame(0, Package::where('courier_tracking_number', '400400400400')->count());
    }

    /**
     * The filter groups are defined twice on purpose — once in SQL, once in the
     * browser so the chips can be drawn without a round trip — and the two must
     * agree, or a chip would filter to nothing.
     */
    public function test_the_filter_groups_match_the_ones_the_browser_uses(): void
    {
        $js = file_get_contents(resource_path('js/lib/packageList.js'));
        $this->assertIsString($js);

        foreach (ImporterPackageController::FILTER_GROUPS as $key => $statuses) {
            $this->assertStringContainsString("{$key}: [", $js, "the browser is missing the {$key} group");
            foreach ($statuses as $status) {
                $this->assertStringContainsString("'{$status}'", $js, "the browser is missing {$status} in {$key}");
            }
        }
    }

    /** The dashboard is a summary and must stay one. */
    public function test_the_dashboard_still_shows_only_its_summary_of_twelve(): void
    {
        collect(range(1, 20))->each(fn (int $n) => $this->makePackage(['courier_tracking_number' => 'DASH-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT)]));

        $this->portal()->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Dashboard')
            ->has('packages', 12)
            ->where('metrics.active', 20));
    }
}
