<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SignsUpImporters;
use Tests\TestCase;

/**
 * An importer's account must not be openable by someone who merely knows
 * the phone number, and a returning importer must not sign in on every
 * visit. One phone number may serve the same person at several companies.
 */
class CustomerProtectionTest extends TestCase
{
    use RefreshDatabase, SignsUpImporters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** Issue a fresh 24-hour invite for a company (per-share link contract). */
    private function inviteFor(Company $company): CustomerInvite
    {
        return CustomerInvite::issue($company);
    }

    private function joinAs(string $name, string $phone, Company $company, string $pin = '4821'): void
    {
        $this->signUpThroughInvite($this->inviteFor($company), [
            'name' => $name, 'location' => 'Accra', 'phone' => $phone, 'pin' => $pin, 'pin_confirmation' => $pin,
        ])->assertSessionHasNoErrors();
    }

    public function test_joining_requires_choosing_a_pin(): void
    {
        $company = Company::firstOrFail();

        $this->post(route('customer.join.store', $this->inviteFor($company)), [
            'name' => 'No Pin Person', 'location' => 'Accra', 'phone' => '+233 24 000 7001',
        ])->assertSessionHasErrors('pin');
    }

    public function test_joining_requires_a_city_or_location(): void
    {
        $company = Company::firstOrFail();

        $this->post(route('customer.join.store', $this->inviteFor($company)), [
            'name' => 'No Location Person', 'phone' => '+233 24 000 7010',
            'pin' => '4821', 'pin_confirmation' => '4821',
        ])->assertSessionHasErrors('location');

        $this->assertDatabaseMissing('customers', ['phone' => '+233 24 000 7010']);
    }

    public function test_someone_who_only_knows_the_number_cannot_open_the_account(): void
    {
        config(['services.notifications.simulate' => true]);
        $company = Company::firstOrFail();
        $this->joinAs('Ama Protected', '+233 24 000 7002', $company);

        // Asking for a code issues nothing once a PIN exists...
        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7002']);
        $this->assertNull(session('otp_preview'), 'No on-screen code for a PIN-protected account.');

        // ...and a wrong PIN gets nowhere.
        $this->post(route('customer.login-pin'), ['pin' => '9999'])->assertSessionHasErrors('pin');
        $this->get(route('customer.dashboard'))->assertRedirect(route('customer.login'));
    }

    public function test_the_right_pin_signs_the_importer_in(): void
    {
        $company = Company::firstOrFail();
        $this->joinAs('Ama Protected', '+233 24 000 7003', $company);

        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7003']);
        $this->post(route('customer.login-pin'), ['pin' => '4821'])
            ->assertRedirect(route('customer.dashboard'));

        $this->get(route('customer.dashboard'))->assertOk();
    }

    public function test_five_wrong_pins_lock_the_attempt_out(): void
    {
        $company = Company::firstOrFail();
        $this->joinAs('Ama Protected', '+233 24 000 7004', $company);
        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7004']);

        foreach (range(1, 5) as $i) {
            $this->post(route('customer.login-pin'), ['pin' => '0000']);
        }

        // Even the right PIN is refused until a fresh code request.
        $this->post(route('customer.login-pin'), ['pin' => '4821'])->assertSessionHasErrors('pin');
    }

    public function test_a_staff_added_importer_sets_a_pin_on_first_sign_in(): void
    {
        config(['services.notifications.simulate' => true]);
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::firstOrFail();

        $customer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-7001', 'name' => 'Kofi Added',
            'phone' => '+233 24 000 7005', 'communication_consent' => true,
            'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        // First sign-in uses the on-screen code (bootstrap), then demands a PIN.
        $this->post(route('customer.request-code'), ['phone' => $customer->phone]);
        $code = (string) session('otp_preview');
        $this->assertNotSame('', $code);

        $this->post(route('customer.confirm-code'), ['code' => $code])
            ->assertRedirect(route('customer.set-pin'));

        // The dashboard waits until the PIN exists.
        $this->get(route('customer.dashboard'))->assertRedirect(route('customer.set-pin'));

        $this->post(route('customer.set-pin.store'), ['pin' => '7714', 'pin_confirmation' => '7714'])
            ->assertRedirect(route('customer.dashboard'));

        $this->get(route('customer.dashboard'))->assertOk();
        $this->assertTrue(Hash::check('7714', $customer->fresh()->pin_hash));
    }

    public function test_the_shipping_company_can_set_a_new_pin_for_a_forgotten_one(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::firstOrFail();
        $this->joinAs('Ama Forgetful', '+233 24 000 7006', $company);
        $customer = Customer::where('phone', 'like', '%7006%')->firstOrFail();

        $this->actingAs($admin)->post(route('customers.pin.reset', $customer), ['pin' => '1234'])
            ->assertSessionHasNoErrors();

        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7006']);
        $this->post(route('customer.login-pin'), ['pin' => '4821'])->assertSessionHasErrors('pin');
        $this->post(route('customer.login-pin'), ['pin' => '1234'])->assertRedirect(route('customer.dashboard'));
    }

    public function test_a_returning_importer_is_not_asked_to_sign_in_again(): void
    {
        $company = Company::firstOrFail();
        $this->joinAs('Ama Returning', '+233 24 000 7007', $company);
        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7007']);
        $response = $this->post(route('customer.login-pin'), ['pin' => '4821']);

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'importer_remember');
        $this->assertNotNull($cookie, 'The remember cookie is set at login.');

        // A brand-new visit on the same device: session gone, cookie present.
        $this->flushSession();
        $this->withCookie('importer_remember', $cookie->getValue())
            ->get(route('customer.dashboard'))
            ->assertOk();
    }

    public function test_one_phone_number_serves_the_same_person_at_two_companies(): void
    {
        $first = Company::firstOrFail();
        $second = Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-carrier',
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 2222',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $this->joinAs('Ama Both', '+233 24 000 7008', $first);

        // The same person at a second company: their existing PIN links it, so
        // there is no new account and no new code — that is the flow tested here.
        $this->post(route('customer.join.store', $this->inviteFor($second)), [
            'location' => 'Tema', 'phone' => '+233 24 000 7008', 'pin' => '4821',
        ])->assertRedirect(route('customer.dashboard'));

        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7008']);
        $this->post(route('customer.login-pin'), ['pin' => '4821']);

        $this->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->has('companies', 2));
    }
}
