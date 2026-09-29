<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Deleting a package, an importer, or a whole shipping company, from the
 * owner's control panel.
 *
 * The database on production enforces no foreign keys — every `_foreign`
 * column is an index, nothing more — so nothing cascades. If the application
 * does not remove the children, a "deleted" company leaves its packages, its
 * importers and its notifications in the database forever, invisible to every
 * screen. These tests exist to make sure the children actually go.
 */
class OwnerDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        // 'system_admin' is the platform owner role; a company administrator is
        // a different thing entirely and must not be able to do any of this.
        return User::factory()->create([
            'role' => 'system_admin',
            'company_id' => null,
            'is_active' => true,
        ]);
    }

    private function ownerHost(string $path): string
    {
        return 'http://'.config('portals.owner_domain').$path;
    }

    private function company(string $name = 'Purge Carrier'): Company
    {
        return Company::create([
            'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4),
            'contact_name' => 'P', 'contact_email' => Str::random(5).'@carrier.test', 'contact_phone' => '+233 20 000 5555',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    private function importer(Company $company, string $name = 'Deletable Importer'): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(4),
            'name' => $name,
            'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'location' => 'Accra',
            'is_active' => true,
        ]);
    }

    private function packageFor(Company $company, Customer $customer): Package
    {
        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-'.Str::random(5),
            'courier_tracking_number' => '7'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'description' => 'Household goods',
            'expected_quantity' => 1,
            'current_status' => 'package_expected',
        ]);
    }

    /** Rows left behind, per table, for one company. */
    private function leftovers(int $companyId): array
    {
        $counts = [];
        foreach (['customers', 'packages', 'notifications', 'status_histories', 'users'] as $table) {
            $counts[$table] = DB::table($table)->where('company_id', $companyId)->count();
        }
        $counts['companies'] = DB::table('companies')->where('id', $companyId)->count();

        return $counts;
    }

    // ------------------------------------------------------------------ authority

    public function test_only_the_platform_owner_can_delete(): void
    {
        $company = $this->company();
        $customer = $this->importer($company);
        $package = $this->packageFor($company, $customer);

        $staff = User::create([
            'company_id' => $company->id,
            'name' => 'Company Admin',
            'email' => Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => 'company_admin',
            'email_verified_at' => now(),
        ]);

        /* A company administrator is not the platform owner. The route sits
           behind the owner host, the identity layer and the platform.owner
           middleware, so this is refused — and refused on the console's own
           address, with the console's own sign-in page rather than a hand-off to
           another portal (owner, 29 September 2026: "It shouldn't open either …
           the control"; the rule is PortalStaysOnItsHostTest). */
        $this->actingAs($staff)
            ->post($this->ownerHost('/packages/'.$package->id.'/delete'), ['confirm' => $package->internal_package_id])
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');

        $this->assertSame(1, DB::table('packages')->where('id', $package->id)->count());
    }

    public function test_the_name_has_to_be_typed_exactly(): void
    {
        $company = $this->company('Goldfileds Translog');
        $customer = $this->importer($company);

        $this->actingAs($this->owner())
            ->post($this->ownerHost('/customers/'.$customer->id.'/delete'), ['confirm' => 'yes'])
            ->assertStatus(422);

        $this->assertSame(1, DB::table('customers')->where('id', $customer->id)->count(), 'a wrong phrase must delete nothing');
    }

    // ------------------------------------------------------------------- packages

    public function test_deleting_a_package_takes_its_own_data_and_leaves_the_rest_of_the_cargo(): void
    {
        $company = $this->company();
        $customer = $this->importer($company);
        $doomed = $this->packageFor($company, $customer);
        $survivor = $this->packageFor($company, $customer);

        DB::table('status_histories')->insert([
            ['company_id' => $company->id, 'package_id' => $doomed->id, 'new_status' => 'package_expected', 'created_at' => now()],
            ['company_id' => $company->id, 'package_id' => $survivor->id, 'new_status' => 'package_expected', 'created_at' => now()],
        ]);
        DB::table('package_attachments')->insert([
            'package_id' => $doomed->id, 'disk' => 'public', 'path' => 'package-labels/'.$doomed->id.'/label.jpg',
            'type' => 'label', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $warehouseStaff = User::factory()->create(['company_id' => $company->id, 'role' => 'ghana_operations']);
        $alertId = DB::table('staff_notifications')->insertGetId([
            'company_id' => $company->id, 'event_type' => 'package_received', 'title' => 'Package received',
            'body' => 'x', 'subject_type' => Package::class, 'subject_id' => $doomed->id, 'severity' => 'info', 'created_at' => now(),
        ]);
        DB::table('staff_notification_reads')->insert(['staff_notification_id' => $alertId, 'user_id' => $warehouseStaff->id, 'read_at' => now()]);

        $this->actingAs($this->owner())
            ->post($this->ownerHost('/packages/'.$doomed->id.'/delete'), ['confirm' => $doomed->internal_package_id])
            ->assertRedirect();

        $this->assertSame(0, DB::table('packages')->where('id', $doomed->id)->count());
        $this->assertSame(0, DB::table('status_histories')->where('package_id', $doomed->id)->count(), 'its history goes with it');
        $this->assertSame(0, DB::table('package_attachments')->where('package_id', $doomed->id)->count(), 'and its photos');
        $this->assertSame(0, DB::table('staff_notifications')->where('subject_type', Package::class)->where('subject_id', $doomed->id)->count(),
            'and no staff alert is left pointing at a package that no longer exists');
        $this->assertSame(0, DB::table('staff_notification_reads')->where('staff_notification_id', $alertId)->count(), 'nor the trace of who read it');

        $this->assertSame(1, DB::table('packages')->where('id', $survivor->id)->count(), 'the other package is untouched');
        $this->assertSame(1, DB::table('status_histories')->where('package_id', $survivor->id)->count());
        $this->assertSame(1, DB::table('customers')->where('id', $customer->id)->count(), 'the importer is untouched');
    }

    // ------------------------------------------------------------------ importers

    public function test_deleting_an_importer_takes_their_cargo_and_leaves_the_other_importer_alone(): void
    {
        $company = $this->company();
        $doomed = $this->importer($company, 'Leaving Importer');
        $kept = $this->importer($company, 'Staying Importer');

        $doomedPackage = $this->packageFor($company, $doomed);
        $keptPackage = $this->packageFor($company, $kept);

        DB::table('notifications')->insert([
            ['company_id' => $company->id, 'customer_id' => $doomed->id, 'package_id' => $doomedPackage->id,
                'idempotency_key' => Str::random(40), 'event_type' => 'package_registered', 'channel' => 'app',
                'recipient' => 'customer:'.$doomed->id, 'rendered_message' => 'x', 'delivery_status' => 'delivered',
                'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $company->id, 'customer_id' => $kept->id, 'package_id' => $keptPackage->id,
                'idempotency_key' => Str::random(40), 'event_type' => 'package_registered', 'channel' => 'app',
                'recipient' => 'customer:'.$kept->id, 'rendered_message' => 'x', 'delivery_status' => 'delivered',
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($this->owner())
            ->post($this->ownerHost('/customers/'.$doomed->id.'/delete'), ['confirm' => 'Leaving Importer'])
            ->assertRedirect();

        $this->assertSame(0, DB::table('customers')->where('id', $doomed->id)->count());
        $this->assertSame(0, DB::table('packages')->where('customer_id', $doomed->id)->count(), 'their packages go');
        $this->assertSame(0, DB::table('notifications')->where('customer_id', $doomed->id)->count(), 'and the messages about them');

        $this->assertSame(1, DB::table('customers')->where('id', $kept->id)->count(), 'the other importer stays');
        $this->assertSame(1, DB::table('packages')->where('customer_id', $kept->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('customer_id', $kept->id)->count());
    }

    // ------------------------------------------------------------------ companies

    public function test_deleting_a_company_removes_everything_it_owned_and_nothing_else(): void
    {
        $doomed = $this->company('Doomed Carrier');
        $survivor = $this->company('Surviving Carrier');

        $doomedImporter = $this->importer($doomed, 'Doomed Importer');
        $this->packageFor($doomed, $doomedImporter);
        $staff = User::create([
            'company_id' => $doomed->id, 'name' => 'Doomed Staff', 'email' => Str::random(6).'@carrier.test',
            'password' => bcrypt('password'), 'role' => 'company_admin', 'email_verified_at' => now(),
        ]);

        $keptImporter = $this->importer($survivor, 'Surviving Importer');
        $keptPackage = $this->packageFor($survivor, $keptImporter);

        $this->actingAs($this->owner())
            ->post($this->ownerHost('/companies/'.$doomed->id.'/delete'), ['confirm' => 'Doomed Carrier'])
            ->assertRedirect();

        // Nothing of the deleted company is left anywhere.
        $this->assertSame([
            'customers' => 0, 'packages' => 0, 'notifications' => 0, 'status_histories' => 0, 'users' => 0, 'companies' => 0,
        ], $this->leftovers($doomed->id));

        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $staff->email)->count());

        // And the other shipping company is exactly as it was.
        $this->assertSame(1, DB::table('companies')->where('id', $survivor->id)->count());
        $this->assertSame(1, DB::table('customers')->where('id', $keptImporter->id)->count());
        $this->assertSame(1, DB::table('packages')->where('id', $keptPackage->id)->count());
    }

    public function test_the_platform_keeps_a_record_of_what_was_deleted(): void
    {
        $company = $this->company('Audited Carrier');
        $importer = $this->importer($company);
        $this->packageFor($company, $importer);

        $this->actingAs($this->owner())
            ->post($this->ownerHost('/companies/'.$company->id.'/delete'), ['confirm' => 'Audited Carrier'])
            ->assertRedirect();

        // audit_logs is the platform's trail, not the tenant's: it survives the
        // purge it describes, or there would be no answer to "what happened here".
        $entry = DB::table('audit_logs')->where('action', 'owner.purge.company')->latest('id')->first();

        $this->assertNotNull($entry, 'the deletion is written down');
        $this->assertNull($entry->company_id, 'the record does not depend on the company it describes — the company is gone');
        $this->assertNotNull($entry->user_id, 'and names the owner who did it');

        $before = json_decode((string) $entry->before, true);
        $this->assertSame('Audited Carrier', $before['label']);
        $this->assertSame($company->id, $before['company_id'], 'the company is identified in the record itself');
        $this->assertSame('Audited Carrier', $before['company_name']);
        $this->assertSame(1, $before['removed']['importers'] ?? null, 'and records how much went with it');
        $this->assertSame(1, $before['removed']['packages'] ?? null);
    }

    public function test_gone_means_gone_from_the_owner_panel(): void
    {
        $company = $this->company('Vanishing Carrier');
        $importer = $this->importer($company);
        $package = $this->packageFor($company, $importer);

        $this->actingAs($this->owner())
            ->post($this->ownerHost('/packages/'.$package->id.'/delete'), ['confirm' => $package->internal_package_id])
            ->assertRedirect();

        // The panel must not still be showing it, and the company page must not
        // be tripping over a package that no longer exists. It still carries the
        // delete controls and the counts behind them, though: the page the owner
        // deletes from is the page they were already on.
        $this->actingAs($this->owner())
            ->get($this->ownerHost('/companies/'.$company->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Show')
                ->has('companyPurge.counts')
                ->has('packagePurge')
                ->has('customerPurge'));

        $this->actingAs($this->owner())
            ->get($this->ownerHost('/companies'))
            ->assertOk();
    }
}
