<?php

namespace Tests\Feature;

use App\Mail\SalesEnquiryReceived;
use App\Models\SalesEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalesMarketingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['marketing.sales_enquiry_recipient' => 'info@techengysolutions.com']);
    }

    private function validEnquiry(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Akwaaba Freight Limited',
            'contact_name' => 'Ama Mensah',
            'work_email' => 'AMA@AKWAABA.TEST',
            'phone' => '+233 24 555 0101',
            'role' => 'Operations lead',
            'monthly_shipments' => '500_1999',
            'current_process' => 'mixed',
            'message' => 'We need one view across Guangzhou and Accra.',
            'consent' => '1',
            'utm_source' => 'linkedin',
            'utm_medium' => 'paid-social',
            'utm_campaign' => 'ghana-forwarders',
            'utm_content' => 'workflow-banner',
            'landing_page' => '/for-shipping-companies',
            'referrer' => 'https://www.linkedin.com/feed/',
        ], $overrides);
    }

    private function owner(): User
    {
        return User::factory()->create([
            'role' => 'system_admin',
            'company_id' => null,
            'is_active' => true,
        ]);
    }

    public function test_focused_marketing_pages_are_public(): void
    {
        $pages = [
            'marketing.about' => 'Welcome',
            'marketing.companies' => 'Sales/Companies',
            'marketing.pricing' => 'Sales/Pricing',
            'marketing.contact' => 'Sales/Contact',
        ];

        foreach ($pages as $routeName => $component) {
            $this->get(route($routeName))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_contact_form_requires_identity_volume_and_explicit_consent(): void
    {
        $this->from(route('marketing.contact'))
            ->post(route('marketing.contact.store'), [])
            ->assertRedirect(route('marketing.contact'))
            ->assertSessionHasErrors(['company_name', 'contact_name', 'work_email', 'phone', 'monthly_shipments', 'consent']);

        $this->assertDatabaseCount('sales_enquiries', 0);
    }

    public function test_valid_demo_request_is_stored_with_normalized_email_consent_and_hashed_ip(): void
    {
        $this->from(route('marketing.contact'))
            ->post(route('marketing.contact.store'), $this->validEnquiry())
            ->assertRedirect(route('marketing.contact'))
            ->assertSessionHas('sales_enquiry_received', true);

        $enquiry = SalesEnquiry::sole();
        $this->assertSame('ama@akwaaba.test', $enquiry->work_email);
        $this->assertSame('new', $enquiry->status);
        $this->assertSame('linkedin', $enquiry->utm_source);
        $this->assertSame('paid-social', $enquiry->utm_medium);
        $this->assertSame('ghana-forwarders', $enquiry->utm_campaign);
        $this->assertSame('workflow-banner', $enquiry->utm_content);
        $this->assertSame('/for-shipping-companies', $enquiry->landing_page);
        $this->assertSame('https://www.linkedin.com/feed/', $enquiry->referrer);
        $this->assertNotNull($enquiry->consent_recorded_at);
        $this->assertNotNull($enquiry->notification_sent_at);
        $this->assertNull($enquiry->notification_failed_at);
        $this->assertNotNull($enquiry->ip_hash);
        $this->assertSame(64, strlen($enquiry->ip_hash));
        $this->assertStringNotContainsString('127.0.0.1', $enquiry->ip_hash);
        // 13 Sep 2026: enquiry mail moved to the queue so the visitor's POST
        // never waits on SMTP; the fake captures queue() as "queued".
        Mail::assertQueued(SalesEnquiryReceived::class, function (SalesEnquiryReceived $mail): bool {
            return $mail->hasTo('info@techengysolutions.com')
                && $mail->hasReplyTo('ama@akwaaba.test', 'Ama Mensah')
                && str_contains($mail->render(), 'Akwaaba Freight Limited');
        });
    }

    public function test_mail_configuration_failure_keeps_the_enquiry_in_the_sales_inbox(): void
    {
        config(['marketing.sales_enquiry_recipient' => 'not-an-email']);

        $this->post(route('marketing.contact.store'), $this->validEnquiry())
            ->assertRedirect(route('marketing.contact'))
            ->assertSessionHas('sales_enquiry_received', true);

        $enquiry = SalesEnquiry::sole();
        $this->assertNull($enquiry->notification_sent_at);
        $this->assertNotNull($enquiry->notification_failed_at);
        Mail::assertNothingSent();
    }

    public function test_sales_attribution_rejects_a_non_http_referrer(): void
    {
        $this->from(route('marketing.contact'))
            ->post(route('marketing.contact.store'), $this->validEnquiry([
                'referrer' => 'javascript:alert(1)',
            ]))
            ->assertRedirect(route('marketing.contact'))
            ->assertSessionHasErrors(['referrer']);

        $this->assertDatabaseCount('sales_enquiries', 0);
    }

    public function test_honeypot_submission_is_silently_discarded(): void
    {
        $this->post(route('marketing.contact.store'), $this->validEnquiry(['website' => 'https://spam.invalid']))
            ->assertRedirect(route('marketing.contact'))
            ->assertSessionHas('sales_enquiry_received', true);

        $this->assertDatabaseCount('sales_enquiries', 0);
        Mail::assertNothingSent();
    }

    public function test_demo_requests_are_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('marketing.contact.store'), $this->validEnquiry([
                'work_email' => "attempt{$attempt}@akwaaba.test",
            ]))->assertRedirect(route('marketing.contact'));
        }

        $this->post(route('marketing.contact.store'), $this->validEnquiry([
            'work_email' => 'blocked@akwaaba.test',
        ]))->assertTooManyRequests();

        $this->assertDatabaseCount('sales_enquiries', 5);
        Mail::assertQueuedCount(10); // five accepted posts x (owner note + lead receipt)
        Mail::assertNothingSent();
    }

    public function test_contact_page_confirms_a_successful_request(): void
    {
        $this->withSession(['sales_enquiry_received' => true])
            ->get(route('marketing.contact'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Contact')
                ->where('submitted', true));
    }

    public function test_owner_can_search_and_filter_the_sales_inbox(): void
    {
        SalesEnquiry::create(array_merge($this->validEnquiry(), [
            'work_email' => 'ama@akwaaba.test',
            'consent_recorded_at' => now(),
            'status' => 'qualified',
        ]));

        $this->actingAs($this->owner())
            ->get(route('owner.sales-enquiries.index', ['q' => 'ghana-forwarders', 'status' => 'qualified']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/SalesEnquiries/Index')
                ->has('enquiries.data', 1)
                ->where('enquiries.data.0.company_name', 'Akwaaba Freight Limited')
                ->where('counts.qualified', 1));
    }

    public function test_owner_can_record_follow_up_status_and_notes(): void
    {
        $owner = $this->owner();
        $enquiry = SalesEnquiry::create(array_merge($this->validEnquiry(), [
            'work_email' => 'ama@akwaaba.test',
            'consent_recorded_at' => now(),
        ]));

        $this->actingAs($owner)
            ->put(route('owner.sales-enquiries.update', $enquiry), [
                'status' => 'qualified',
                'owner_notes' => 'Workflow review booked with the operations lead.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $enquiry->refresh();
        $this->assertSame('qualified', $enquiry->status);
        $this->assertSame('Workflow review booked with the operations lead.', $enquiry->owner_notes);
        $this->assertNotNull($enquiry->contacted_at);
        $this->assertNull($enquiry->closed_at);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'sales_enquiry.updated',
            'user_id' => $owner->id,
            'subject_id' => $enquiry->id,
        ]);
    }

    public function test_company_staff_cannot_access_sales_enquiries(): void
    {
        $staff = User::factory()->create([
            'role' => 'company_admin',
            'is_active' => true,
        ]);

        // Refused by the console, on the console's own address: the identity
        // layer does not serve a company account there, and never hands the
        // browser to another portal (PortalStaysOnItsHostTest).
        $this->actingAs($staff)
            ->get(route('owner.sales-enquiries.index'))
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');
    }

    public function test_sales_enquiries_are_prunable_after_two_inactive_years(): void
    {
        $stale = SalesEnquiry::create(array_merge($this->validEnquiry(), [
            'work_email' => 'stale@akwaaba.test',
            'consent_recorded_at' => now()->subYears(3),
        ]));
        $stale->timestamps = false;
        $stale->updated_at = now()->subYears(2)->subDay();
        $stale->save();

        $fresh = SalesEnquiry::create(array_merge($this->validEnquiry(), [
            'work_email' => 'fresh@akwaaba.test',
            'consent_recorded_at' => now(),
        ]));

        $this->assertTrue($stale->prunable()->whereKey($stale)->exists());
        $this->assertFalse($fresh->prunable()->whereKey($fresh)->exists());
    }

    public function test_public_shell_exposes_brand_icons_and_keeps_private_portals_out_of_search(): void
    {
        // The marketing page is the website's home page since 26 September 2026
        // (owner: "public on spanhaul"), so its canonical and its share image
        // name that host rather than the tracking host.
        $home = route('marketing.home');

        $this->get(route('marketing.about'))
            ->assertOk()
            ->assertSee('<title inertia>China–Ghana freight operations software | Spanhaul</title>', false)
            ->assertSee('<link rel="icon" href="/images/favicon.ico" sizes="any">', false)
            ->assertSee('<meta inertia="og:image" property="og:image" content="'.rtrim($home, '/').'/images/spanhaul-og.png">', false)
            ->assertSee('<link inertia="canonical" rel="canonical" href="'.$home.'">', false)
            ->assertDontSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Disallow: /track/', $robots);
        $this->assertStringContainsString('Disallow: /login', $robots);
        // The sitemap is the website's, so it is named on the website's host.
        $this->assertStringContainsString('Sitemap: https://spanhaul.techengysolutions.com/sitemap.xml', $robots);
    }

    public function test_public_sitemap_lists_sales_and_trust_pages(): void
    {
        $this->get(route('marketing.sitemap'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('marketing.companies'), false)
            ->assertSee(route('marketing.pricing'), false)
            ->assertSee(route('marketing.contact'), false)
            ->assertSee(route('marketing.privacy'), false)
            ->assertSee(route('marketing.faq'), false)
            ->assertSee(route('marketing.how-it-works'), false);
    }
}
