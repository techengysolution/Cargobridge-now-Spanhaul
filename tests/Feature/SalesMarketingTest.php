<?php

namespace Tests\Feature;

use App\Models\SalesEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalesMarketingTest extends TestCase
{
    use RefreshDatabase;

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
            'utm_source' => 'industry-event',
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
        $this->assertSame('industry-event', $enquiry->utm_source);
        $this->assertNotNull($enquiry->consent_recorded_at);
        $this->assertNotNull($enquiry->ip_hash);
        $this->assertSame(64, strlen($enquiry->ip_hash));
        $this->assertStringNotContainsString('127.0.0.1', $enquiry->ip_hash);
    }

    public function test_honeypot_submission_is_silently_discarded(): void
    {
        $this->post(route('marketing.contact.store'), $this->validEnquiry(['website' => 'https://spam.invalid']))
            ->assertRedirect(route('marketing.contact'))
            ->assertSessionHas('sales_enquiry_received', true);

        $this->assertDatabaseCount('sales_enquiries', 0);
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
            ->get(route('owner.sales-enquiries.index', ['q' => 'Akwaaba', 'status' => 'qualified']))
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

        $this->actingAs($staff)
            ->get(route('owner.sales-enquiries.index'))
            ->assertForbidden();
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

    public function test_public_sitemap_lists_sales_and_trust_pages(): void
    {
        $this->get(route('marketing.sitemap'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('marketing.companies'), false)
            ->assertSee(route('marketing.pricing'), false)
            ->assertSee(route('marketing.contact'), false)
            ->assertSee(route('marketing.privacy'), false);
    }
}
