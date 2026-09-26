<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalDomainSeparationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_each_portal_route_uses_its_intended_subdomain(): void
    {
        $this->assertStringStartsWith('http://'.config('portals.owner_domain'), route('owner.dashboard'));
        $this->assertStringStartsWith('http://'.config('portals.staff_domain'), route('dashboard'));
        $this->assertStringStartsWith('http://'.config('portals.customer_domain'), route('tracking.home'));
        // The webhook is deliberately host-agnostic (signature-verified) so it
        // keeps working on cargo and spanhaul alike during the domain switch.
        $this->assertNotEmpty(route('webhooks.whatsapp.receive'));
    }

    public function test_owner_portal_does_not_expose_staff_operational_routes(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->get('http://'.config('portals.owner_domain').'/packages')->assertNotFound();
    }

    public function test_staff_portal_does_not_expose_owner_company_management(): void
    {
        $staff = User::where('role', 'company_admin')->firstOrFail();
        $this->actingAs($staff)->get('http://'.config('portals.staff_domain').'/companies')->assertNotFound();
    }

    public function test_customer_portal_does_not_expose_staff_screens(): void
    {
        // The customer host serves the importer's own pages and nothing from the
        // staff portal: operational listings are not routed here at all.
        $this->get('http://'.config('portals.customer_domain').'/customers')->assertNotFound();
        $this->get('http://'.config('portals.customer_domain').'/batches')->assertNotFound();
    }

    /**
     * GET /packages on the customer host became the importer's own page when the
     * owner asked for a searchable history ("Batch 1", 26 September 2026) — it
     * used to be POST-only, which is why this test previously asserted 405.
     * What matters is unchanged: the page shows one importer's cargo, and only
     * after their phone has proved that is who they are.
     */
    public function test_the_customer_package_list_is_the_importers_own_page(): void
    {
        $this->get('http://'.config('portals.customer_domain').'/packages')->assertRedirect();

        $customer = \App\Models\Customer::firstOrFail();
        $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', (string) $customer->phone)])
            ->get('http://'.config('portals.customer_domain').'/packages')
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->component('Customer/Packages'));
    }
}
