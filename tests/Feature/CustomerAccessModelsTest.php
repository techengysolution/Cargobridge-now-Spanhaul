<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\Package;
use App\Support\GhanaPhone;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SignsUpImporters;
use Tests\TestCase;

/**
 * The owner's request: a special ID per company that also signs you in,
 * invite links that drop existing importers straight into the app, and a
 * recent-companies switcher so nobody logs out and back in.
 */
class CustomerAccessModelsTest extends TestCase
{
    use RefreshDatabase, SignsUpImporters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function secondCompany(): Company
    {
        return Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-carrier',
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 2222',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    /** A per-share 24-hour invite for a company (join routes are token-based). */
    private function inviteFor(Company $company): CustomerInvite
    {
        return CustomerInvite::issue($company);
    }

    private function joinAs(string $name, string $phone, Company $company): Customer
    {
        $this->signUpThroughInvite($this->inviteFor($company), [
            'name' => $name, 'location' => 'Accra', 'phone' => $phone, 'pin' => '4821', 'pin_confirmation' => '4821',
        ])->assertSessionHasNoErrors();

        return Customer::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('phone', GhanaPhone::canonical($phone))->firstOrFail();
    }

    public function test_the_special_id_a_company_gave_works_for_sign_in(): void
    {
        $company = Company::firstOrFail();
        $customer = $this->joinAs('Ama Mark', '+233 24 000 8001', $company);

        // The special ID is the shipping mark the company registered for her.
        $this->assertNotNull($customer->shipping_mark);

        $this->post(route('customer.request-code'), ['phone' => $customer->shipping_mark])
            ->assertRedirect(route('customer.verify'));

        $this->post(route('customer.login-pin'), ['pin' => '4821'])
            ->assertRedirect(route('customer.dashboard'));

        $this->get(route('customer.dashboard'))->assertOk();
    }

    public function test_an_invite_link_drops_an_existing_importer_straight_into_the_app(): void
    {
        $first = Company::firstOrFail();
        $second = $this->secondCompany();
        $this->joinAs('Ama Linked', '+233 24 000 8002', $first);

        // She opens the second company's invite link while already "having the app".
        $this->post(route('customer.join.store', $this->inviteFor($second)), [
            'location' => 'Tema', 'phone' => '+233 24 000 8002', 'pin' => '4821',
        ])->assertRedirect(route('customer.dashboard'));

        $this->assertSame(
            $second->id,
            Customer::withoutGlobalScopes()
                ->where('company_id', $second->id)
                ->where('phone', GhanaPhone::canonical('+233 24 000 8002'))
                ->firstOrFail()->company_id
        );
        $this->assertSame('Accra', Customer::withoutGlobalScopes()
            ->where('company_id', $second->id)
            ->where('phone', GhanaPhone::canonical('+233 24 000 8002'))
            ->firstOrFail()->location);

        // And she is signed in, straight into the portal.
        $this->get(route('customer.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('companies', 2));
    }

    public function test_an_invite_link_with_a_wrong_pin_links_nothing(): void
    {
        $first = Company::firstOrFail();
        $second = $this->secondCompany();
        $this->joinAs('Ama Safe', '+233 24 000 8003', $first);

        $this->post(route('customer.join.store', $this->inviteFor($second)), [
            'location' => 'Tema', 'phone' => '+233 24 000 8003', 'pin' => '0000',
        ])->assertSessionHasErrors('pin');

        $this->assertDatabaseMissing('customers', ['company_id' => $second->id, 'phone' => '+233 24 000 8003']);
    }

    public function test_a_legacy_account_without_a_pin_cannot_be_claimed_through_another_invite(): void
    {
        $first = Company::firstOrFail();
        $second = $this->secondCompany();
        Customer::withoutGlobalScopes()->create([
            'company_id' => $first->id, 'customer_code' => 'C-8099',
            'name' => 'Legacy Importer', 'location' => 'Accra', 'phone' => '+233 24 000 8099',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $this->post(route('customer.join.store', $this->inviteFor($second)), [
            'name' => 'Attacker Name', 'location' => 'Tema', 'phone' => '+233 24 000 8099',
            'pin' => '4821', 'pin_confirmation' => '4821',
        ])->assertSessionHasErrors('phone');

        $this->assertDatabaseMissing('customers', ['company_id' => $second->id, 'phone' => '+233 24 000 8099']);
    }

    public function test_the_switcher_shows_one_company_at_a_time_without_relogging(): void
    {
        $first = Company::firstOrFail();
        $second = $this->secondCompany();
        $a = $this->joinAs('Ama Both', '+233 24 000 8004', $first);
        $b = Customer::withoutGlobalScopes()->create([
            'company_id' => $second->id, 'customer_code' => 'C-8004', 'name' => 'Ama Both',
            'phone' => '+233 24 000 8004', 'communication_consent' => true,
            'consent_recorded_at' => now(), 'is_active' => true,
            'pin_hash' => $a->pin_hash,
        ]);

        Package::create([
            'company_id' => $first->id, 'customer_id' => $a->id, 'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'FOCUS-1', 'courier_tracking_number' => 'FOCUS-TRK-1',
            'current_status' => 'package_expected',
        ]);
        Package::create([
            'company_id' => $second->id, 'customer_id' => $b->id, 'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'FOCUS-2', 'courier_tracking_number' => 'FOCUS-TRK-2',
            'current_status' => 'package_expected',
        ]);

        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 8004']);
        $this->post(route('customer.login-pin'), ['pin' => '4821']);

        // Without focus: everything.
        $this->get(route('customer.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('focus', null)
                ->has('packages', 2));

        // Focus the second company: only its package, no re-login.
        $this->post(route('customer.focus'), ['company_id' => $second->id])->assertRedirect();
        $this->get(route('customer.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('focus', $second->id)
                ->has('packages', 1)
                ->where('packages.0.internal_package_id', 'FOCUS-2')
                ->where('recent.0', $second->id));

        // Back to all.
        $this->post(route('customer.focus'), ['company_id' => ''])->assertRedirect();
        $this->get(route('customer.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('packages', 2));
    }

    public function test_the_switcher_cannot_focus_a_company_the_phone_is_not_linked_to(): void
    {
        $first = Company::firstOrFail();
        $other = $this->secondCompany();
        $this->joinAs('Ama One', '+233 24 000 8005', $first);

        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 8005']);
        $this->post(route('customer.login-pin'), ['pin' => '4821']);

        $this->post(route('customer.focus'), ['company_id' => $other->id])->assertForbidden();
    }
}
