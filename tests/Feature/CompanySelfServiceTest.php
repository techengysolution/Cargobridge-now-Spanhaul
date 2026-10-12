<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SignsUpImporters;
use Tests\TestCase;

/**
 * A shipping company runs itself.
 *
 * Company administrators maintain their own contact details, the warehouse
 * address their importers are shown, and their own importer records —
 * without TechEngy editing the database, and without ever reaching another
 * company's data.
 */
class CompanySelfServiceTest extends TestCase
{
    use RefreshDatabase, SignsUpImporters;

    protected User $admin;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $this->company = $this->admin->company;
    }

    private function staff(string $role, string $email): User
    {
        return User::create([
            'company_id' => $this->company->id, 'name' => ucfirst($role).' Staff', 'email' => $email,
            'phone' => '+233 30 000 0000', 'role' => $role, 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    /** Issue a fresh per-share 24-hour invite for the acting company. */
    private function inviteFor(Company $company): CustomerInvite
    {
        return CustomerInvite::issue($company, $this->admin);
    }

    /* ── Company settings ───────────────────────────────────────────── */

    public function test_company_admin_can_open_their_own_settings(): void
    {
        $invite = $this->inviteFor($this->company);
        $this->assertSame(config('portals.customer_domain'), parse_url(route('customer.join.company', ['company' => $invite->company->slug, 'invite' => $invite->token]), PHP_URL_HOST));

        $this->actingAs($this->admin)
            ->get(route('company.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Company')
                ->has('company')
                ->has('warehouses')
                ->where('inviteUrl', fn (string $url) => $url === route('customer.join.company', ['company' => $invite->company->slug, 'invite' => $invite->token])));
    }

    public function test_company_admin_saves_the_address_their_importers_are_shown(): void
    {
        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'china_warehouse_address' => "Room 402, Baiyun District\nGuangzhou, China",
            'warehouse_receiver_prefix' => 'dcl',
            'china_warehouse_contact' => '+86 138 1234 5678',
            'ghana_office_address' => '12 Airport City, Accra',
            'support_phone' => '+233 30 200 4411',
            'support_email' => 'help@example.com',
        ])->assertRedirect();

        $this->company->refresh();
        $this->assertSame("Room 402, Baiyun District\nGuangzhou, China", $this->company->china_warehouse_address);
        $this->assertSame('DCL', $this->company->warehouse_receiver_prefix);
        $this->assertSame('+86 138 1234 5678', $this->company->china_warehouse_contact);
        $this->assertSame('+233 30 200 4411', $this->company->support_phone);
    }

    public function test_receiver_prefix_and_warehouse_contact_are_validated(): void
    {
        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'DCL ()',
            'china_warehouse_contact' => '',
        ])->assertSessionHasErrors(['warehouse_receiver_prefix', 'china_warehouse_contact']);

        $this->assertSame('TCL', $this->company->fresh()->warehouse_receiver_prefix);
    }

    public function test_a_saved_address_reaches_the_importer_portal_immediately(): void
    {
        $this->company->update(['china_warehouse_address' => null]);

        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'china_warehouse_address' => 'New Guangzhou address',
        ]);

        $customer = Customer::firstOrFail();
        $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', $customer->phone)])
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('companies.0.china_warehouse_address', 'New Guangzhou address'));
    }

    public function test_warehouse_staff_cannot_change_company_settings(): void
    {
        $this->actingAs($this->staff('china_warehouse', 'china@example.com'))
            ->get(route('company.settings.edit'))
            ->assertForbidden();

        $this->actingAs($this->staff('china_warehouse', 'china2@example.com'))
            ->put(route('company.settings.update'), ['support_phone' => '+233 00 000 0000'])
            ->assertForbidden();

        $this->assertNotSame('+233 00 000 0000', $this->company->refresh()->support_phone);
    }

    public function test_company_admin_manages_their_own_warehouses(): void
    {
        $this->actingAs($this->admin)->post(route('company.warehouses.store'), [
            'name' => 'Yiwu Warehouse', 'city' => 'Yiwu', 'country_code' => 'CN',
            'address' => 'Yiwu market road 8',
        ])->assertRedirect();

        $warehouse = Warehouse::where('name', 'Yiwu Warehouse')->firstOrFail();
        $this->assertSame($this->company->id, $warehouse->company_id);
        $this->assertTrue((bool) $warehouse->is_active);
        $this->assertNotEmpty($warehouse->code, 'a code must be generated automatically');

        $this->actingAs($this->admin)->post(route('company.warehouses.toggle', $warehouse))->assertRedirect();
        $this->assertFalse((bool) $warehouse->refresh()->is_active);
    }

    public function test_a_company_cannot_touch_another_companys_warehouse(): void
    {
        $other = Company::create(['name' => 'Rival Cargo', 'slug' => 'rival-cargo', 'status' => 'active']);
        $theirs = Warehouse::create([
            'company_id' => $other->id, 'name' => 'Rival Warehouse', 'code' => 'RIV-01',
            'country_code' => 'CN', 'city' => 'Yiwu', 'timezone' => 'Asia/Shanghai',
        ]);

        // Not 403: the company global scope makes another company's warehouse
        // invisible entirely, so route binding cannot even find it. That is a
        // stronger guarantee than refusing an action on a record you can see.
        $this->actingAs($this->admin)->post(route('company.warehouses.toggle', $theirs))->assertNotFound();
        $this->assertTrue((bool) $theirs->refresh()->is_active);
    }

    /* ── Importer records ───────────────────────────────────────────── */

    public function test_company_admin_edits_their_own_importer(): void
    {
        $customer = Customer::firstOrFail();

        $this->actingAs($this->admin)->put(route('customers.update', $customer), [
            'name' => 'Ama Boateng-Adjie',
            'location' => 'East Legon',
            'phone' => '+233 24 999 8888',
            'whatsapp_number' => '+233 24 999 8888',
            'email' => 'ama@example.com',
            'preferred_channels' => ['whatsapp', 'email'],
            'communication_consent' => true,
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('Ama Boateng-Adjie', $customer->name);
        $this->assertSame('+233 24 999 8888', $customer->phone);
        $this->assertSame(['whatsapp', 'email'], $customer->preferred_channels);
    }

    public function test_a_company_cannot_edit_another_companys_importer(): void
    {
        $customer = Customer::firstOrFail();

        $other = Company::create(['name' => 'Rival Cargo', 'slug' => 'rival-cargo-2', 'status' => 'active']);
        $rival = User::create([
            'company_id' => $other->id, 'name' => 'Rival Admin', 'email' => 'rival@example.com',
            'phone' => '+233 20 111 1111', 'role' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->actingAs($rival)->put(route('customers.update', $customer), [
            'name' => 'Hijacked', 'phone' => '+233 00 000 0000',
            'preferred_channels' => ['whatsapp'], 'communication_consent' => true,
        ])->assertNotFound();

        $this->assertNotSame('Hijacked', $customer->refresh()->name,
            'another company must not be able to rename this importer');
        $this->assertNotSame('+233 00 000 0000', $customer->phone,
            'another company must not be able to redirect this importer\'s messages');
    }

    public function test_deactivating_an_importer_ends_their_portal_access_but_keeps_history(): void
    {
        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->phone);
        $packagesBefore = Package::where('customer_id', $customer->id)->count();

        $this->actingAs($this->admin)->post(route('customers.toggle', $customer))->assertRedirect();
        $this->assertFalse((bool) $customer->refresh()->is_active);

        // They can no longer open the portal.
        $this->withSession(['customer_phone_digits' => $phone])
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertRedirect('http://'.config('portals.customer_domain').'/login');

        // Their shipment history is untouched.
        $this->assertSame($packagesBefore, Package::where('customer_id', $customer->id)->count());
    }

    /* ── Importer sees their shipment ───────────────────────────────── */

    public function test_importer_sees_which_shipment_their_package_is_on(): void
    {
        $customer = Customer::firstOrFail();
        $package = Package::where('customer_id', $customer->id)->firstOrFail();

        $batch = ShipmentBatch::create([
            'company_id' => $this->company->id, 'reference' => 'AIR-2609-77', 'shipping_method' => 'air',
            'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => 'in_transit',
            'estimated_arrival_at' => now()->addDays(9), 'created_by' => $this->admin->id,
        ]);
        $package->update(['shipment_batch_id' => $batch->id]);

        $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', $customer->phone)])
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            // The dashboard lists the importer's packages newest-first; the seeded
            // packages share a timestamp, so their order is not guaranteed. Assert the
            // batch shows up somewhere in the list rather than assuming position 0.
            ->assertInertia(fn (Assert $page) => $page
                ->where('packages', fn ($packages) => collect($packages)
                    ->contains(fn ($p) => data_get($p, 'batch.reference') === 'AIR-2609-77')));
    }

    public function test_company_admin_creates_staff_with_their_own_login(): void
    {
        $this->actingAs($this->admin)->post(route('team.store'), [
            'name' => 'Ghana Desk Officer',
            'email' => 'ghana@speedgh.com',
            'phone' => '+233 30 123 9876',
            'role' => 'ghana_operations',
            'password' => 'ChangeMe!2026',
        ])->assertRedirect();

        $staff = User::where('email', 'ghana@speedgh.com')->firstOrFail();
        $this->assertSame($this->admin->company_id, $staff->company_id);
        $this->assertSame('ghana_operations', $staff->role);
        $this->assertTrue((bool) $staff->is_active);

        // The new staff member signs in with their own login and lands on
        // their own role's dashboard.
        $this->post('http://'.config('portals.staff_domain').'/login', [
            'email' => 'ghana@speedgh.com', 'password' => 'ChangeMe!2026',
        ])->assertRedirect();

        $this->actingAs($staff)->get(route('dashboard'))->assertOk();
    }

    public function test_company_admin_cannot_manage_another_companys_staff(): void
    {
        $other = Company::create(['name' => 'Rival', 'slug' => 'rival-team', 'status' => 'active']);
        $theirs = User::create([
            'company_id' => $other->id, 'name' => 'Rival Staff', 'email' => 'rivalstaff@example.com',
            'role' => 'ghana_operations', 'is_active' => true, 'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->actingAs($this->admin)->post(route('team.toggle', $theirs))->assertForbidden();
        $this->assertTrue((bool) $theirs->refresh()->is_active);
    }

    public function test_non_admin_staff_cannot_open_the_team_page(): void
    {
        $china = User::create([
            'company_id' => $this->admin->company_id, 'name' => 'China Staff', 'email' => 'china@speedgh.com',
            'role' => 'china_warehouse', 'is_active' => true, 'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->actingAs($china)->get(route('team.index'))->assertForbidden();
    }

    public function test_company_admin_cannot_change_their_own_role_via_a_direct_request(): void
    {
        $this->actingAs($this->admin)
            ->put(route('team.update', $this->admin), ['role' => 'ghana_operations'])
            ->assertStatus(422);

        $this->assertSame('company_admin', $this->admin->fresh()->role);
    }

    public function test_company_staff_creation_and_reset_require_eight_character_passwords(): void
    {
        $this->actingAs($this->admin)->post(route('team.store'), [
            'name' => 'Short Password Staff',
            'email' => 'short-password@speedgh.com',
            'role' => 'ghana_operations',
            'password' => 'short12',
        ])->assertSessionHasErrors('password');

        $staff = $this->staff('ghana_operations', 'short-reset@speedgh.com');
        $originalPassword = $staff->password;

        $this->actingAs($this->admin)
            ->post(route('team.reset', $staff), ['password' => 'short12'])
            ->assertSessionHasErrors('password');

        $this->assertSame($originalPassword, $staff->fresh()->password);

        // Eight characters is the line, and a warehouse password of exactly that
        // length has to work — that is the whole point of moving the floor.
        $this->actingAs($this->admin)->post(route('team.store'), [
            'name' => 'Eight Character Staff',
            'email' => 'eight@speedgh.com',
            'role' => 'ghana_operations',
            'password' => 'cargo888',
        ])->assertSessionHasNoErrors();

        $created = User::where('email', 'eight@speedgh.com')->firstOrFail();
        $this->assertTrue(Hash::check('cargo888', $created->password));
    }

    public function test_company_admin_can_reset_a_staff_password(): void
    {
        $staff = User::create([
            'company_id' => $this->admin->company_id, 'name' => 'Reset Me', 'email' => 'reset@speedgh.com',
            'role' => 'ghana_operations', 'is_active' => true, 'email_verified_at' => now(), 'password' => bcrypt('OldPass!2026'),
        ]);

        $this->actingAs($this->admin)->post(route('team.reset', $staff), ['password' => 'NewPass!2026'])->assertRedirect();

        $this->assertTrue(Hash::check('NewPass!2026', $staff->refresh()->password));
    }

    public function test_owner_can_reset_a_company_staff_password(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $staff = User::create([
            'company_id' => $this->admin->company_id, 'name' => 'Owner Reset', 'email' => 'ownerreset@speedgh.com',
            'role' => 'china_warehouse', 'is_active' => true, 'email_verified_at' => now(), 'password' => bcrypt('Old!2026aa'),
        ]);

        $this->actingAs($owner)->post(route('owner.staff.reset', $staff), ['password' => 'OwnerSet!2026'])->assertRedirect();
        $this->assertTrue(Hash::check('OwnerSet!2026', $staff->refresh()->password));
    }

    public function test_an_importer_self_onboards_via_a_company_invite_link(): void
    {
        $company = $this->admin->company;
        $invite = $this->inviteFor($company);

        $this->get('http://'.config('portals.customer_domain').'/join/'.$invite->token)->assertOk();

        // The details form texts a code; the code is what creates the account.
        $this->signUpThroughInvite($invite, [
            'name' => 'Hazel Importer', 'location' => 'Accra', 'phone' => '+233 24 777 0001',
            'pin' => '4821', 'pin_confirmation' => '4821',
        ])->assertRedirect();

        $customer = Customer::where('phone', \App\Support\GhanaPhone::canonical('+233 24 777 0001'))->firstOrFail();
        $this->assertSame($company->id, $customer->company_id, 'the importer is linked to the inviting company');
        $this->assertSame('Accra', $customer->location);
        $this->assertMatchesRegularExpression('/^TCL\(HAZEL-ACCRA-\d{3,}\)$/', $customer->shipping_mark);
        $this->assertTrue((bool) $customer->communication_consent);
    }

    public function test_a_company_can_save_branding(): void
    {
        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'brand_color' => '#0a7d5f',
            'logo_data' => 'data:image/png;base64,AAAA',
        ])->assertRedirect();

        $this->assertSame('#0a7d5f', $this->admin->company->refresh()->brand_color);
        $this->assertNotNull($this->admin->company->logo_data);
    }

    public function test_a_logo_larger_than_mysql_text_saves_without_a_server_error(): void
    {
        // 120 KB reproduces the production failure against a 64-KiB TEXT
        // column while staying comfortably inside the bounded app limit.
        $logo = 'data:image/jpeg;base64,'.str_repeat('A', 120000);

        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'brand_color' => '#123456',
            'logo_data' => $logo,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($logo, $this->company->fresh()->logo_data);
    }

    public function test_saving_only_an_address_does_not_replace_or_remove_the_existing_logo(): void
    {
        $logo = 'data:image/jpeg;base64,'.str_repeat('A', 90000);
        $this->company->update(['logo_data' => $logo]);

        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'china_warehouse_address' => 'Address-only update, Guangzhou',
            'warehouse_receiver_prefix' => 'DCL',
            'china_warehouse_contact' => '+86 138 1000 2000',
            'ghana_office_address' => 'Accra office',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->company->refresh();
        $this->assertSame('Address-only update, Guangzhou', $this->company->china_warehouse_address);
        $this->assertSame($logo, $this->company->logo_data);
    }

    public function test_an_unbounded_or_invalid_logo_is_rejected_without_losing_the_saved_logo(): void
    {
        $original = 'data:image/png;base64,AAAA';
        $this->company->update(['logo_data' => $original]);

        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'logo_data' => 'data:image/jpeg;base64,'.str_repeat('A', 500001),
        ])->assertSessionHasErrors('logo_data');
        $this->assertSame($original, $this->company->fresh()->logo_data);

        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'logo_data' => 'not-an-image',
        ])->assertSessionHasErrors('logo_data');
        $this->assertSame($original, $this->company->fresh()->logo_data);
    }
}
