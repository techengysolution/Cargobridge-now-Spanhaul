<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each portal has a host of its own, and the staff portal's host is freight.
 *
 * Two owner decisions, one after the other, and this file is the second one:
 *
 *   25 September 2026 — the staff portal moved onto the service address
 *   (spanhaul…), so there was one address to remember and the old hosts became
 *   forwards.
 *
 *   26 September 2026 — *"It seems the staff portal is now hosted on the public
 *   domain, that and it alone is supposed to be on the
 *   freight.techengysolutions.com."* The service address is the company's public
 *   address — the business card, the invoice, the email signature — and the
 *   staff portal goes back to its own host.
 *
 * What must survive both moves is anybody's bookmark: a warehouse phone with a
 * home-screen shortcut, an emailed link, a link pasted into a group chat. Those
 * still land on the same screen, one redirect later — including a bookmark made
 * during the one day the staff portal lived on the service address.
 */
class StaffAddressMoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function staffHost(): string
    {
        return (string) config('portals.staff_domain');
    }

    private function serviceHost(): string
    {
        return (string) config('portals.legacy_domain');
    }

    /** @return list<string> */
    private function retiredHosts(): array
    {
        return (array) config('portals.staff_retired_domains', []);
    }

    public function test_the_staff_portal_has_a_host_of_its_own(): void
    {
        $this->assertSame('freight.techengysolutions.com', $this->staffHost());
        $this->assertStringStartsWith('http://'.$this->staffHost(), route('dashboard'));
        $this->assertStringStartsWith('http://'.$this->staffHost(), route('staff.login'));
    }

    public function test_the_staff_sign_in_page_is_served_on_the_staff_host(): void
    {
        $this->get('https://'.$this->staffHost().'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_the_staff_host_answers_its_root_with_the_sign_in_not_the_website(): void
    {
        $this->get('https://'.$this->staffHost().'/')
            ->assertStatus(302)
            ->assertRedirect('https://'.$this->staffHost().'/login');
    }

    public function test_the_retired_hosts_are_listed_and_no_longer_answer_as_portals(): void
    {
        $retired = $this->retiredHosts();

        $this->assertContains('staff.techengysolutions.com', $retired);
        $this->assertNotContains('freight.techengysolutions.com', $retired, 'freight is the staff host again');

        foreach ($retired as $host) {
            $this->assertNotSame($this->staffHost(), $host, 'a retired host must not be the live one');
        }
    }

    public function test_each_retired_host_forwards_a_staff_path_with_its_query_intact(): void
    {
        foreach ($this->retiredHosts() as $host) {
            $response = $this->get('https://'.$host.'/packages/412?tab=photos');

            $response->assertStatus(301);
            $response->assertRedirect('https://'.$this->staffHost().'/packages/412?tab=photos');
        }
    }

    public function test_each_retired_host_forwards_its_root(): void
    {
        foreach ($this->retiredHosts() as $host) {
            $this->get('https://'.$host.'/')
                ->assertStatus(301)
                ->assertRedirect('https://'.$this->staffHost().'/');
        }
    }

    public function test_a_retired_host_still_answers_the_health_check_locally(): void
    {
        // The deploy poller checks each webroot by address. Making it follow a
        // redirect would mean a broken host could still look healthy.
        foreach ($this->retiredHosts() as $host) {
            $this->get('https://'.$host.'/health')->assertOk();
        }
    }

    /**
     * The heart of the owner's instruction: the public address must not serve
     * the staff portal. Every staff screen is a forward there, and never a page.
     */
    public function test_the_service_address_forwards_every_staff_path_instead_of_serving_it(): void
    {
        $service = $this->serviceHost();
        $staff = $this->staffHost();

        // The real staff screens, by the path a bookmark holds — not a guessed
        // list: these are the GET routes the staff host actually registers.
        $staffPaths = ['login', 'dashboard', 'packages', 'packages/412', 'receive', 'shipments', 'reports',
            'customers', 'company-settings', 'team', 'usage-billing', 'alerts', 'problems', 'guide',
            'clearance', 'consolidations', 'loading-schedules', 'notifications', 'cargo-details'];

        foreach ($staffPaths as $path) {
            $response = $this->get('https://'.$service.'/'.$path);

            $response->assertStatus(301, "/{$path} must forward, not be answered here");
            $response->assertRedirect('https://'.$staff.'/'.$path);
        }
    }

    public function test_the_service_address_never_shows_a_staff_sign_in(): void
    {
        // A 200 here would mean the public address is serving the staff portal
        // again, which is the thing the owner objected to.
        $response = $this->get('https://'.$this->serviceHost().'/login');

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString('staff', strtolower((string) $response->headers->get('location', '')));
    }

    public function test_the_service_address_serves_the_website_and_forwards_importer_paths(): void
    {
        $service = $this->serviceHost();
        $customer = (string) config('portals.customer_domain');

        // The website itself (owner, 26 September 2026: "public on spanhaul").
        $this->get('https://'.$service.'/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Welcome'));

        // An importer path is one hop away, and keeps its query.
        $this->get('https://'.$service.'/track/ABC123?src=sms')
            ->assertStatus(301)
            ->assertRedirect('https://'.$customer.'/track/ABC123?src=sms');
    }

    public function test_the_service_address_does_not_forward_paths_nobody_serves(): void
    {
        $service = $this->serviceHost();

        $this->get('https://'.$service.'/a-path-that-never-existed')->assertNotFound();
    }

    public function test_the_owner_console_is_untouched_by_the_move(): void
    {
        $service = $this->serviceHost();
        $owner = (string) config('portals.owner_domain');

        $this->get('https://'.$service.'/owner/companies')
            ->assertStatus(301)
            ->assertRedirect('https://'.$owner.'/companies');
    }

    public function test_the_importer_host_is_untouched_by_the_move(): void
    {
        $customer = (string) config('portals.customer_domain');

        $this->get('https://'.$customer.'/')->assertRedirect('/login');
        $this->get('https://'.$customer.'/login')->assertOk();
        $this->get('https://'.$customer.'/track')->assertOk();
        // Staff screens are not routed on the importer host at all.
        $this->get('https://'.$customer.'/receive')->assertNotFound();
        $this->get('https://'.$customer.'/companies')->assertNotFound();
    }
}
