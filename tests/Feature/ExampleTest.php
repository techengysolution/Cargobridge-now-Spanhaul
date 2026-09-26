<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_customer_tracking_subdomain_returns_a_successful_response(): void
    {
        $this->get(route('tracking.home'))->assertOk();
    }

    public function test_the_public_address_serves_the_website(): void
    {
        // It used to be a redirect to the tracking host; since 26 September 2026
        // the website itself lives here ("public on spanhaul").
        $this->get('https://'.config('portals.legacy_domain').'/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Welcome'));
    }

    public function test_old_cargo_domain_still_forwards_to_tracking(): void
    {
        $this->get('http://'.config('portals.old_domain'))
            ->assertRedirect('https://'.config('portals.customer_domain').'/');
    }

    public function test_whatsapp_webhook_is_reachable_on_the_service_domains(): void
    {
        foreach ([config('portals.legacy_domain'), config('portals.old_domain')] as $host) {
            // Missing/invalid signature is rejected, but the route itself resolves.
            $response = $this->get('http://'.$host.'/webhooks/whatsapp?hub_mode=x');
            $this->assertNotSame(404, $response->status(), 'webhook route must resolve on '.$host);
        }
    }
}
