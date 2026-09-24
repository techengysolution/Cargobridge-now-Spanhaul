<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Support\GhanaPhone;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SignsUpImporters;
use Tests\TestCase;

/**
 * The importer sign-in loop must survive whichever shape of their number the
 * importer types.
 *
 * Reported on 23 September 2026: an importer joined through an invite link and
 * then never received a sign-in code. The account had been stored as
 * "+233 …" while the sign-in screen was given "0…": the number was not found,
 * so no code was issued and no SMS was attempted — silently.
 */
class CustomerPhoneFormatTest extends TestCase
{
    use RefreshDatabase, SignsUpImporters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function join(string $phone, string $name = 'New Importer')
    {
        $company = \App\Models\Company::firstOrFail();

        return $this->signUpThroughInvite(CustomerInvite::issue($company), $this->detailsFor($phone, $name));
    }

    /** The dots on the details form, for a test that expects it to be refused. */
    private function detailsFor(string $phone, string $name = 'New Importer'): array
    {
        return [
            'name' => $name,
            'location' => 'Accra',
            'phone' => $phone,
            'pin' => '4821',
            'pin_confirmation' => '4821',
        ];
    }

    public function test_joining_stores_one_canonical_number(): void
    {
        $this->join('+233 24 000 8001')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customers', ['name' => 'New Importer', 'phone' => '233240008001']);
    }

    public function test_joining_with_a_number_that_could_never_receive_an_sms_is_refused_with_a_reason(): void
    {
        // Refused while the form is still on screen — before any code is sent,
        // because there is no number a code could ever reach.
        $company = \App\Models\Company::firstOrFail();

        $this->post(route('customer.join.store', CustomerInvite::issue($company)), $this->detailsFor('+233 24 000 800'))
            ->assertSessionHasErrors('phone');

        $this->assertDatabaseMissing('customers', ['name' => 'New Importer']);
    }

    public function test_a_number_stored_internationally_is_found_when_typed_locally(): void
    {
        $customer = Customer::firstOrFail();
        $customer->update(['phone' => '+233 24 000 8003', 'whatsapp_number' => null, 'pin_hash' => null]);

        $this->post(route('customer.request-code'), ['phone' => '024 000 8003'])
            ->assertRedirect(route('customer.verify'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customer_access_codes', ['customer_id' => $customer->id, 'used_at' => null]);
    }

    public function test_a_number_stored_locally_is_found_when_typed_internationally(): void
    {
        $customer = Customer::firstOrFail();
        $customer->update(['phone' => '0240008004', 'whatsapp_number' => null, 'pin_hash' => null]);

        $this->post(route('customer.request-code'), ['phone' => '+233 24 000 8004'])
            ->assertRedirect(route('customer.verify'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customer_access_codes', ['customer_id' => $customer->id, 'used_at' => null]);
    }

    public function test_the_code_is_bound_to_the_canonical_number_so_the_next_step_still_matches(): void
    {
        $customer = Customer::firstOrFail();
        $customer->update(['phone' => '+233 24 000 8005', 'whatsapp_number' => null, 'pin_hash' => null]);

        $this->post(route('customer.request-code'), ['phone' => '0240008005']);

        $this->assertDatabaseHas('customer_access_codes', [
            'customer_id' => $customer->id,
            'phone' => GhanaPhone::canonical('+233 24 000 8005'),
        ]);
    }
}
