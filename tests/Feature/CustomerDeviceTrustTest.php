<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CustomerInvite;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\SignsUpImporters;
use Tests\TestCase;

/**
 * A device that has already proved ownership signs in with just a PIN; a
 * brand-new device must confirm with a one-time code first. The code is sent
 * to the account's registered number.
 */
class CustomerDeviceTrustTest extends TestCase
{
    use RefreshDatabase, SignsUpImporters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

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

    /** Force a live SMS channel so the new-device code is issued over SMS. */
    private function enableLiveSms(): void
    {
        config(['services.notifications.simulate' => false]);
        config(['services.sms.api_key' => 'test-arkesel-key']);
        Queue::fake();
    }

    public function test_a_brand_new_device_gets_an_sms_code_and_pin_alone_is_blocked(): void
    {
        $this->enableLiveSms();
        $company = Company::firstOrFail();
        $this->joinAs('Ama New Device', '+233 24 000 7101', $company);

        // A new device (no remember cookie): a code is issued, over SMS...
        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7101'])
            ->assertRedirect(route('customer.verify'));

        $this->assertTrue((bool) session('otp_issued'), 'A code is issued for a brand-new device.');
        $this->assertDatabaseHas('notifications', [
            'event_type' => 'customer_login_code',
            'channel' => 'sms',
            'delivery_status' => 'queued',
        ]);

        // ...and a PIN alone cannot open the account on that unknown device.
        $this->post(route('customer.login-pin'), ['pin' => '4821'])
            ->assertSessionHasErrors('pin');
    }

    public function test_a_trusted_device_can_sign_in_with_a_pin_without_another_sms(): void
    {
        $company = Company::firstOrFail();
        $this->joinAs('Ama Trusted', '+233 24 000 7102', $company);

        // Establish the trusted-device cookie via a normal PIN sign-in (no live
        // channel in the default simulation mode, so the PIN path is open).
        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 7102']);
        $login = $this->post(route('customer.login-pin'), ['pin' => '4821']);
        $cookie = collect($login->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'importer_remember');
        $this->assertNotNull($cookie);

        // Now the SMS channel is live; the SAME device must NOT be asked again.
        $this->enableLiveSms();
        $this->flushSession();
        $this->withCookie('importer_remember', $cookie->getValue())
            ->post(route('customer.request-code'), ['phone' => '+233 24 000 7102'])
            ->assertRedirect(route('customer.verify'));

        $this->assertFalse((bool) session('otp_issued'), 'A trusted device is not asked for a code again.');
        $this->assertDatabaseMissing('notifications', ['event_type' => 'customer_login_code', 'channel' => 'sms']);
    }
}
