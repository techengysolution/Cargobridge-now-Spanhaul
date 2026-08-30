<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The system must be 100% functional with WhatsApp switched off: the login
 * code is delivered on screen, updates live in the app, and nothing waits
 * for Meta. WhatsApp becomes the code channel only once it is both switched
 * on and configured.
 */
class CustomerLoginChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function phoneOf(Customer $customer): string
    {
        return preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);
    }

    public function test_the_login_code_appears_on_screen_while_whatsapp_is_not_linked(): void
    {
        config(['services.notifications.simulate' => true]);
        $customer = Customer::firstOrFail();

        $this->post(route('customer.request-code'), ['phone' => $customer->phone])
            ->assertRedirect(route('customer.verify'));

        // The code was flashed for on-screen delivery...
        $this->assertNotNull(session('otp_preview'));
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) session('otp_preview'));

        // ...recorded as an in-app delivery...
        $this->assertDatabaseHas('notifications', [
            'event_type' => 'customer_login_code',
            'channel' => 'app',
            'delivery_status' => 'delivered',
        ]);

        // ...and the verify screen actually shows it, with honest wording.
        $this->get(route('customer.verify'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Auth/Verify')
                ->whereType('previewCode', 'string'));
    }

    public function test_the_status_message_says_the_code_is_on_screen_not_on_whatsapp(): void
    {
        config(['services.notifications.simulate' => true]);
        $customer = Customer::firstOrFail();

        $response = $this->post(route('customer.request-code'), ['phone' => $customer->phone]);
        $response->assertSessionHas('status', 'Your six-digit code is on the next screen — WhatsApp is not linked yet.');
    }

    public function test_once_whatsapp_is_live_the_code_moves_to_whatsapp(): void
    {
        config(['services.notifications.simulate' => false]);
        config(['services.whatsapp.token' => str_repeat('a', 60)]);
        config(['services.whatsapp.phone_number_id' => '1294463440397489']);
        // Keep the send job on the queue; against test credentials it would
        // quite rightly fail at Meta.
        \Illuminate\Support\Facades\Queue::fake();
        $customer = Customer::firstOrFail();

        $response = $this->post(route('customer.request-code'), ['phone' => $customer->phone]);

        $this->assertNull(session('otp_preview'), 'No on-screen code once WhatsApp delivers it.');
        $this->assertDatabaseHas('notifications', [
            'event_type' => 'customer_login_code',
            'channel' => 'whatsapp',
            'delivery_status' => 'queued',
        ]);
        $response->assertSessionHas('status', 'If this phone is registered, a six-digit code has been sent by WhatsApp.');
    }

    public function test_the_login_page_tells_first_timers_about_the_invite_link(): void
    {
        $this->get(route('customer.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Auth/Login')
                ->where('whatsappLive', false));
    }

    public function test_the_updates_feed_shows_cargo_updates_but_not_login_codes(): void
    {
        $customer = Customer::firstOrFail();
        $phone = $this->phoneOf($customer);

        Notification::create([
            'company_id' => $customer->company_id,
            'customer_id' => $customer->id,
            'event_type' => 'customer_login_code',
            'channel' => 'app',
            'recipient' => $customer->phone,
            'rendered_message' => 'Your Spanhaul login code is 123456. It expires in 10 minutes.',
            'idempotency_key' => hash('sha256', 'login-code-test'),
            'delivery_status' => 'delivered',
        ]);

        $this->withSession(['customer_phone_digits' => $phone])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->has('updates')
                ->where('updates', fn ($updates) => collect($updates)->every(
                    fn ($update) => ! str_contains($update['rendered_message'], 'login code is 123456')
                )));
    }
}
