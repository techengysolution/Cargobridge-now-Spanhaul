<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MultiPortalAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_an_owner_account_on_a_staff_route_is_answered_by_the_staff_address(): void
    {
        /* This assertion used to be its opposite: an owner who reached a staff
           route was redirected to route('owner.dashboard'), and that one line —
           repeated in EnsureCompanyStaff — is what made the freight address a
           door to the control panel. Owner, 29 September 2026: *"When ever a new
           update happens and I try opening the freight portal, now, it rather
           open the control portal … It should open the freight portal. That
           alone."* The staff address now answers on itself: its own sign-in.
           The whole rule, with the measurements that found it, is in
           PortalStaysOnItsHostTest. */
        $owner = User::where('role', 'system_admin')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertRedirect('https://'.config('portals.staff_domain').'/login');

        // …and the console is untouched: it serves him from its own address.
        $this->actingAs($owner)->get(route('owner.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Owner/Dashboard')->where('metrics.companies', 1));
    }

    public function test_company_staff_cannot_open_platform_owner_routes(): void
    {
        /* A company user who reaches the console's address is refused there —
         * signed out on that address, not handed to another one. The permission
         * is guarded twice: the identity layer never serves a company user on the
         * owner host (UsePortalIdentity), and `platform.owner` still refuses one
         * that arrives by any other route — asserted below through the preview
         * state, which is the one thing that makes the identity layer stand down
         * on purpose. Owner, 29 September 2026: *"It shouldn't open either … the
         * control … Fix this once and for all."* */
        $admin = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('owner.dashboard'))
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');

        $this->assertGuest();

        // One request, signed in for it, with a preview in progress: the
        // permission middleware is what refuses here.
        $this->actingAs($admin)
            ->withSession(['support_owner_id' => $admin->id])
            ->get(route('owner.dashboard'))
            ->assertForbidden();
    }

    public function test_owner_can_create_a_shipping_company_and_first_administrator(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.companies.store'), [
            'name' => 'Akwaaba Freight',
            'contact_name' => 'Ama Boateng',
            'contact_email' => 'contact@akwaaba.example',
            'contact_phone' => '+233240000001',
            'plan' => 'pilot',
            'staff_limit' => 8,
            'admin_name' => 'Kofi Manager',
            'admin_email' => 'admin@akwaaba.example',
            'admin_password' => 'StrongPassword!2026',
        ])->assertSessionHasNoErrors();

        $company = Company::where('name', 'Akwaaba Freight')->firstOrFail();
        $this->assertDatabaseHas('users', ['company_id' => $company->id, 'email' => 'admin@akwaaba.example', 'role' => 'company_admin']);
        $this->assertDatabaseHas('warehouses', ['company_id' => $company->id, 'country_code' => 'CN']);
    }

    /**
     * The company administrator's first password needs eight characters — enough
     * to hand over to a new shipping company without inventing a passphrase, and
     * the floor is enforced on the server, not just in the form.
     */
    public function test_owner_company_creation_accepts_an_eight_character_admin_password(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();

        $this->actingAs($owner)->post(route('owner.companies.store'), [
            'name' => 'Eight Character Freight',
            'contact_name' => 'Ama Boateng',
            'contact_email' => 'contact@eight-character.example',
            'contact_phone' => '+233240000002',
            'plan' => 'pilot',
            'staff_limit' => 8,
            'admin_name' => 'Eight Character Admin',
            'admin_email' => 'admin@eight-character.example',
            'admin_password' => 'freight8',
        ])->assertSessionHasNoErrors();

        $company = Company::where('name', 'Eight Character Freight')->firstOrFail();
        $admin = User::where('email', 'admin@eight-character.example')->firstOrFail();

        $this->assertSame($company->id, $admin->company_id);
        $this->assertTrue(Hash::check('freight8', $admin->password), 'the password typed is the one that signs them in');
    }

    public function test_owner_company_creation_rejects_a_seven_character_initial_admin_password(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();

        $this->actingAs($owner)->post(route('owner.companies.store'), [
            'name' => 'Short Password Freight',
            'contact_name' => 'Ama Boateng',
            'contact_email' => 'contact@short-password.example',
            'contact_phone' => '+233240000003',
            'plan' => 'pilot',
            'staff_limit' => 8,
            'admin_name' => 'Short Password Admin',
            'admin_email' => 'admin@short-password.example',
            'admin_password' => 'short12',
        ])->assertSessionHasErrors('admin_password');

        $this->assertDatabaseMissing('companies', ['name' => 'Short Password Freight']);
        $this->assertDatabaseMissing('users', ['email' => 'admin@short-password.example']);
    }

    public function test_china_staff_gets_a_separate_dashboard_and_cannot_manage_customers(): void
    {
        $company = Company::firstOrFail();
        $staff = User::create([
            'company_id' => $company->id,
            'name' => 'China Receiver',
            'email' => 'china@example.com',
            'role' => 'china_warehouse',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make('StrongPassword!2026'),
        ]);
        $this->actingAs($staff)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->component('Staff/ChinaDashboard'));
        $this->actingAs($staff)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('receive.index'))->assertOk();
    }

    public function test_owner_can_preview_staff_and_return_to_owner_portal(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $staff = User::where('role', 'company_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.staff.preview', $staff))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
        $this->post(route('support.return-owner'))->assertRedirect(route('owner.companies.show', $staff->company_id));
        $this->assertAuthenticatedAs($owner);
    }

    public function test_inertia_preview_actions_use_external_location_responses_between_subdomains(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($owner)
            ->withHeader('X-Inertia', 'true')
            ->post(route('owner.staff.preview', $staff))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('dashboard'));

        $this->withHeader('X-Inertia', 'true')
            ->post(route('support.return-owner'))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('owner.companies.show', $staff->company_id));

        $customer = Customer::firstOrFail();
        $this->actingAs($owner)
            ->withHeader('X-Inertia', 'true')
            ->post(route('owner.customers.preview', $customer))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('customer.dashboard'));

        $this->withHeader('X-Inertia', 'true')
            ->post(route('support.exit-customer'))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('owner.companies.show', $customer->company_id));
    }

    public function test_owner_can_preview_a_customer_without_exposing_an_otp(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $customer = Customer::firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $customer))->assertRedirect(route('customer.dashboard'));
        $this->get(route('customer.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Customer/Dashboard')->where('customer.name', $customer->name));
        $this->post(route('support.exit-customer'))->assertRedirect(route('owner.companies.show', $customer->company_id));
    }

    public function test_customer_can_use_a_phone_code_to_open_only_the_customer_portal(): void
    {
        config(['services.customer_portal.preview_code' => true]);
        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->phone);

        $response = $this->post(route('customer.request-code'), ['phone' => $customer->phone]);
        $response->assertRedirect(route('customer.verify'));
        $code = session('otp_preview');
        $this->assertNotEmpty($code);

        $this->post(route('customer.confirm-code'), ['code' => $code])->assertRedirect(route('customer.set-pin'));
        $this->post(route('customer.set-pin.store'), ['pin' => '4821', 'pin_confirmation' => '4821'])
            ->assertRedirect(route('customer.dashboard'));
        $this->get(route('customer.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Customer/Dashboard')->where('customer.name', $customer->name));
        $this->get(route('dashboard'))->assertRedirect('https://'.config('portals.staff_domain').'/login');
    }
}
