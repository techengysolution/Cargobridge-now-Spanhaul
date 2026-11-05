<?php

namespace Tests\Unit;

use App\Services\WebhookDispatcher;
use Tests\TestCase;

/**
 * Outbound webhooks must never reach an internal address — not as a literal IP,
 * not through a name that resolves inward, and not through a redirect.
 */
class WebhookEndpointSafetyTest extends TestCase
{
    public function test_literal_internal_addresses_are_refused(): void
    {
        foreach ([
            'https://10.0.0.5/hook',
            'https://169.254.169.254/latest/meta-data/',
            'https://127.0.0.1/hook',
            'https://192.168.1.10/hook',
            'https://100.64.0.1/hook',
            'https://[::1]/hook',
            'https://[fd00::1]/hook',
        ] as $url) {
            $this->assertNotNull(WebhookDispatcher::endpointError($url), $url);
        }
    }

    public function test_a_name_that_resolves_to_localhost_is_refused(): void
    {
        $this->assertNotNull(WebhookDispatcher::endpointError('https://localhost/hook'));
    }

    public function test_plain_http_is_refused(): void
    {
        $this->assertSame('endpoint must use https', WebhookDispatcher::endpointError('http://8.8.8.8/hook'));
    }

    public function test_a_public_address_is_accepted_and_pinned_to_itself(): void
    {
        $this->assertNull(WebhookDispatcher::endpointError('https://8.8.8.8/hook'));
        $this->assertSame('8.8.8.8', WebhookDispatcher::pinnedAddress('https://8.8.8.8/hook'));
    }

    public function test_public_ipv6_is_not_mistaken_for_internal(): void
    {
        $this->assertFalse(WebhookDispatcher::isInternalAddress('2606:4700:4700::1111'));
        $this->assertTrue(WebhookDispatcher::isInternalAddress('fe80::1'));
    }

    public function test_the_pinned_resolve_entry_has_the_right_shape(): void
    {
        $this->assertSame('example.com:443:93.184.216.34',
            WebhookDispatcher::resolveEntry('https://example.com/hook', '93.184.216.34'));
        $this->assertSame('example.com:8443:[2001:4860::8888]',
            WebhookDispatcher::resolveEntry('https://example.com:8443/hook', '2001:4860::8888'));
    }
}
