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
        $this->get('http://'.config('portals.legacy_domain'))->assertRedirect('https://'.config('portals.customer_domain'));
    }
}
