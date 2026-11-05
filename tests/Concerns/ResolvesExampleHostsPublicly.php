<?php

namespace Tests\Concerns;

use App\Services\WebhookDispatcher;

/**
 * The sandbox has no DNS for the made-up *.example.com test hosts. These tests
 * exercise delivery, not resolution, so those names resolve to a public address.
 * Every other name still resolves for real, so the safety tests are unaffected.
 */
trait ResolvesExampleHostsPublicly
{
    protected function setUpResolvesExampleHostsPublicly(): void
    {
        WebhookDispatcher::$resolver = function (string $host): array {
            if (str_ends_with($host, '.example.com')) {
                return ['93.184.216.34'];
            }

            return (array) gethostbynamel($host);
        };
    }

    protected function tearDownResolvesExampleHostsPublicly(): void
    {
        WebhookDispatcher::$resolver = null;
    }
}
