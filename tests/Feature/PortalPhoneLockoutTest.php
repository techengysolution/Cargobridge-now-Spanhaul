<?php

namespace Tests\Feature;

use App\Models\Customer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Guesses are counted per phone number. A fresh session (a dropped cookie)
 * must not reset the count, and the locked number must refuse even the right PIN.
 */
class PortalPhoneLockoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_number_is_locked_after_repeated_wrong_pins_even_from_fresh_sessions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = Customer::whereNotNull('phone')->firstOrFail();
        $customer->forceFill(['pin_hash' => Hash::make('4821')])->save();

        for ($guess = 0; $guess < 10; $guess++) {
            // A brand-new session AND a new address each time: the session counter
            // starts at zero and the per-IP route limit never fills.
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.($guess + 1)])
                ->withSession(['otp_phone' => $customer->phone, 'pin_attempts' => 0])
                ->post(route('customer.login-pin'), ['pin' => '0000'])
                ->assertSessionHasErrors(['pin' => 'That PIN is not right.']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->withSession(['otp_phone' => $customer->phone, 'pin_attempts' => 0])
            ->post(route('customer.login-pin'), ['pin' => '4821'])
            ->assertSessionHasErrors('pin');

        $this->assertStringContainsString(
            'Too many attempts for this number',
            session('errors')->first('pin') ?? ''
        );
        $this->assertNull(session('customer_phone_digits'), 'the locked number is not signed in');
    }
}
