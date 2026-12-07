<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackPublicEngagement;
use App\Mail\SalesEnquiryAutoAck;
use App\Mail\SalesEnquiryReceived;
use App\Models\PageView;
use App\Models\SalesEnquiry;
use App\Services\SystemMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The 13 Sep hardening batch, one assertion cluster per finding:
 *
 * - audit #2  internal route names must never reach a public HTML head;
 * - audit #4  enquiry mail leaves the request path (queued) and the lead
 *             gets a receipt;
 * - audit #11 (future) the monitor flags an enquiry waiting >2h;
 * - audit #3  CSP ships in report-only mode with a working sink;
 * - audit #13 (partial) legacy hosts 301 with path and query intact;
 * - audit #12 first-party analytics counts views and attributes enquiries
 *             even when the form itself carried no utm fields.
 */
class PublicSurfaceHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function customerHost(): string
    {
        return (string) config('portals.customer_domain');
    }

    private function validEnquiry(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Akwaaba Freight Limited',
            'contact_name' => 'Ama Mensah',
            'work_email' => 'ama@akwaaba.test',
            'phone' => '+233540000000',
            'monthly_shipments' => 'under_100',
            'consent' => true,
        ], $overrides);
    }

    private function createEnquiry(array $overrides = []): SalesEnquiry
    {
        return SalesEnquiry::create(
            collect($this->validEnquiry($overrides))
                ->except('consent')
                ->all()
            + ['status' => 'new', 'source' => 'website', 'consent_recorded_at' => now()]
        );
    }

    public function test_public_host_html_never_ships_the_internal_route_table(): void
    {
        // Both public surfaces: the website (service address) and the tracking
        // host. Since 26 September 2026 the website pages are the ones that most
        // need this — they are the pages a search engine and a stranger see.
        $pages = [
            'https://'.config('portals.legacy_domain').'/',
            'https://'.config('portals.legacy_domain').'/pricing',
            'https://'.$this->customerHost().'/track',
        ];

        foreach ($pages as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();

            foreach (['owner.companies.update', 'owner.billing.close', 'webhooks.paystack', 'storage.local.upload', 'consolidations.bill.send'] as $internal) {
                $this->assertStringNotContainsString($internal, $html, "{$internal} leaked into {$url}");
            }

            // The routes real visitors need stay present.
            foreach (['tracking.show', 'marketing.contact', 'customer.login'] as $public) {
                $this->assertStringContainsString($public, $html, "{$public} was pruned but is needed on {$url}");
            }
        }
    }

    public function test_internal_portal_hosts_keep_their_route_table(): void
    {
        $staffHost = (string) config('portals.staff_domain');
        $response = $this->get('https://'.$staffHost.'/login');
        $response->assertOk();
        $this->assertStringContainsString('consolidations.index', (string) $response->getContent());
    }

    public function test_legacy_host_redirects_permanently_and_keeps_path_and_query(): void
    {
        $legacy = (string) config('portals.legacy_domain');
        $response = $this->get('https://'.$legacy.'/track/ABC123?src=sms');
        $response->assertStatus(301);
        $response->assertRedirect('https://'.$this->customerHost().'/track/ABC123?src=sms');
    }

    public function test_owner_legacy_paths_map_onto_the_owner_host(): void
    {
        $legacy = (string) config('portals.legacy_domain');
        $owner = (string) config('portals.owner_domain');
        $this->get('https://'.$legacy.'/owner/companies')
            ->assertStatus(301)
            ->assertRedirect('https://'.$owner.'/companies');
        $this->get('https://'.$legacy.'/owner')
            ->assertStatus(301)
            ->assertRedirect('https://'.$owner.'/dashboard');
    }

    /**
     * The camera must stay available to this app's own pages.
     *
     * `Permissions-Policy: camera=()` is not "we do not use the camera" — it
     * refuses `getUserMedia` before the browser asks the user, so the live
     * scanner opened for a fraction of a second and fell through to the phone's
     * camera app. That is the owner's bug report of 28 September 2026
     * ("it just flashes and the camera screen open for you to shutter"),
     * reported again after the live scanner shipped. `camera=(self)` keeps the
     * protection where it matters — nothing embedded elsewhere may use the
     * camera — and this test stops anyone tightening it back by accident.
     */
    public function test_our_own_pages_may_use_the_camera_and_nothing_else_may(): void
    {
        $response = $this->get('https://freight.techengysolutions.com/login');
        $response->assertOk();

        $policy = (string) $response->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=(self)', $policy);

        // The rest of the sensitive features stay shut: nothing in the app asks.
        foreach (['geolocation=()', 'microphone=()', 'payment=()'] as $closed) {
            $this->assertStringContainsString($closed, $policy);
        }
    }

    public function test_csp_header_ships_report_only_with_a_sink(): void
    {
        $this->get('https://'.$this->customerHost().'/track')
            ->assertOk()
            ->assertHeaderContains('Content-Security-Policy-Report-Only', "default-src 'self'")
            ->assertHeaderContains('Content-Security-Policy-Report-Only', 'report-uri')
            ->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_csp_script_policy_is_nonce_only_and_inline_scripts_carry_the_nonce(): void
    {
        $response = $this->get('https://'.$this->customerHost().'/track')->assertOk();

        $header = (string) $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $header);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $header);
        $this->assertStringNotContainsString('__CSP_NONCE__', $header);

        preg_match("/'nonce-([A-Za-z0-9+\\/=]+)'/", $header, $m);
        $nonce = $m[1];

        $html = $response->getContent();
        $this->assertStringContainsString('<script nonce="'.$nonce.'">', $html);
        preg_match_all('/<script\b([^>]*)>/i', $html, $tags);
        foreach ($tags[1] as $attrs) {
            // External scripts are governed by their host, and JSON-LD is data, not code.
            if (str_contains($attrs, 'src=') || str_contains($attrs, 'application/ld+json')) {
                continue;
            }
            $this->assertStringContainsString('nonce="'.$nonce.'"', $attrs, 'inline script without the response nonce: '.$attrs);
        }
    }

    public function test_json_ld_block_cannot_close_its_own_script_element(): void
    {
        $html = (string) $this->get('https://'.$this->customerHost().'/track')->assertOk()->getContent();

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $m);
        $this->assertNotEmpty($m, 'JSON-LD block is present');
        $this->assertStringNotContainsString('<', $m[1]);
    }

    public function test_csp_report_endpoint_accepts_reports_without_csrf(): void
    {
        $this->post('/csp-report', [], ['Content-Type' => 'application/csp-report'])
            ->assertNoContent();
    }

    public function test_enquiry_mails_leave_the_request_path_and_the_lead_gets_a_receipt(): void
    {
        Mail::fake(); // the fake captures queue() as "queued", nothing sends inline

        $this->post(route('marketing.contact.store'), $this->validEnquiry())
            ->assertRedirect()
            ->assertSessionHas('sales_enquiry_received', true);

        Mail::assertQueued(SalesEnquiryReceived::class, fn ($m) => $m->hasTo('info@techengysolutions.com'));
        Mail::assertQueued(SalesEnquiryAutoAck::class, fn ($m) => $m->hasTo('ama@akwaaba.test'));
        Mail::assertNothingSent();
        $this->assertNotNull(SalesEnquiry::sole()->notification_sent_at);
    }

    public function test_monitor_flags_new_enquiries_waiting_past_the_sla(): void
    {
        config([
            'monitoring.portal_urls' => [],
            'monitoring.check_certificates' => false,
            'monitoring.sales_sla_hours' => 2,
        ]);
        Http::fake();

        $enquiry = $this->createEnquiry();
        $run = app(SystemMonitor::class)->run(false);
        $sla = collect($run->checks)->firstWhere('label', 'Sales enquiry first reply');
        $this->assertTrue($sla['ok'], 'a brand-new enquiry must not breach the SLA');

        $enquiry->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();
        $run = app(SystemMonitor::class)->run(false);
        $sla = collect($run->checks)->firstWhere('label', 'Sales enquiry first reply');
        $this->assertFalse($sla['ok'], 'a 3-hour-old unanswered enquiry must raise attention');

        // A recorded first reply clears it again.
        $enquiry->forceFill(['contacted_at' => now()])->saveQuietly();
        $run = app(SystemMonitor::class)->run(false);
        $sla = collect($run->checks)->firstWhere('label', 'Sales enquiry first reply');
        $this->assertTrue($sla['ok']);
    }

    public function test_public_page_views_are_counted_as_daily_aggregates(): void
    {
        $host = $this->customerHost();
        $this->get('https://'.$host.'/track')->assertOk();
        $this->get('https://'.$host.'/track')->assertOk();

        $row = PageView::sole();
        $this->assertSame(2, (int) $row->views);
        $this->assertSame('/track', $row->path);
        $this->assertSame(now()->toDateString(), (string) $row->viewed_on);
    }

    public function test_first_touch_utm_cookie_attributes_a_later_enquiry(): void
    {
        Mail::fake();
        // The website's own host: the enquiry form and the campaign landing
        // pages are the website's (owner, 26 September 2026).
        $host = (string) config('portals.legacy_domain');

        $response = $this->get('https://'.$host.'/for-shipping-companies?utm_source=whatsapp&utm_campaign=forwarders');

        $cookie = collect($response->headers->getCookies())->first(
            fn ($c) => $c->getName() === TrackPublicEngagement::COOKIE
        );
        $this->assertNotNull($cookie, 'first-touch cookie was not set');

        $cipher = rawurldecode((string) $cookie->getValue());
        // Mirror exactly what EncryptCookies does on a real request: decrypt,
        // then strip the per-name CookieValuePrefix.
        $plain = \Illuminate\Cookie\CookieValuePrefix::validate(
            $cookie->getName(),
            (string) Crypt::decryptString($cipher),
            app('encrypter')->getAllKeys()
        );
        $payload = json_decode((string) $plain, true);
        $this->assertSame('whatsapp', $payload['utm_source']);
        $this->assertSame('/for-shipping-companies', $payload['landing_page']);

        // Days later, the form itself carries nothing; replaying the cookie
        // with plain values lets the test harness encrypt it exactly the way
        // EncryptCookies expects (browser-equivalent round trip).
        $this->withCookie($cookie->getName(), (string) $plain)
            ->post('https://'.$host.'/contact', $this->validEnquiry())
            ->assertRedirect();

        $enquiry = SalesEnquiry::sole();
        $this->assertSame('whatsapp', $enquiry->utm_source);
        $this->assertSame('forwarders', $enquiry->utm_campaign);
        $this->assertSame('/for-shipping-companies', $enquiry->landing_page);
    }
}
