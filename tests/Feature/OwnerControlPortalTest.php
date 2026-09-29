<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Notification;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Covers the owner control-panel work: the platform-wide pages that replaced
 * the dead sidebar items, company editing, billing, and the audit trail.
 */
class OwnerControlPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('role', 'system_admin')->firstOrFail();
        $this->company = Company::firstOrFail();
    }

    /** A second tenant, so platform-wide pages can be proven to cross companies. */
    private function secondCompany(string $name = 'Second Freight GH'): Company
    {
        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'contact_name' => 'Ama Second',
            'contact_email' => 'ama@second.test',
            'contact_phone' => '+233 20 111 2222',
            'status' => 'active',
            'plan' => 'starter',
            'staff_limit' => 5,
            'activated_at' => now(),
        ]);
    }

    /** The credential check fails without these, which would mask the check under test. */
    private function fakeWhatsAppCredentials(): void
    {
        config(['services.whatsapp.token' => str_repeat('a', 60)]);
        config(['services.whatsapp.phone_number_id' => '1294463440397489']);
        config(['services.whatsapp.waba_id' => '95410461051418']);
    }

    private function staffFor(Company $company, string $email, string $role = 'china_warehouse'): User
    {
        return User::create([
            'company_id' => $company->id,
            'name' => 'Staff '.$email,
            'email' => $email,
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make('ChangeMe!2026'),
        ]);
    }

    // ---------------------------------------------------------------------
    // The pages that replaced the dead sidebar items
    // ---------------------------------------------------------------------

    public function test_all_staff_page_lists_staff_across_every_company(): void
    {
        $other = $this->secondCompany();
        $this->staffFor($other, 'other.staff@test.test');

        $this->actingAs($this->owner)->get(route('owner.staff.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Staff/Index')
                ->has('staff.data', 2)
                ->where('totals.all', 2));
    }

    public function test_all_staff_page_filters_by_interface(): void
    {
        $this->staffFor($this->company, 'ghana.desk@test.test', 'ghana_operations');

        $this->actingAs($this->owner)
            ->get(route('owner.staff.index', ['role' => 'ghana_operations']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Staff/Index')
                ->has('staff.data', 1)
                ->where('staff.data.0.email', 'ghana.desk@test.test'));
    }

    public function test_all_staff_page_excludes_the_platform_owner(): void
    {
        // The owner has no company_id, so must never appear in a staff list.
        $this->actingAs($this->owner)->get(route('owner.staff.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Staff/Index')
                ->where('staff.data.0.email', 'admin@techengysolutions.com'));
    }

    public function test_all_shipments_page_lists_batches_platform_wide(): void
    {
        $this->actingAs($this->owner)->get(route('owner.shipments.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Shipments/Index')
                ->has('batches.data', 2)
                ->where('totals.all', 2)
                ->where('totals.open', 2));
    }

    public function test_all_shipments_page_filters_by_method(): void
    {
        $this->actingAs($this->owner)
            ->get(route('owner.shipments.index', ['method' => 'sea']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Shipments/Index')
                ->has('batches.data', 1)
                ->where('batches.data.0.reference', 'SEA-2608-04'));
    }

    public function test_reports_page_returns_volume_and_revenue(): void
    {
        $this->actingAs($this->owner)->get(route('owner.reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Reports/Index')
                ->has('periods', 6)
                ->where('totals.companies', 1)
                ->has('volume', 1)
                ->where('volume.0.name', $this->company->name)
                ->where('volume.0.packages_all_time', Package::withoutGlobalScopes()->count())
                ->has('revenue.companies', 0)
                ->where('revenue.collected_total', 0));
    }

    public function test_reports_page_counts_packages_into_the_current_month(): void
    {
        $this->actingAs($this->owner)->get(route('owner.reports.index', ['months' => 3]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Reports/Index')
                ->has('periods', 3)
                // The seeder creates every package in the current month.
                ->where('volume.0.package_total', Package::withoutGlobalScopes()->count()));
    }

    public function test_search_finds_a_package_by_tracking_number_and_names_its_company(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->owner)
            ->get(route('owner.search', ['q' => $package->courier_tracking_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Search')
                ->where('term', $package->courier_tracking_number)
                ->has('results.packages', 1)
                ->where('results.packages.0.company.name', $this->company->name));
    }

    public function test_search_finds_a_company_from_a_second_tenant(): void
    {
        $other = $this->secondCompany('Kotoka Global Cargo');

        $this->actingAs($this->owner)
            ->get(route('owner.search', ['q' => 'Kotoka']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Search')
                ->has('results.companies', 1)
                ->where('results.companies.0.id', $other->id));
    }

    public function test_search_finds_an_importer_by_phone(): void
    {
        $customer = $this->company->customers()->firstOrFail();

        $this->actingAs($this->owner)
            ->get(route('owner.search', ['q' => $customer->phone]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Search')
                ->has('results.customers', 1)
                ->where('results.customers.0.id', $customer->id));
    }

    public function test_search_with_no_term_returns_an_empty_result_set(): void
    {
        $this->actingAs($this->owner)->get(route('owner.search'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Search')
                ->where('term', '')
                ->where('total', 0));
    }

    public function test_company_staff_cannot_open_the_new_platform_pages(): void
    {
        /* Not served to them, and not handed anywhere either: the console answers
           on its own address with its own sign-in page. See
           PortalStaysOnItsHostTest — the same rule that keeps the freight app on
           freight. */
        $admin = User::where('role', 'company_admin')->firstOrFail();

        foreach (['owner.staff.index', 'owner.shipments.index', 'owner.reports.index', 'owner.search', 'owner.activity.index'] as $route) {
            $this->actingAs($admin)
                ->get(route($route))
                ->assertRedirect('https://'.config('portals.owner_domain').'/login');
        }

        $this->assertGuest();
    }

    // ---------------------------------------------------------------------
    // Company editing — previously impossible after creation
    // ---------------------------------------------------------------------

    public function test_owner_can_open_the_company_edit_screen(): void
    {
        $this->actingAs($this->owner)->get(route('owner.companies.edit', $this->company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Edit')
                ->where('company.name', $this->company->name));
    }

    public function test_owner_can_correct_a_company_contact_email(): void
    {
        $this->actingAs($this->owner)->put(route('owner.companies.update', $this->company), [
            'name' => $this->company->name,
            'contact_name' => 'Kofi Corrected',
            'contact_email' => 'corrected@techengysolutions.com',
            'contact_phone' => '+233 30 255 0194',
            'plan' => 'growth',
            'staff_limit' => 25,
        ])->assertRedirect(route('owner.companies.show', $this->company));

        $this->assertSame('corrected@techengysolutions.com', $this->company->fresh()->contact_email);
        $this->assertSame('growth', $this->company->fresh()->plan);
        $this->assertSame(25, $this->company->fresh()->staff_limit);
    }

    public function test_company_update_rejects_a_name_already_used_by_another_company(): void
    {
        $other = $this->secondCompany();

        $this->actingAs($this->owner)->put(route('owner.companies.update', $this->company), [
            'name' => $other->name,
            'contact_name' => 'Anyone',
            'contact_email' => 'anyone@example.test',
            'contact_phone' => '+233 30 255 0194',
            'plan' => 'pilot',
            'staff_limit' => 10,
        ])->assertSessionHasErrors('name');

        $this->assertNotSame($other->name, $this->company->fresh()->name);
    }

    public function test_company_update_lets_a_company_keep_its_own_name(): void
    {
        // The unique-name rule must ignore the company being edited.
        $this->actingAs($this->owner)->put(route('owner.companies.update', $this->company), [
            'name' => $this->company->name,
            'contact_name' => 'Same Name',
            'contact_email' => 'same.name@techengysolutions.com',
            'contact_phone' => '+233 30 255 0194',
            'plan' => $this->company->plan,
            'staff_limit' => $this->company->staff_limit,
        ])->assertSessionHasNoErrors();
    }

    // ---------------------------------------------------------------------
    // Company page: branding, full lists, billing link
    // ---------------------------------------------------------------------

    public function test_company_page_shows_the_companys_own_logo_and_brand_colour(): void
    {
        $this->company->update(['brand_color' => '#123456', 'logo_data' => 'data:image/png;base64,AAAA']);

        $this->actingAs($this->owner)->get(route('owner.companies.show', $this->company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Show')
                ->where('company.brand_color', '#123456')
                ->where('company.logo_data', 'data:image/png;base64,AAAA'));
    }

    public function test_company_page_shows_every_staff_account_not_just_the_first_fifteen(): void
    {
        for ($i = 1; $i <= 18; $i++) {
            $this->staffFor($this->company, "bulk{$i}@test.test");
        }

        $this->company->update(['staff_limit' => 50]);

        $this->actingAs($this->owner)->get(route('owner.companies.show', $this->company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Show')
                // 18 new plus the seeded administrator, paginated 15 per page.
                ->has('staff.data', 15)
                ->where('staff.total', 19)
                ->where('staff.last_page', 2));

        $this->actingAs($this->owner)
            ->get(route('owner.companies.show', [$this->company->id, 'staff_page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Show')
                ->has('staff.data', 4)
                ->where('staff.current_page', 2));
    }

    public function test_company_page_paginates_importers(): void
    {
        // The seeder creates 20 importers; the page shows 15 at a time.
        $this->actingAs($this->owner)->get(route('owner.companies.show', $this->company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Show')
                ->has('customers.data', 15)
                ->where('customers.total', 20));
    }

    public function test_companies_list_is_paginated_so_the_twenty_first_company_is_reachable(): void
    {
        for ($i = 1; $i <= 21; $i++) {
            $this->secondCompany("Bulk Freight {$i}");
        }

        $this->actingAs($this->owner)->get(route('owner.companies.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Index')
                ->has('companies.data', 20)
                ->where('companies.total', 22)
                ->where('companies.last_page', 2));

        $this->actingAs($this->owner)->get(route('owner.companies.index', ['page' => 2]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Index')
                ->has('companies.data', 2)
                ->where('companies.current_page', 2));
    }

    public function test_companies_list_filters_by_plan(): void
    {
        $this->secondCompany('Growth Only Freight')->update(['plan' => 'growth']);

        $this->actingAs($this->owner)->get(route('owner.companies.index', ['plan' => 'growth']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Index')
                ->has('companies.data', 1)
                ->where('companies.data.0.name', 'Growth Only Freight'));
    }

    // ---------------------------------------------------------------------
    // Billing
    // ---------------------------------------------------------------------

    public function test_owner_can_set_a_subscription_for_a_company(): void
    {
        $this->actingAs($this->owner)
            ->post(route('owner.billing.subscription', $this->company), [
                'plan' => 'growth',
                'amount' => 950.00,
                'currency' => 'ghs',  // deliberately sent; must be ignored
                'billing_cycle' => 'monthly',
                'billing_start' => now()->startOfMonth()->toDateString(),
                'renews_on' => now()->addMonth()->toDateString(),
                'is_active' => true,
                'sync_plan' => true,
            ])
            ->assertRedirect();

        $subscription = CompanySubscription::where('company_id', $this->company->id)->firstOrFail();
        $this->assertSame('950.00', $subscription->amount);
        // Company billing is dollars by policy, whatever the form sent.
        $this->assertSame('USD', $subscription->currency);
        $this->assertSame('growth', $subscription->plan);
        $this->assertSame('growth', $this->company->fresh()->plan, 'sync_plan should update the company plan label');
    }

    public function test_subscription_rejects_a_renewal_date_before_the_start_date(): void
    {
        $this->actingAs($this->owner)
            ->post(route('owner.billing.subscription', $this->company), [
                'plan' => 'starter',
                'amount' => 300,
                'currency' => 'GHS',
                'billing_cycle' => 'monthly',
                'billing_start' => now()->toDateString(),
                'renews_on' => now()->subMonth()->toDateString(),
            ])
            ->assertSessionHasErrors('renews_on');

        $this->assertDatabaseMissing('company_subscriptions', ['company_id' => $this->company->id]);
    }

    public function test_subscription_is_overdue_once_the_renewal_date_passes_unpaid(): void
    {
        CompanySubscription::create([
            'company_id' => $this->company->id,
            'plan' => 'starter',
            'currency' => 'GHS',
            'amount' => 400,
            'billing_cycle' => 'monthly',
            'renews_on' => now()->subDays(5),
            'is_active' => true,
        ]);

        $this->assertSame('overdue', $this->company->fresh()->subscription->billingStatus());
    }

    public function test_subscription_becomes_paid_when_a_payment_covers_the_renewal_date(): void
    {
        CompanySubscription::create([
            'company_id' => $this->company->id,
            'plan' => 'starter',
            'currency' => 'GHS',
            'amount' => 400,
            'billing_cycle' => 'monthly',
            'renews_on' => now()->subDays(5),
            'is_active' => true,
        ]);

        $this->company->payments()->create([
            'amount' => 400,
            'currency' => 'GHS',
            'paid_on' => now()->subDays(6)->toDateString(),
            'method' => 'mobile_money',
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->toDateString(),
            'recorded_by' => $this->owner->id,
        ]);

        $this->assertSame('paid', $this->company->fresh()->subscription->billingStatus());
    }

    public function test_a_voided_payment_does_not_count_towards_the_billing_state(): void
    {
        CompanySubscription::create([
            'company_id' => $this->company->id,
            'plan' => 'starter',
            'currency' => 'GHS',
            'amount' => 400,
            'billing_cycle' => 'monthly',
            'renews_on' => now()->subDays(5),
            'is_active' => true,
        ]);

        $this->company->payments()->create([
            'amount' => 400,
            'currency' => 'GHS',
            'paid_on' => now()->subDays(6)->toDateString(),
            'method' => 'mobile_money',
            'period_end' => now()->toDateString(),
            'is_void' => true,
            'recorded_by' => $this->owner->id,
        ]);

        $this->assertSame('overdue', $this->company->fresh()->subscription->billingStatus());
    }

    public function test_owner_can_record_a_payment_and_see_it_on_the_billing_page(): void
    {
        $this->actingAs($this->owner)
            ->post(route('owner.billing.payments.store', $this->company), [
                'amount' => 850.50,
                'currency' => 'GHS',
                'paid_on' => now()->toDateString(),
                'method' => 'mobile_money',
                'reference' => 'MTN-9938123',
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
            ])
            ->assertRedirect();

        $payment = Payment::where('company_id', $this->company->id)->firstOrFail();
        $this->assertSame('850.50', $payment->amount);
        $this->assertSame('MTN-9938123', $payment->reference);
        $this->assertSame($this->owner->id, $payment->recorded_by);

        $this->actingAs($this->owner)->get(route('owner.billing.show', $this->company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Billing')
                ->has('payments.data', 1)
                ->where('summary.collected_total', 850.5)
                ->where('summary.payment_count', 1));
    }

    public function test_payment_cannot_be_dated_in_the_future(): void
    {
        $this->actingAs($this->owner)
            ->post(route('owner.billing.payments.store', $this->company), [
                'amount' => 100,
                'currency' => 'GHS',
                'paid_on' => now()->addWeek()->toDateString(),
                'method' => 'cash',
            ])
            ->assertSessionHasErrors('paid_on');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_voiding_a_payment_removes_it_from_the_collected_total_but_keeps_the_record(): void
    {
        $payment = $this->company->payments()->create([
            'amount' => 500,
            'currency' => 'GHS',
            'paid_on' => now()->toDateString(),
            'method' => 'bank_transfer',
            'recorded_by' => $this->owner->id,
        ]);

        $this->actingAs($this->owner)
            ->post(route('owner.billing.payments.toggle', $payment))
            ->assertRedirect();

        $this->assertTrue($payment->fresh()->is_void);
        $this->assertDatabaseHas('payments', ['id' => $payment->id]);

        $this->actingAs($this->owner)->get(route('owner.billing.show', $this->company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Billing')
                ->where('summary.collected_total', 0)
                ->where('summary.voided_count', 1));
    }

    public function test_revenue_report_lists_overdue_accounts_first(): void
    {
        $paid = $this->secondCompany('Paid Up Freight');
        $overdue = $this->secondCompany('Late Payer Freight');

        CompanySubscription::create([
            'company_id' => $paid->id, 'plan' => 'starter', 'currency' => 'GHS', 'amount' => 300,
            'billing_cycle' => 'monthly', 'renews_on' => now()->addDays(20), 'is_active' => true,
        ]);
        CompanySubscription::create([
            'company_id' => $overdue->id, 'plan' => 'growth', 'currency' => 'GHS', 'amount' => 900,
            'billing_cycle' => 'monthly', 'renews_on' => now()->subDays(10), 'is_active' => true,
        ]);

        $this->actingAs($this->owner)->get(route('owner.reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Reports/Index')
                ->has('revenue.companies', 2)
                ->where('revenue.companies.0.name', 'Late Payer Freight')
                ->where('revenue.companies.0.status', 'overdue')
                ->where('revenue.companies.1.status', 'due_soon')
                ->where('revenue.contracted_monthly', 1200)
                ->where('revenue.overdue_count', 1));
    }

    // ---------------------------------------------------------------------
    // Password rules and the audit trail
    // ---------------------------------------------------------------------

    public function test_password_reset_now_requires_the_same_eight_characters_as_creation(): void
    {
        $staff = $this->staffFor($this->company, 'short.reset@test.test');

        $this->actingAs($this->owner)
            ->post(route('owner.staff.reset', $staff), ['password' => 'short12'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->owner)
            ->post(route('owner.staff.reset', $staff), ['password' => 'a-properly-long-password'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('a-properly-long-password', $staff->fresh()->password));
    }

    public function test_owner_cannot_disable_a_companys_last_active_administrator(): void
    {
        $lastAdmin = User::where('company_id', $this->company->id)
            ->where('role', 'company_admin')
            ->where('is_active', true)
            ->firstOrFail();

        User::where('company_id', $this->company->id)
            ->where('role', 'company_admin')
            ->where('id', '!=', $lastAdmin->id)
            ->update(['is_active' => false]);

        $this->actingAs($this->owner)
            ->post(route('owner.staff.toggle', $lastAdmin))
            ->assertStatus(422);

        $this->assertTrue($lastAdmin->fresh()->is_active);
    }

    public function test_owner_cannot_reset_or_disable_the_platform_owner_account(): void
    {
        $this->actingAs($this->owner)
            ->post(route('owner.staff.reset', $this->owner), ['password' => 'a-properly-long-password'])
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->post(route('owner.staff.toggle', $this->owner))
            ->assertForbidden();

        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_resetting_a_password_is_recorded_in_the_activity_log(): void
    {
        $staff = $this->staffFor($this->company, 'logged.reset@test.test');

        $this->actingAs($this->owner)
            ->post(route('owner.staff.reset', $staff), ['password' => 'a-properly-long-password']);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'staff.password_reset',
            'user_id' => $this->owner->id,
            'subject_id' => $staff->id,
        ]);
    }

    public function test_previewing_a_customer_portal_is_recorded_in_the_activity_log(): void
    {
        $customer = $this->company->customers()->firstOrFail();

        $this->actingAs($this->owner)->post(route('owner.customers.preview', $customer));

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'support.previewed_customer',
            'user_id' => $this->owner->id,
            'subject_id' => $customer->id,
        ]);
    }

    public function test_activity_log_can_be_filtered_by_action(): void
    {
        $this->actingAs($this->owner)->put(route('owner.companies.update', $this->company), [
            'name' => $this->company->name,
            'contact_name' => 'Another Name',
            'contact_email' => 'audit.trail@techengysolutions.com',
            'contact_phone' => '+233 30 255 0194',
            'plan' => $this->company->plan,
            'staff_limit' => $this->company->staff_limit,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->get(route('owner.activity.index', ['action' => 'company.updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Activity/Index')
                ->has('entries.data', 1)
                ->where('entries.data.0.action', 'company.updated'));
    }

    // ---------------------------------------------------------------------
    // Platform health is measured, not asserted
    // ---------------------------------------------------------------------

    /**
     * The dashboard's health panel is a list of labelled checks. Read them by
     * label: the 20 Sep 2026 additions (SMS gateway, Paystack) sit *before*
     * WhatsApp / updates / login codes, so every hard-coded index below
     * silently re-pointed at a different check and these tests then failed for
     * the wrong reason. Labels cannot drift like that.
     */
    private function dashboardProps(): array
    {
        $response = $this->actingAs($this->owner)->get(route('owner.dashboard'));
        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('Owner/Dashboard'));

        return $response->viewData('page')['props'];
    }

    private function dashboardHealth(): array
    {
        return $this->dashboardProps()['health'];
    }

    private function healthCheck(array $health, string $label): array
    {
        $check = collect($health['checks'])->firstWhere('label', $label);
        $this->assertNotNull($check, "the owner dashboard has no '{$label}' check; it lists: "
            .collect($health['checks'])->pluck('label')->implode(', '));

        return $check;
    }

    /**
     * The paid/credentialled channels, switched on. Tests then perturb one thing
     * at a time instead of inheriting whatever the developer machine's .env held.
     * (Values are placeholders, never real credentials.)
     */
    private function configurePaidChannels(): void
    {
        $this->fakeWhatsAppCredentials();
        config(['services.sms.api_key' => 'test-key-not-a-credential']);
        config(['services.paystack.enabled' => true]);
        config(['services.paystack.secret_key' => 'sk_test_not_a_credential']);
        config(['services.paystack.live_approved' => false]);
    }

    /**
     * The seeder plants one deliberately failed notification (so the owner
     * portal's failed-row controls have something real to act on). Any test
     * that asserts "nothing is wrong" has to start from a clean board.
     */
    private function establishHealthyPlatform(): void
    {
        $this->configurePaidChannels();
        Notification::withoutGlobalScopes()->where('delivery_status', 'failed')
            ->update(['delivery_status' => 'delivered', 'delivered_at' => now()]);
    }

    public function test_dashboard_treats_in_app_updates_as_the_normal_state(): void
    {
        // The owner's decision: the app carries updates for now, WhatsApp is
        // linked later. That state is operational, not a warning.
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => true]);
        config(['services.customer_portal.preview_code' => true]);

        $health = $this->dashboardHealth();

        $this->assertSame('operational', $health['state']);
        $this->assertSame('All checks passing', $health['summary']);
        $this->assertSame('Credentials saved — complete the WhatsApp launch gates', $this->healthCheck($health, 'WhatsApp link')['detail']);
        $this->assertSame('In the app for now; WhatsApp can be linked later', $this->healthCheck($health, 'Updates channel')['detail']);
        $this->assertTrue($this->healthCheck($health, 'Login codes')['ok']);
        $this->assertTrue($this->healthCheck($health, 'SMS gateway (Arkesel)')['ok'], 'a configured gateway is the normal state');
        $this->assertFalse($this->healthCheck($health, 'SMS gateway (Arkesel)')['warning'], 'a configured gateway is not a decision for the owner');
    }

    public function test_dashboard_warns_when_codes_stay_on_screen_after_whatsapp_goes_live(): void
    {
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => false]);
        config(['services.customer_portal.preview_code' => true]);

        $health = $this->dashboardHealth();

        $this->assertSame('warning', $health['state']);
        $this->assertSame('1 check needs a decision', $health['summary']);
        $this->assertTrue($this->healthCheck($health, 'Login codes')['warning']);
        $this->assertSame('Still on screen although WhatsApp is live — switch preview off', $this->healthCheck($health, 'Login codes')['detail']);
    }

    public function test_dashboard_reports_a_stale_queue_as_needing_attention(): void
    {
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => false]);
        config(['services.customer_portal.preview_code' => false]);

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'available_at' => now()->subHour()->timestamp,
            'created_at' => now()->subHour()->timestamp,
        ]);

        $health = $this->dashboardHealth();

        $this->assertSame('attention', $health['state']);
        $this->assertSame('1 check needs attention', $health['summary']);
        $this->assertFalse($this->healthCheck($health, 'Notification queue')['ok']);
    }

    public function test_dashboard_reports_a_healthy_platform_when_nothing_is_wrong(): void
    {
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => false]);
        config(['services.customer_portal.preview_code' => false]);

        $health = $this->dashboardHealth();

        $this->assertSame('operational', $health['state']);
        $this->assertSame('All checks passing', $health['summary']);
        $this->assertTrue(
            collect($health['checks'])->every(fn (array $check) => $check['ok'] && ! $check['warning']),
            'not green: '.collect($health['checks'])
                ->reject(fn (array $check) => $check['ok'] && ! $check['warning'])->pluck('label')->implode(', '),
        );
    }

    public function test_dashboard_flags_recent_failed_notifications_as_a_decision(): void
    {
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => false]);
        config(['services.customer_portal.preview_code' => false]);

        $id = Notification::withoutGlobalScopes()->value('id');
        DB::table('notifications')->where('id', $id)
            ->update(['delivery_status' => 'failed', 'created_at' => now()->subHour()]);

        $props = $this->dashboardProps();
        $health = $props['health'];

        $this->assertSame('warning', $health['state'], 'a failure inside the window is a decision for the owner');
        $this->assertSame('1 check needs a decision', $health['summary']);
        $this->assertFalse($this->healthCheck($health, 'Failed notifications')['ok']);
        $this->assertSame(
            '1 failed in the last 24 hours — retry in Notifications log',
            $this->healthCheck($health, 'Failed notifications')['detail'],
        );
        $this->assertSame(1, $props['metrics']['failed_notifications'], 'the tile judges the same window as the panel');
    }

    public function test_dashboard_ignores_failures_older_than_the_notification_window(): void
    {
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => false]);
        config(['services.customer_portal.preview_code' => false]);

        $id = Notification::withoutGlobalScopes()->value('id');
        DB::table('notifications')->where('id', $id)
            ->update(['delivery_status' => 'failed', 'created_at' => now()->subHours(30)]);

        $props = $this->dashboardProps();
        $health = $props['health'];

        // The regression this guards: counting every failure ever made the
        // panel read "needs a decision" for ever, long after the incident.
        $this->assertSame('operational', $health['state']);
        $this->assertTrue($this->healthCheck($health, 'Failed notifications')['ok']);
        $this->assertSame('None in the last 24 hours', $this->healthCheck($health, 'Failed notifications')['detail']);
        $this->assertSame(0, $props['metrics']['failed_notifications'], 'the tile must not contradict the panel');
        $this->assertSame(
            1,
            Notification::withoutGlobalScopes()->where('delivery_status', 'failed')->count(),
            'the stale row is still in the log, ready to retry',
        );
    }

    public function test_dashboard_and_monitor_judge_delivery_over_the_same_window(): void
    {
        $this->establishHealthyPlatform();
        config(['services.notifications.simulate' => false]);
        config(['services.customer_portal.preview_code' => false]);

        $id = Notification::withoutGlobalScopes()->value('id');
        DB::table('notifications')->where('id', $id)
            ->update(['delivery_status' => 'failed', 'created_at' => now()->subHours(30)]);

        $panel = $this->dashboardHealth();
        $run = app(\App\Services\SystemMonitor::class)->run(false);

        $panelCheck = $this->healthCheck($panel, 'Failed notifications');
        $monitorCheck = collect($run->checks)->firstWhere('label', 'Notification delivery (24h)');

        $this->assertNotNull($monitorCheck);
        $this->assertTrue($panelCheck['ok'], 'the panel ignores the stale failure');
        $this->assertTrue($monitorCheck['ok'], 'so must the monitoring run — one window, two readers');
        $this->assertStringContainsString('none failed', (string) $monitorCheck['detail']);
    }
}
