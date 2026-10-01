<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Models\Package;
use App\Models\User;
use App\Services\PaymentSettlementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The company's own books.
 *
 * What matters here is not that a page renders — it is that the numbers are the
 * right numbers: money billed once, money collected once, unpaid money aged by
 * how long the importer has actually had to pay it, and no silent addition of
 * one currency to another.
 */
class CompanyReportsTest extends TestCase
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

    private function admin(Company $company): User
    {
        return User::create([
            'company_id' => $company->id, 'name' => 'Books Admin',
            'email' => 'books.'.Str::random(6).'@carrier.test', 'password' => bcrypt('password'),
            'role' => 'company_admin', 'email_verified_at' => now(),
        ]);
    }

    private function ghanaOps(Company $company): User
    {
        return User::create([
            'company_id' => $company->id, 'name' => 'Ghana Ops',
            'email' => 'ghana.'.Str::random(6).'@carrier.test', 'password' => bcrypt('password'),
            'role' => 'ghana_operations', 'email_verified_at' => now(),
        ]);
    }

    /** An importer with one bill, part paid, issued a given number of days ago. */
    private function billedImporter(Company $company, array $overrides = []): array
    {
        $customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'IMP-'.Str::random(4),
            'name' => $overrides['name'] ?? 'Books Importer',
            'phone' => '+233 24 000 7001',
            'location' => 'Accra',
            'is_active' => true,
        ]);

        $issuedAt = $overrides['issued_days_ago'] ?? 10;
        $charge = $overrides['charge'] ?? 1000.00;
        $paid = $overrides['paid'] ?? 0.00;

        $package = Package::create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-REP-'.Str::random(5),
            'courier_tracking_number' => (string) random_int(43000000000000, 43999999999999),
            'shipping_mark' => 'GT(REP-'.Str::random(3).')',
            'expected_quantity' => 4, 'received_quantity' => 4,
            'actual_weight' => 55.5, 'length_cm' => 60, 'width_cm' => 40, 'height_cm' => 40, 'cbm' => 0.096,
            'current_status' => 'arrived_ghana',
            'received_at' => now()->subDays($overrides['received_days_ago'] ?? 20),
        ]);

        $consolidation = Consolidation::create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'reference' => 'CON-REP-'.Str::random(5),
            'total_cbm' => 0.096, 'rate_per_cbm' => 500.00, 'currency' => $overrides['currency'] ?? 'GHS',
            'charge_amount' => $charge, 'amount_paid' => $paid,
            'status' => 'confirmed',
            'confirmed_at' => now()->subDays($issuedAt),
        ]);

        $package->update(['consolidation_id' => $consolidation->id]);

        if ($paid > 0) {
            ImporterPayment::create([
                'company_id' => $company->id, 'customer_id' => $customer->id,
                'consolidation_id' => $consolidation->id,
                'reference' => 'PAY-REP-'.Str::random(5),
                'amount' => $paid, 'currency' => $overrides['currency'] ?? 'GHS',
                'status' => 'success', 'channel' => 'cash', 'paid_at' => now()->subDays(2),
            ]);
        }

        return [$customer, $consolidation];
    }

    /** @return array<string, mixed> */
    private function props(User $user, array $query = []): array
    {
        $response = $this->actingAs($user)->get(route('reports.index', $query))->assertOk();

        return $response->viewData('page')['props'];
    }

    // ------------------------------------------------------------ access

    public function test_only_company_administrators_see_the_books(): void
    {
        $company = $this->company();

        // Signed out first: actingAs() would otherwise still be in effect and
        // this would quietly test the wrong visitor.
        $this->get(route('reports.index'))->assertRedirect('https://'.config('portals.staff_domain').'/login');

        $this->actingAs($this->admin($company))->get(route('reports.index'))->assertOk();
        $this->actingAs($this->ghanaOps($company))->get(route('reports.index'))->assertForbidden();
        $this->actingAs($this->admin($company))->get(route('reports.export'))->assertOk();
        $this->actingAs($this->ghanaOps($company))->get(route('reports.export'))->assertForbidden();
    }

    public function test_another_companys_money_never_appears_in_the_books(): void
    {
        $mine = $this->company();
        $theirs = Company::create([
            'name' => 'Other Carrier', 'slug' => 'other-carrier-'.Str::random(4),
            'contact_name' => 'O', 'contact_email' => 'o@carrier.test', 'contact_phone' => '+233 20 000 3333',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $this->billedImporter($theirs, ['name' => 'Their Importer', 'charge' => 9999.00, 'paid' => 0]);
        [$customer, $consolidation] = $this->billedImporter($mine, ['name' => 'My Importer', 'charge' => 800.00, 'paid' => 300.00]);

        $props = $this->props($this->admin($mine));

        $this->assertSame(800.00, $props['summary']['billed']);
        $this->assertSame(300.00, $props['summary']['collected']);
        $this->assertSame(500.00, $props['summary']['outstanding']);
        $this->assertSame(1, $props['summary']['importersOwing']);
        $this->assertSame([$consolidation->customer_id], collect($props['balances'])->pluck('customer_id')->all());
        $this->assertSame('My Importer', $props['balances'][0]['name']);
    }

    // ---------------------------------------------------------- the money

    public function test_billed_collected_and_outstanding_add_up(): void
    {
        $company = $this->company();
        $this->billedImporter($company, ['name' => 'Pays In Full', 'charge' => 400.00, 'paid' => 400.00]);
        $this->billedImporter($company, ['name' => 'Pays Half', 'charge' => 600.00, 'paid' => 300.00]);

        $props = $this->props($this->admin($company));

        $this->assertSame(1000.00, $props['summary']['billed']);
        $this->assertSame(700.00, $props['summary']['collected']);
        $this->assertSame(300.00, $props['summary']['outstanding']);
        $this->assertSame(1, $props['summary']['importersOwing']);
        $this->assertCount(1, $props['balances'], 'an importer who paid in full is not a collection target');
        $this->assertSame('Pays Half', $props['balances'][0]['name']);
    }

    public function test_money_taken_by_hand_counts_as_collected(): void
    {
        $company = $this->company();

        // Cash, mobile money and bank transfers are recorded as a manual
        // settlement: the bill's amount_paid moves and no online payment row is
        // ever written. The books must count that money, or every company that
        // collects offline would look as if it had collected almost nothing.
        [$customer, $consolidation] = $this->billedImporter($company, ['name' => 'Pays At The Counter', 'charge' => 500.00, 'paid' => 0]);
        $consolidation->update(['amount_paid' => 200.00, 'payment_note' => 'Cash at the counter, receipt 1181']);

        $this->assertSame(0, ImporterPayment::query()->where('consolidation_id', $consolidation->id)->count(), 'the fixture has no gateway row');

        $props = $this->props($this->admin($company));

        $this->assertSame(200.00, $props['summary']['collected']);
        $this->assertSame(300.00, $props['summary']['outstanding']);
        $this->assertSame(200.00, round((float) collect($props['series'])->sum('collected'), 2), 'the month row agrees with the card');
    }

    public function test_billed_minus_collected_always_equals_outstanding(): void
    {
        $company = $this->company();

        // Every shape of settlement on one account: a card payment in full, a
        // part-payment taken by hand, an online payment that was partly
        // refunded, and a group that is not billed yet.
        $this->billedImporter($company, ['name' => 'Paid By Card', 'charge' => 400.00, 'paid' => 400.00]);
        [, $manual] = $this->billedImporter($company, ['name' => 'Paid By Hand', 'charge' => 600.00, 'paid' => 0]);
        $manual->update(['amount_paid' => 250.00, 'payment_note' => 'MoMo transfer, ref 88']);
        [$refundedCustomer, $refunded] = $this->billedImporter($company, ['name' => 'Partly Refunded', 'charge' => 300.00, 'paid' => 300.00]);
        ImporterPayment::query()->where('customer_id', $refundedCustomer->id)->update([
            'refunded_amount' => 100.00, 'status' => 'part_refunded', 'refunded_at' => now(),
        ]);
        $refunded->update(['amount_paid' => 200.00]);
        [, $draft] = $this->billedImporter($company, ['name' => 'Not Billed Yet', 'charge' => 900.00, 'paid' => 0]);
        $draft->update(['status' => 'draft', 'confirmed_at' => null]);

        $summary = $this->props($this->admin($company))['summary'];

        $this->assertSame(1300.00, $summary['billed'], 'the unconfirmed group is not a bill');
        $this->assertSame(850.00, $summary['collected'], '400 by card + 250 by hand + 200 left after the refund');
        $this->assertSame(450.00, $summary['outstanding']);
        $this->assertSame(
            round($summary['billed'] - $summary['collected'], 2),
            $summary['outstanding'],
            'a company that reads these three numbers together must never find them disagreeing',
        );
    }

    public function test_a_paystack_payment_lands_in_the_books_when_that_switch_is_turned_on(): void
    {
        $company = $this->company();
        $company->update([
            'paystack_subaccount_code' => 'ACCT_bookstest',
            'paystack_connection_status' => 'connected',
            'paystack_mode' => 'test',
            'paystack_connected_at' => now(),
        ]);

        [, $bill] = $this->billedImporter($company, ['name' => 'Pays By MoMo', 'charge' => 1000.00, 'paid' => 0]);

        // The row the customer portal writes when a checkout is opened, before
        // the gateway has confirmed anything.
        $payment = ImporterPayment::create([
            'company_id' => $company->id, 'customer_id' => $bill->customer_id,
            'consolidation_id' => $bill->id,
            'gateway' => 'paystack', 'reference' => 'PSK-REP-'.Str::random(8),
            'amount' => 400.00, 'currency' => 'GHS', 'status' => 'pending',
        ]);

        $this->assertSame(0.00, $this->props($this->admin($company))['summary']['collected'], 'an unconfirmed checkout is not money');

        // What the signed webhook hands the settlement service.
        app(PaymentSettlementService::class)->settle($payment, [
            'id' => 987654,
            'reference' => $payment->reference,
            'status' => 'success',
            'amount' => 40000,
            'currency' => 'GHS',
            'channel' => 'mobile_money',
            'paid_at' => now()->toIso8601String(),
            'subaccount' => ['subaccount_code' => 'ACCT_bookstest'],
        ]);

        $props = $this->props($this->admin($company));

        $this->assertSame(400.00, $props['summary']['collected'], 'an online payment is money in the books like any other');
        $this->assertSame(600.00, $props['summary']['outstanding']);
        $this->assertSame(600.00, round(collect($props['ageing'])->sum('amount'), 2), 'the rest is still owed, and aged');
        $this->assertSame(400.00, round((float) collect($props['series'])->sum('collected'), 2), 'and it sits in the month of its bill');

        $this->assertNotNull($bill->fresh()->last_payment_at, 'the bill is stamped when the gateway settles');

        $row = collect($props['balances'])->firstWhere('name', 'Pays By MoMo');
        $this->assertNotNull($row, 'a half-paid bill stays on the collection list');
        $this->assertSame(400.00, $row['paid']);
        $this->assertNotNull($row['last_payment_at'], 'the gateway date reaches the collection list');
    }

    public function test_a_bill_settled_at_the_counter_still_shows_when_it_was_paid(): void
    {
        $company = $this->company();
        [$customer, $settled] = $this->billedImporter($company, ['name' => 'Paid One Of Two', 'charge' => 400.00, 'paid' => 0]);

        // Recorded by hand, through the screen the office actually uses.
        $this->actingAs($this->admin($company))
            ->put(route('consolidations.update', $settled), [
                'amount_paid' => 400.00,
                'payment_note' => 'Cash at the counter, receipt 214',
            ])->assertSessionHasNoErrors();
        $this->assertNotNull($settled->fresh()->last_payment_at, 'the bill remembers the day the money came in');

        // A second bill, still unpaid, keeps this importer on the list — which
        // is the only place the date is shown.
        Consolidation::create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'reference' => 'CON-REP-'.Str::random(5),
            'total_cbm' => 0.5, 'rate_per_cbm' => 400.00, 'currency' => 'GHS',
            'charge_amount' => 200.00, 'amount_paid' => 0, 'status' => 'confirmed',
            'confirmed_at' => now()->subDays(3),
        ]);

        $row = collect($this->props($this->admin($company))['balances'])->firstWhere('name', 'Paid One Of Two');

        $this->assertNotNull($row);
        $this->assertSame(600.00, $row['billed']);
        $this->assertSame(400.00, $row['paid']);
        $this->assertSame(200.00, $row['outstanding']);
        $this->assertNotNull($row['last_payment_at'], 'money taken at the counter is dated too');
    }

    public function test_a_part_payment_made_by_hand_carries_its_own_date(): void
    {
        $company = $this->company();
        [, $bill] = $this->billedImporter($company, ['name' => 'Paying In Bits', 'charge' => 500.00, 'paid' => 0]);

        // Before last_payment_at existed this left no date anywhere: paid_at
        // only records the day a bill was *fully* settled, and a part payment
        // written at the counter writes no online payment row.
        $this->actingAs($this->admin($company))
            ->put(route('consolidations.update', $bill), [
                'amount_paid' => 200.00,
                'payment_note' => 'Mobile money, ref 91',
            ])->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertNull($bill->paid_at, 'still part paid');
        $this->assertNotNull($bill->last_payment_at, 'but the payment itself is dated');

        $row = collect($this->props($this->admin($company))['balances'])->firstWhere('name', 'Paying In Bits');
        $this->assertNotNull($row['last_payment_at'], 'and that date reaches the collection list and the CSV');
        $this->assertSame(200.00, $row['paid']);
        $this->assertSame(300.00, $row['outstanding']);
    }

    public function test_the_monthly_rows_add_up_to_the_cards_above_them(): void
    {
        $company = $this->company();
        // One bill settled this month, one still owing from a month ago: both
        // must sit in the row of the month they were billed in.
        $this->billedImporter($company, ['name' => 'This Month', 'charge' => 120.00, 'paid' => 60.00, 'issued_days_ago' => 10]);
        $this->billedImporter($company, ['name' => 'Last Month', 'charge' => 80.00, 'paid' => 0, 'issued_days_ago' => 40]);

        $props = $this->props($this->admin($company), ['months' => 12]);
        $series = collect($props['series']);

        $this->assertSame($props['summary']['billed'], round((float) $series->sum('billed'), 2), 'the table total is the billed card');
        $this->assertSame($props['summary']['collected'], round((float) $series->sum('collected'), 2), 'the table total is the collected card');

        foreach ($series as $month) {
            $this->assertLessThanOrEqual($month['billed'], $month['collected'], "collected more than billed in {$month['label']}");
        }
    }

    public function test_a_refund_reduces_what_was_collected(): void
    {
        $company = $this->company();
        [$customer, $consolidation] = $this->billedImporter($company, ['charge' => 500.00, 'paid' => 500.00]);

        ImporterPayment::query()->where('customer_id', $customer->id)->update([
            'refunded_amount' => 200.00, 'status' => 'part_refunded', 'refunded_at' => now(),
        ]);
        $consolidation->update(['amount_paid' => 300.00]);

        $props = $this->props($this->admin($company));

        $this->assertSame(300.00, $props['summary']['collected'], 'refunded money is not money in the bank');
        $this->assertSame(200.00, $props['summary']['outstanding']);
    }

    public function test_a_draft_consolidation_is_not_billed_yet(): void
    {
        $company = $this->company();
        [$customer, $consolidation] = $this->billedImporter($company, ['charge' => 500.00, 'paid' => 0]);
        $consolidation->update(['status' => 'draft', 'confirmed_at' => null]);

        $props = $this->props($this->admin($company));

        $this->assertSame(0.00, $props['summary']['billed']);
        $this->assertSame(0.00, $props['summary']['outstanding'], 'an unconfirmed group is not money owed');
        $this->assertSame([], $props['balances']);
    }

    public function test_charge_falls_back_to_volume_times_rate_when_no_amount_is_set(): void
    {
        $company = $this->company();
        [, $consolidation] = $this->billedImporter($company, ['charge' => 800.00, 'paid' => 0]);
        $consolidation->update(['charge_amount' => null, 'total_cbm' => 2.5, 'rate_per_cbm' => 400.00]);

        $props = $this->props($this->admin($company));

        $this->assertSame(1000.00, $props['summary']['billed'], '2.5 CBM at 400.00 is 1000.00');
    }

    // ------------------------------------------------------------ ageing

    public function test_outstanding_money_is_aged_from_when_the_bill_was_issued(): void
    {
        $company = $this->company();
        $this->billedImporter($company, ['name' => 'Fresh', 'charge' => 100.00, 'issued_days_ago' => 5]);
        $this->billedImporter($company, ['name' => 'Six Weeks', 'charge' => 200.00, 'issued_days_ago' => 45]);
        $this->billedImporter($company, ['name' => 'Two Months', 'charge' => 300.00, 'issued_days_ago' => 75]);
        $this->billedImporter($company, ['name' => 'Stale', 'charge' => 400.00, 'issued_days_ago' => 150]);

        $props = $this->props($this->admin($company));
        $buckets = collect($props['ageing'])->keyBy('bucket');

        $this->assertSame(100.00, $buckets['0–30 days']['amount']);
        $this->assertSame(200.00, $buckets['31–60 days']['amount']);
        $this->assertSame(300.00, $buckets['61–90 days']['amount']);
        $this->assertSame(400.00, $buckets['Over 90 days']['amount'], 'the band that needs a phone call');
        $this->assertSame(1, $buckets['Over 90 days']['importers']);

        $balances = collect($props['balances'])->keyBy('name');
        $this->assertSame(150, $balances['Stale']['oldest_days']);
        $this->assertSame(5, $balances['Fresh']['oldest_days']);
    }

    public function test_a_paid_bill_does_not_appear_in_the_ageing(): void
    {
        $company = $this->company();
        $this->billedImporter($company, ['charge' => 300.00, 'paid' => 300.00, 'issued_days_ago' => 200]);

        $props = $this->props($this->admin($company));

        $this->assertSame(0.0, round(collect($props['ageing'])->sum('amount'), 2));
        $this->assertSame(0, collect($props['ageing'])->sum('importers'));
    }

    // --------------------------------------------------------- currencies

    /**
     * Since 25 September the model pins every consolidation to GHS — an importer
     * is charged in cedis — so a row in another currency can only be a legacy
     * one. The report must still refuse to add it silently: money in another
     * currency is named and left out, never folded into the cedi total.
     */
    public function test_a_legacy_bill_in_another_currency_is_named_not_silently_added(): void
    {
        $company = $this->company();
        $this->billedImporter($company, ['charge' => 500.00, 'paid' => 0]);
        [, $legacy] = $this->billedImporter($company, ['charge' => 500.00, 'paid' => 0]);

        // Written around the model on purpose: this simulates a row created
        // before the rule existed, which is the only way one can exist now.
        \Illuminate\Support\Facades\DB::table('consolidations')
            ->where('id', $legacy->id)
            ->update(['currency' => 'GBP']);

        $props = $this->props($this->admin($company));

        $this->assertSame('GHS', $props['currency']);
        $this->assertSame(['GBP'], $props['currenciesExcluded']);
        $this->assertSame(500.00, $props['summary']['billed'], 'cedis and pounds are never added together');
    }

    public function test_the_sql_volume_agrees_with_the_package_model(): void
    {
        $company = $this->company();

        // Deliberately awkward fixtures: a zero received quantity that must
        // fall through to the expected count, a missing dimension, and a
        // fractional result that integer division would flatten to zero.
        $cases = [
            ['length_cm' => 60, 'width_cm' => 40, 'height_cm' => 40, 'received_quantity' => 2, 'expected_quantity' => 2],
            ['length_cm' => 60, 'width_cm' => 40, 'height_cm' => 40, 'received_quantity' => 0, 'expected_quantity' => 5],
            ['length_cm' => null, 'width_cm' => 40, 'height_cm' => 40, 'received_quantity' => 1, 'expected_quantity' => 1],
            ['length_cm' => 55, 'width_cm' => 35, 'height_cm' => 33, 'received_quantity' => 1, 'expected_quantity' => 1],
        ];

        foreach ($cases as $index => $case) {
            Package::create([
                'company_id' => $company->id,
                'secure_token' => Str::uuid()->toString(),
                'internal_package_id' => 'CGH-VOL-'.$index,
                'courier_tracking_number' => '4300VOL'.$index,
                'expected_quantity' => $case['expected_quantity'],
                'received_quantity' => $case['received_quantity'],
                'length_cm' => $case['length_cm'],
                'width_cm' => $case['width_cm'],
                'height_cm' => $case['height_cm'],
                'current_status' => 'received_verified_china',
                'received_at' => now(),
            ]);
        }

        $viaModel = round(Package::query()
            ->where('company_id', $company->id)
            ->where('internal_package_id', 'like', 'CGH-VOL-%')
            ->get()
            ->sum(fn (Package $package) => $package->cbm), 3);

        $viaSql = round((float) Package::query()
            ->where('company_id', $company->id)
            ->where('internal_package_id', 'like', 'CGH-VOL-%')
            ->selectRaw('coalesce(sum('.Package::volumeExpression().'), 0) as total')
            ->first()?->total, 3);

        $this->assertGreaterThan(0, $viaModel, 'the fixture must have measurable volume');
        $this->assertSame($viaModel, $viaSql, 'the report and the package record must not disagree about volume');
    }

    // ------------------------------------------------------------ volume

    public function test_volume_is_counted_by_the_day_cargo_was_received(): void
    {
        $company = $this->company();
        // The seeded demo packages would otherwise land in the same months and
        // this test would be counting them instead of its own fixtures.
        Package::query()->delete();

        $this->billedImporter($company, ['received_days_ago' => 3, 'charge' => 10.00]);
        $this->billedImporter($company, ['received_days_ago' => 40, 'charge' => 10.00]);

        $props = $this->props($this->admin($company), ['months' => 3]);
        $this->assertCount(3, $props['series']);

        /* The fixtures are dated relative to now(), so the months they land in
           have to be worked out the same way. They used to be assumed to be
           "this month" and "last month", which is only true from the 4th of a
           month onwards — on the 1st, "three days ago" is in the previous month
           and this test counted an empty October (found 1 October 2026). */
        $recent = collect($props['series'])->firstWhere('period', now()->subDays(3)->format('Y-m'));
        $older = collect($props['series'])->firstWhere('period', now()->subDays(40)->format('Y-m'));

        $this->assertSame(1, $recent['packages'], 'the carton received three days ago is counted in its own month');
        $this->assertSame(4, $recent['cartons']);
        $this->assertSame(55.5, $recent['weight']);
        $this->assertSame(1, $older['packages'], 'the carton received forty days ago is counted in its own month');
    }

    public function test_the_period_choice_is_limited_to_the_offered_months(): void
    {
        $company = $this->company();
        $props = $this->props($this->admin($company), ['months' => 99]);

        $this->assertSame(6, $props['months'], 'an unknown period falls back to half a year');
        $this->assertSame([3, 6, 12], $props['periodChoices']);
    }

    // ------------------------------------------------------------ export

    public function test_the_spreadsheet_export_carries_the_outstanding_balances(): void
    {
        $company = $this->company();
        [$customer] = $this->billedImporter($company, ['name' => 'Owes Money', 'charge' => 750.00, 'paid' => 250.00]);

        $response = $this->actingAs($this->admin($company))->get(route('reports.export'));

        $response->assertOk()->assertDownload();
        $csv = $response->streamedContent();
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", trim($csv)))));

        // Read as a spreadsheet would, rather than matching a quoted string:
        // fputcsv decides its own quoting and that is not the thing under test.
        $this->assertSame(
            ['Importer code', 'Importer', 'Phone', 'Billed', 'Paid', 'Outstanding', 'Oldest unpaid (days)', 'Last payment'],
            $lines[0],
        );
        $this->assertSame([$customer->customer_code, 'Owes Money', '+233 24 000 7001', '750.00', '250.00', '500.00', '10'], array_slice($lines[1], 0, 7));
        $this->assertSame('Summary', $lines[2][0]);
    }

    public function test_the_page_renders_for_a_company_with_no_billing_history_yet(): void
    {
        $company = $this->company();
        Consolidation::query()->delete();

        $props = $this->props($this->admin($company));

        $this->assertSame([], $props['balances']);
        $this->assertSame(0.00, $props['summary']['billed']);
        $this->assertCount(6, $props['series'], 'empty months are still months, not a blank page');
        $this->assertSame(0.0, (float) collect($props['series'])->sum('billed'));
    }
}
