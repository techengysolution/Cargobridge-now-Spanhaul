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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Emptying the cargo book without emptying the company.
 *
 * The owner, 30 September 2026: *"Delete all packages from the system, let's
 * start fresh."* The risk in a reset like that is never the packages — it is
 * what a careless delete takes with them: the importer's account, the staff
 * login, the company's settings, or the other company's cargo. These tests hold
 * the line between "the cargo is gone" and "the account is gone".
 */
class PurgeCargoTest extends TestCase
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
            'internal_package_id' => 'CGH-PURGE-'.$n,
            'courier_tracking_number' => '88'.random_int(100000000, 999999999),
            'description' => 'Cargo to be purged',
            'shipping_method' => 'air',
            'expected_quantity' => 1,
            'current_status' => 'received_verified_china',
        ], $overrides));
    }

    private function secondCompanyWithCargo(): array
    {
        $company = Company::create([
            'name' => 'Other Carrier', 'slug' => 'other-'.Str::random(4),
            'contact_name' => 'O', 'contact_email' => 'o@carrier.test', 'contact_phone' => '+233 20 000 3333',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $theirCustomer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9002', 'name' => 'Their Importer',
            'phone' => '+233 24 111 2222', 'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $theirPackage = Package::create([
            'company_id' => $company->id, 'customer_id' => $theirCustomer->id,
            'secure_token' => (string) Str::uuid(), 'internal_package_id' => 'GT-OTHER-1',
            'courier_tracking_number' => 'THEIRS-PURGE-1', 'shipping_method' => 'air',
            'expected_quantity' => 1, 'current_status' => 'received_verified_china',
        ]);

        return [$company, $theirCustomer, $theirPackage];
    }

    public function test_without_force_it_reports_and_deletes_nothing(): void
    {
        $package = $this->package();

        $this->artisan('cargo:purge')
            ->expectsOutputToContain('Plan only. Nothing was deleted.')
            ->assertSuccessful();

        $this->assertDatabaseHas('packages', ['id' => $package->id]);
        $this->assertSame(0, ActivityLog::where('action', 'cargo.purged')->count());
    }

    public function test_it_empties_the_cargo_and_keeps_the_accounts(): void
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->customer->company_id, 'reference' => 'SHP-PURGE-1',
            'shipping_method' => 'air', 'origin' => 'Guangzhou', 'destination' => 'Accra',
            'status' => 'loading', 'created_by' => $this->admin->id,
        ]);

        $group = Consolidation::create([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'reference' => 'CONS-PURGE', 'total_cbm' => 0.1, 'rate_per_cbm' => 300,
            'charge_amount' => 30, 'status' => 'confirmed', 'created_by' => $this->admin->id,
        ]);

        $package = $this->package(['shipment_batch_id' => $batch->id, 'consolidation_id' => $group->id]);
        DB::table('status_histories')->insert([
            'company_id' => $this->customer->company_id, 'package_id' => $package->id,
            'new_status' => 'received_verified_china', 'created_at' => now(),
        ]);
        DB::table('notifications')->insert([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'package_id' => $package->id, 'event_type' => 'package_received', 'channel' => 'in_app',
            'recipient' => '+233200000000', 'rendered_message' => 'About a carton that is going away.',
            'idempotency_key' => 'purge-test-'.Str::random(8), 'delivery_status' => 'sent',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        /* A report with a reply on it: the first version of the purge asked for
           a column that does not exist (problem_report_id instead of report_id)
           — caught on the live server, not here, because no test had a reply
           row. This one does. (And the live tables are MyISAM, so that failed
           run was NOT rolled back; the order of the deletes is what keeps an
           interrupted run consistent.) */
        $reportId = DB::table('customer_problem_reports')->insertGetId([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'package_id' => $package->id, 'subject' => 'Damaged', 'message' => 'A corner is crushed.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_problem_replies')->insert([
            'company_id' => $this->customer->company_id, 'report_id' => $reportId,
            'author_type' => 'staff', 'body' => 'We will look at it.', 'created_at' => now(),
        ]);

        [$otherCompany, $theirCustomer, $theirPackage] = $this->secondCompanyWithCargo();

        $staffBefore = User::count();
        $customersBefore = Customer::count();

        $this->artisan('cargo:purge --force')->assertSuccessful();

        // The cargo is gone…
        $this->assertSame(0, Package::withoutGlobalScopes()->where('company_id', $this->customer->company_id)->count());
        $this->assertSame(0, ShipmentBatch::withoutGlobalScopes()->where('company_id', $this->customer->company_id)->count());
        $this->assertSame(0, Consolidation::where('company_id', $this->customer->company_id)->count());
        $this->assertSame(0, DB::table('status_histories')->where('company_id', $this->customer->company_id)->count());
        $this->assertSame(0, DB::table('notifications')->where('package_id', $package->id)->count());
        $this->assertSame(0, DB::table('customer_problem_reports')->where('id', $reportId)->count());
        $this->assertSame(0, DB::table('customer_problem_replies')->where('report_id', $reportId)->count(),
            'a reply about deleted cargo must go with the cargo');

        // …and the accounts are not.
        $this->assertSame($staffBefore, User::count(), 'staff logins must survive a cargo purge');
        $this->assertSame($customersBefore, Customer::count(), 'importers keep their accounts and their codes');
        $this->assertDatabaseHas('customers', ['id' => $this->customer->id]);

        /* Unscoped means every company's cargo — that is what "delete all
           packages from the system" asks for, and it is the command's stated
           default. What must survive is the ACCOUNT: another company's importer
           keeps their login and their code even when their cartons are gone. */
        $this->assertDatabaseMissing('packages', ['id' => $theirPackage->id]);
        $this->assertDatabaseHas('customers', ['id' => $theirCustomer->id]);
        $this->assertDatabaseHas('companies', ['id' => $otherCompany->id]);

        // And it is written down, like every other decision.
        $log = ActivityLog::where('action', 'cargo.purged')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Cargo book emptied', (string) $log->description);
    }

    public function test_scoped_to_one_company_it_leaves_the_other_alone(): void
    {
        $mine = $this->package();
        [$otherCompany, , $theirPackage] = $this->secondCompanyWithCargo();

        $this->artisan('cargo:purge --company='.$this->customer->company_id.' --force')->assertSuccessful();

        $this->assertDatabaseMissing('packages', ['id' => $mine->id]);
        $this->assertDatabaseHas('packages', ['id' => $theirPackage->id]);
        $this->assertDatabaseHas('companies', ['id' => $otherCompany->id]);
    }

    public function test_a_second_run_finds_nothing_to_do(): void
    {
        $this->package();

        $this->artisan('cargo:purge --force')->assertSuccessful();
        $this->artisan('cargo:purge')
            ->expectsOutputToContain('already empty')
            ->assertSuccessful();

        $this->assertSame(0, Package::withoutGlobalScopes()->count());
    }

    public function test_leftovers_from_an_interrupted_run_are_swept(): void
    {
        /* The owner's fresh start, and the first attempt at it, which died on a
           wrong column name AFTER it had deleted the report. On MyISAM nothing
           rolled back: the report was gone, its reply was not, and the notice
           about that reply pointed at a report nobody could look up again. The
           purge finds replies by their report and notices by their package or
           shipment, so neither would ever be found by a second run — and both
           would sit in the importer's portal and the office list for ever. */
        $package = $this->package();

        $reportId = DB::table('customer_problem_reports')->insertGetId([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'package_id' => $package->id, 'subject' => 'Crushed corner', 'message' => 'A corner is crushed.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $replyId = DB::table('customer_problem_replies')->insertGetId([
            'company_id' => $this->customer->company_id, 'report_id' => $reportId,
            'author_type' => 'staff', 'body' => 'Sorry about that.', 'created_at' => now(),
        ]);
        $noticeId = DB::table('notifications')->insertGetId([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'event_type' => 'problem_reply', 'channel' => 'sms', 'recipient' => '+233200000000',
            'rendered_message' => 'Your shipping team answered your report "Crushed corner".',
            'idempotency_key' => hash('sha256', "problem:{$reportId}:reply:{$replyId}:en"),
            'delivery_status' => 'sent', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // The interruption, reproduced: the report goes first, the rest stays.
        DB::table('customer_problem_reports')->where('id', $reportId)->delete();

        $this->artisan('cargo:purge --force')->assertSuccessful();

        $this->assertDatabaseMissing('customer_problem_replies', ['id' => $replyId]);
        $this->assertDatabaseMissing('notifications', ['id' => $noticeId]);
    }

    public function test_a_thread_that_survives_the_purge_keeps_its_reply_and_notice(): void
    {
        /* The over-deletion risk in the sweep above: it matches a notice to its
           report by the subject quoted in the message, so a thread that is NOT
           about any carton — filed with no package attached, which is exactly
           what survives this command — must keep its reply and its notice. */
        $this->package();

        $reportId = DB::table('customer_problem_reports')->insertGetId([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'package_id' => null, 'subject' => 'Where is my cargo', 'message' => 'Not about one carton.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $replyId = DB::table('customer_problem_replies')->insertGetId([
            'company_id' => $this->customer->company_id, 'report_id' => $reportId,
            'author_type' => 'staff', 'body' => 'It is on the way.', 'created_at' => now(),
        ]);
        $noticeId = DB::table('notifications')->insertGetId([
            'company_id' => $this->customer->company_id, 'customer_id' => $this->customer->id,
            'event_type' => 'problem_reply', 'channel' => 'app', 'recipient' => '+233200000000',
            'rendered_message' => 'Your shipping team answered your report "Where is my cargo".',
            'idempotency_key' => hash('sha256', "problem:{$reportId}:reply:{$replyId}:en"),
            'delivery_status' => 'delivered', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('cargo:purge --force')->assertSuccessful();

        $this->assertDatabaseHas('customer_problem_reports', ['id' => $reportId]);
        $this->assertDatabaseHas('customer_problem_replies', ['id' => $replyId]);
        $this->assertDatabaseHas('notifications', ['id' => $noticeId]);
    }
}
