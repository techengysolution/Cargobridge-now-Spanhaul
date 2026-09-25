<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The staff portal answers on the service address (spanhaul…) and the subdomains
 * it used to live on forward to it.
 *
 * The owner asked for the separate staff address to go. What must not go with it
 * is anybody's bookmark: a warehouse phone with a home-screen shortcut, an emailed
 * link, a link pasted into a group chat. Those still work — they land on the same
 * page they always did, one redirect later.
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

    /** @return list<string> */
    private function retiredHosts(): array
    {
        return (array) config('portals.staff_retired_domains', []);
    }

    public function test_the_staff_portal_is_the_service_address(): void
    {
        $this->assertSame('spanhaul.techengysolutions.com', $this->staffHost());
        $this->assertStringStartsWith('http://'.$this->staffHost(), route('dashboard'));
    }

    public function test_the_staff_sign_in_page_is_served_on_the_service_address(): void
    {
        $this->get('https://'.$this->staffHost().'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_the_retired_hosts_are_listed_and_no_longer_answer_as_portals(): void
    {
        $retired = $this->retiredHosts();

        $this->assertContains('freight.techengysolutions.com', $retired);
        $this->assertContains('staff.techengysolutions.com', $retired);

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

    public function test_a_bookmarked_customer_path_still_reaches_the_tracking_host(): void
    {
        $service = (string) config('portals.legacy_domain');
        $customer = (string) config('portals.customer_domain');

        $this->get('https://'.$service.'/track/ABC123?src=sms')
            ->assertStatus(301)
            ->assertRedirect('https://'.$customer.'/track/ABC123?src=sms');
    }

    public function test_the_service_address_does_not_forward_paths_the_customer_portal_never_had(): void
    {
        // This is the separation promise: the staff address serves its own routes
        // and forwards real customer paths — nothing else.
        $service = (string) config('portals.legacy_domain');

        $this->get('https://'.$service.'/companies')->assertNotFound();
        $this->get('https://'.$service.'/a-path-that-never-existed')->assertNotFound();
    }

    public function test_the_owner_console_is_untouched_by_the_move(): void
    {
        $service = (string) config('portals.legacy_domain');
        $owner = (string) config('portals.owner_domain');

        $this->get('https://'.$service.'/owner/companies')
            ->assertStatus(301)
            ->assertRedirect('https://'.$owner.'/companies');
    }
}
