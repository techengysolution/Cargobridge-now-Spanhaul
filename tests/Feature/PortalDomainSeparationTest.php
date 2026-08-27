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

    public function test_customer_portal_does_not_expose_staff_dashboard(): void
    {
        // POST /packages belongs to customer registration, but a staff-style GET
        // listing is unavailable on the customer host.
        $this->get('http://'.config('portals.customer_domain').'/packages')->assertStatus(405);
    }
}
