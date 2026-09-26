<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_customer_tracking_subdomain_returns_a_successful_response(): void
    {
        $this->get(route('tracking.home'))->assertOk();
    }

    public function test_legacy_cargo_domain_redirects_to_customer_tracking(): void
    {
        // The root keeps its trailing slash (see PortalRedirectController::permanentTo).
        $this->get('http://'.config('portals.legacy_domain'))
            ->assertRedirect('https://'.config('portals.customer_domain').'/');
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
