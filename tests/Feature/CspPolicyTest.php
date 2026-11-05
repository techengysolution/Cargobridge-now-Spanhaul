<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The policy the reports are judged against. Enforcement later should not
 * break the label scanner, so the worker and WebAssembly allowances stay put,
 * and 'unsafe-eval' never comes back.
 */
class CspPolicyTest extends TestCase
{
    public function test_policy_allows_the_ocr_worker_and_wasm_without_unsafe_eval(): void
    {
        $policy = (string) config('security.csp.policy');

        $this->assertStringContainsString("worker-src 'self' blob:", $policy);
        $this->assertStringContainsString("'wasm-unsafe-eval'", $policy);
        $this->assertStringNotContainsString("'unsafe-eval'", $policy);
    }

    public function test_the_label_photo_preview_can_load(): void
    {
        $this->assertStringContainsString("img-src 'self' data: blob:", (string) config('security.csp.policy'));
    }

    public function test_pages_send_the_policy_with_the_worker_allowance(): void
    {
        $response = $this->get('/login');

        $header = $response->headers->get('Content-Security-Policy-Report-Only')
            ?? $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($header);
        $this->assertStringContainsString("worker-src 'self' blob:", $header);
    }
}
