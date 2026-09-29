<?php

namespace Tests\Feature;

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Portal confinement.
 *
 * Pins the rule the business depends on: each audience reaches its own
 * side through its own subdomain and through nothing else.
 *
 *   control.techengysolutions.com  ->  TechEngy platform owner only
 *   staff.techengysolutions.com    ->  shipping-company staff only
 *   track.techengysolutions.com    ->  customers and public tracking only
 *
 * Because SESSION_DOMAIN is shared across the parent domain (so the owner
 * can preview a staff or customer view), isolation cannot rely on cookies.
 * It has to be enforced by host and by role, which is what this covers.
 */
class PortalConfinementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function host(string $key): string
    {
        return 'http://'.config('portals.'.$key);
    }

    private function chinaStaff(): User
    {
        $company = User::where('role', 'company_admin')->firstOrFail()->company;

        return User::create([
            'company_id' => $company->id,
            'name' => 'China Warehouse Officer',
            'email' => 'china@techengysolutions.com',
            'phone' => '+86 20 0000 0000',
            'role' => 'china_warehouse',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    private function ghanaStaff(): User
    {
        $company = User::where('role', 'company_admin')->firstOrFail()->company;

        return User::create([
            'company_id' => $company->id,
            'name' => 'Ghana Operations Officer',
            'email' => 'ghana@techengysolutions.com',
            'phone' => '+233 30 0000 0000',
            'role' => 'ghana_operations',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    /* ── Customers must never see a door into the staff side ───────── */

    public function test_customer_host_serves_the_customer_sign_in_not_the_staff_sign_in(): void
    {
        $this->get($this->host('customer_domain').'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Auth/Login'));
    }

    public function test_customer_host_does_not_serve_staff_password_reset(): void
    {
        $this->get($this->host('customer_domain').'/forgot-password')->assertNotFound();
    }

    public function test_customer_host_does_not_serve_the_staff_profile_page(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($staff)
            ->get($this->host('customer_domain').'/profile')
            ->assertNotFound();
    }

    public function test_customer_host_does_not_accept_a_staff_sign_in_attempt(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->post($this->host('customer_domain').'/login', [
            'email' => $staff->email,
            'password' => 'ChangeMe!2026',
        ])->assertNotFound();

        $this->assertGuest();
    }

    /* ── No portal is served on any other host ─────────────────────── */

    public function test_unrecognised_host_serves_no_portal_login(): void
    {
        $this->get('http://techengysolutions.com/login')->assertNotFound();
    }

    public function test_unrecognised_host_serves_no_profile(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($staff)->get('http://techengysolutions.com/profile')->assertNotFound();
    }

    /* ── Owner host is for the platform owner only ─────────────────── */

    public function test_company_admin_cannot_open_the_owner_dashboard(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        // Refused — and on the console's own address, with the console's own
        // sign-in page: the identity layer does not serve a company account on
        // the owner host, and no host is allowed to hand a browser to another one
        // (owner, 29 September 2026; PortalStaysOnItsHostTest).
        $this->actingAs($staff)
            ->get($this->host('owner_domain').'/dashboard')
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');
    }

    public function test_company_admin_cannot_open_owner_company_management(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($staff)
            ->get($this->host('owner_domain').'/companies')
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');
    }

    public function test_owner_host_does_not_serve_staff_operations(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();

        $this->actingAs($owner)->get($this->host('owner_domain').'/packages')->assertNotFound();
    }

    /* ── Staff host is for company staff only ──────────────────────── */

    public function test_staff_host_does_not_serve_owner_company_management(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($staff)->get($this->host('staff_domain').'/companies')->assertNotFound();
    }

    public function test_china_staff_cannot_manage_customers_or_notifications(): void
    {
        $china = $this->chinaStaff();

        $this->actingAs($china)->get($this->host('staff_domain').'/customers')->assertForbidden();
        $this->actingAs($china)->get($this->host('staff_domain').'/notifications')->assertForbidden();
    }

    public function test_ghana_staff_cannot_use_the_china_receiving_desk(): void
    {
        $ghana = $this->ghanaStaff();

        $this->actingAs($ghana)->get($this->host('staff_domain').'/receive')->assertForbidden();
    }

    public function test_ghana_staff_can_view_but_cannot_change_china_consolidations(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $ghana = $this->ghanaStaff();
        $package = Package::withoutGlobalScopes()
            ->where('company_id', $admin->company_id)
            ->whereNotNull('customer_id')
            ->firstOrFail();
        $consolidation = Consolidation::create([
            'company_id' => $admin->company_id,
            'customer_id' => $package->customer_id,
            'reference' => 'CONS-ROLE-GUARD',
            'total_cbm' => 0,
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);
        $package->update(['consolidation_id' => $consolidation->id]);

        $this->actingAs($ghana)->get(route('consolidations.show', $consolidation))->assertOk();
        $this->actingAs($ghana)->post(route('consolidations.store'), ['ids' => [$package->id]])->assertForbidden();
        $this->actingAs($ghana)->put(route('consolidations.update', $consolidation), ['rate_per_cbm' => 100])->assertForbidden();
        $this->actingAs($ghana)->post(route('consolidations.recompute', $consolidation))->assertForbidden();
        $this->actingAs($ghana)->post(route('consolidations.confirm', $consolidation))->assertForbidden();
        $this->actingAs($ghana)->post(route('consolidations.packages.remove', [$consolidation, $package]))->assertForbidden();
        $this->actingAs($ghana)->post(route('consolidations.destroy', $consolidation))->assertForbidden();

        $this->assertSame($consolidation->id, $package->fresh()->consolidation_id);
        $this->assertDatabaseHas('consolidations', ['id' => $consolidation->id, 'status' => 'draft']);
    }

    public function test_china_and_ghana_staff_cannot_take_over_each_others_shipment_stages(): void
    {
        $china = $this->chinaStaff();
        $ghana = $this->ghanaStaff();
        $loading = ShipmentBatch::create([
            'company_id' => $china->company_id,
            'reference' => 'ROLE-LOADING-01',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => 'loading',
            'created_by' => $china->id,
        ]);

        // A Ghana operator cannot skip China departure by directly choosing
        // the otherwise-valid in-transit status.
        $this->actingAs($ghana)
            ->post(route('batches.setStatus', $loading), ['status' => 'in_transit'])
            ->assertForbidden();
        $this->assertSame('loading', $loading->fresh()->status);

        $handoff = ShipmentBatch::create([
            'company_id' => $china->company_id,
            'reference' => 'ROLE-HANDOFF-01',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => 'in_transit',
            'created_by' => $china->id,
        ]);

        $this->actingAs($china)
            ->post(route('batches.setStatus', $handoff), ['status' => 'arrived_ghana'])
            ->assertForbidden();
        $this->assertSame('in_transit', $handoff->fresh()->status);

        $this->actingAs($ghana)
            ->post(route('batches.setStatus', $handoff), ['status' => 'arrived_ghana'])
            ->assertRedirect();
        $this->assertSame('arrived_ghana', $handoff->fresh()->status);
    }

    public function test_company_admin_can_reach_admin_tools_and_ghana_staff_cannot(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $ghana = $this->ghanaStaff();

        $this->actingAs($admin)->get($this->host('staff_domain').'/customers')->assertOk();
        $this->actingAs($ghana)->get($this->host('staff_domain').'/customers')->assertForbidden();
    }

    /* ── A suspended company loses access immediately ──────────────── */

    public function test_suspended_company_staff_lose_the_staff_portal(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();
        $staff->company->update(['status' => 'suspended']);

        $this->actingAs($staff)->get($this->host('staff_domain').'/packages')->assertForbidden();
    }

    /* ── Customers are session-scoped and cannot borrow a staff view ── */

    public function test_customer_session_cannot_open_the_staff_dashboard(): void
    {
        $customer = Customer::query()->firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->phone);

        $this->withSession(['customer_phone_digits' => $phone])
            ->get($this->host('staff_domain').'/dashboard')
            ->assertRedirect('https://'.config('portals.staff_domain').'/login');
    }

    public function test_customer_dashboard_is_only_served_on_the_customer_host(): void
    {
        $customer = Customer::query()->firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->phone);

        $this->withSession(['customer_phone_digits' => $phone])
            ->get($this->host('customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Dashboard'));

        $this->withSession(['customer_phone_digits' => $phone])
            ->get($this->host('staff_domain').'/dashboard')
            ->assertRedirect();
    }

    /* ── Public legal pages ─────────────────────────────────────────── */

    public function test_legal_pages_live_on_the_public_address(): void
    {
        // The property that matters is that no internal host ever renders them.
        $this->get($this->host('staff_domain').'/privacy')->assertNotFound();
        $this->get($this->host('owner_domain').'/terms')->assertNotFound();

        // The website serves them (owner, 26 September 2026: "public on
        // spanhaul"), and the tracking host — where they lived until then —
        // forwards rather than 404s, so a link written before the move works.
        $public = (string) config('portals.legacy_domain');
        foreach (['privacy', 'terms'] as $path) {
            $this->get('https://'.$public.'/'.$path)->assertOk();

            $this->get('https://'.config('portals.customer_domain').'/'.$path)
                ->assertStatus(301)
                ->assertRedirect('https://'.$public.'/'.$path);
        }
    }

    /* ── The owner's support preview is the one intended crossing ───── */

    public function test_owner_can_preview_staff_and_return(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $staff = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($owner)
            ->post($this->host('owner_domain')."/staff/{$staff->id}/preview")
            ->assertRedirect(route('dashboard'));

        $this->get($this->host('staff_domain').'/dashboard')->assertOk();
    }

    public function test_a_normal_staff_member_cannot_use_the_owner_preview_route(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();

        // The staff address routes GET forwards; the owner's preview endpoint is a
        // POST on the owner host and has no counterpart here, so the method is
        // refused. Either way the staff member cannot reach the preview.
        $response = $this->actingAs($staff)
            ->post($this->host('staff_domain')."/staff/{$staff->id}/preview");

        $this->assertContains($response->status(), [404, 405], 'the owner preview must not be reachable from a staff session');
        $this->assertStringNotContainsString('preview', (string) $response->headers->get('Location'));
    }
}
