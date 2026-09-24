<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\Notification;
use App\Models\User;
use App\Support\GhanaPhone;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\SignsUpImporters;
use Tests\TestCase;

/**
 * Signing up proves the phone number before the account exists.
 *
 * The invite link is shared by a shipping company with its own importers, so the
 * person filling it in is a stranger to the platform who has never signed in
 * before. The number they type is the whole identity on every later visit: it is
 * what a code is sent to and what their shipments hang off. A digit typed
 * wrongly used to become an account that could never be signed in to — the
 * importer waiting on a text that never came, and the company unable to explain
 * it. So the details now only send a code; the account is written when the code
 * comes back.
 *
 * The code is hashed at rest, so these tests read it the way a person on a
 * server without SMS does: on the screen, via the preview the join page shows.
 */
class ImporterSignupCodeTest extends TestCase
{
    use RefreshDatabase, SignsUpImporters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function company(): Company
    {
        return Company::firstOrFail();
    }

    private function details(string $phone = '+233 24 000 9001'): array
    {
        return [
            'name' => 'Kojo New Importer',
            'location' => 'Tema',
            'phone' => $phone,
            'pin' => '4821',
            'pin_confirmation' => '4821',
        ];
    }

    // --------------------------------------------------- nothing is stored yet

    public function test_the_details_form_texts_a_code_and_stores_nothing_yet(): void
    {
        $company = $this->company();
        $invite = CustomerInvite::issue($company);

        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-signup'], 200)]);
        config([
            'services.notifications.simulate' => false,
            'services.sms.api_key' => 'test-arkesel-key',
        ]);

        $before = Customer::withoutGlobalScopes()->count();

        $this->post(route('customer.join.store', $invite), $this->details())
            ->assertRedirect(route('customer.join.verify', $invite->token));

        $this->assertSame(0, Customer::withoutGlobalScopes()->where('phone', GhanaPhone::canonical('+233 24 000 9001'))->count(),
            'no account is written until the code comes back');
        $this->assertSame($before, Customer::withoutGlobalScopes()->count(),
            'and nobody else was disturbed either');

        $notification = Notification::withoutGlobalScopes()->where('event_type', 'customer_login_code')->latest('id')->firstOrFail();
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('233240009001', $notification->recipient, 'the text goes to the number as stored');
        $this->assertSame('sent', $notification->fresh()->delivery_status);
        $this->assertStringContainsString($company->name, $notification->rendered_message,
            'the importer recognises the company that invited them, not the platform');
        $this->assertMatchesRegularExpression('/\b\d{6}\b/', $notification->rendered_message);
    }

    public function test_the_verification_screen_names_the_company_and_the_number(): void
    {
        $company = $this->company();
        $invite = CustomerInvite::issue($company);

        $this->post(route('customer.join.store', $invite), $this->details());

        $this->get(route('customer.join.verify', $invite->token))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Customer/Auth/JoinVerify')
                ->where('company.name', $company->name)
                ->where('phone', GhanaPhone::display('233240009001')));
    }

    public function test_opening_the_code_screen_without_filling_the_form_sends_nobody_back_into_the_flow(): void
    {
        $invite = CustomerInvite::issue($this->company());

        $this->get(route('customer.join.verify', $invite->token))
            ->assertRedirect(route('customer.join', $invite->token));
    }

    // ---------------------------------------------------- the code makes it real

    public function test_the_right_code_creates_the_account_with_the_chosen_pin(): void
    {
        $company = $this->company();
        $invite = CustomerInvite::issue($company);

        $this->signUpThroughInvite($invite, $this->details());

        $customer = Customer::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('phone', '233240009001')
            ->firstOrFail();

        $this->assertSame('Kojo New Importer', $customer->name);
        $this->assertSame('Tema', $customer->location);
        $this->assertTrue((bool) $customer->communication_consent);
        $this->assertTrue(app('hash')->check('4821', $customer->pin_hash), 'the PIN they chose is the one stored');
        $this->assertSame(1, $invite->fresh()->uses_count, 'the invite records that it was used');

        // The code that proved the number now belongs to a real person.
        $this->assertSame(0, Notification::withoutGlobalScopes()->whereNull('customer_id')->count());
    }

    public function test_a_wrong_code_creates_no_account_and_can_be_retried(): void
    {
        $company = $this->company();
        $invite = CustomerInvite::issue($company);
        config(['services.customer_portal.preview_code' => true]);

        $this->post(route('customer.join.store', $invite), $this->details());
        $code = (string) session('otp_preview');

        $this->post(route('customer.join.verify.store', $invite), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertSame(0, Customer::withoutGlobalScopes()->where('phone', '233240009001')->count());

        // The real code is still good: a wrong guess costs nothing but the guess.
        $this->post(route('customer.join.verify.store', $invite), ['code' => $code])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Customer::withoutGlobalScopes()->where('phone', '233240009001')->count());
    }

    public function test_a_code_issued_for_one_invite_cannot_finish_a_different_invite(): void
    {
        $company = $this->company();
        $mine = CustomerInvite::issue($company);
        $somebodyElse = CustomerInvite::issue($company);
        config(['services.customer_portal.preview_code' => true]);

        $this->post(route('customer.join.store', $mine), $this->details());
        $code = (string) session('otp_preview');

        // Another tab on a different invite link, with no details filled in.
        $this->post(route('customer.join.verify.store', $somebodyElse), ['code' => $code])
            ->assertRedirect(route('customer.join', $somebodyElse->token));

        $this->assertSame(0, Customer::withoutGlobalScopes()->where('phone', '233240009001')->count());
    }

    public function test_a_number_that_cannot_receive_texts_is_refused_before_any_code(): void
    {
        $invite = CustomerInvite::issue($this->company());

        $this->post(route('customer.join.store', $invite), $this->details('0200000'))
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, Notification::withoutGlobalScopes()->where('event_type', 'customer_login_code')->count());
    }

    // --------------------------------------------------------------- resending

    public function test_a_new_code_can_be_sent_and_the_old_one_stops_working(): void
    {
        $company = $this->company();
        $invite = CustomerInvite::issue($company);
        config(['services.customer_portal.preview_code' => true]);

        $this->post(route('customer.join.store', $invite), $this->details());
        $first = (string) session('otp_preview');

        $this->post(route('customer.join.resend', $invite))->assertSessionHasNoErrors();
        $second = (string) session('otp_preview');

        $this->assertNotSame($first, $second, 'resending issues a new code');

        $this->post(route('customer.join.verify.store', $invite), ['code' => $first])
            ->assertSessionHasErrors('code');

        $this->post(route('customer.join.verify.store', $invite), ['code' => $second])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Customer::withoutGlobalScopes()->where('phone', '233240009001')->count());
    }

    // ------------------------------------------------- what must not change

    public function test_a_signup_code_is_never_counted_against_the_company_sms_allowance(): void
    {
        $company = $this->company();
        $invite = CustomerInvite::issue($company);

        // A company whose free pilot messages are used up is switched to app-only
        // for business updates. Somebody creating an account must still get their
        // code — being unable to sign up because a company ran out of texts is
        // not a state this platform can be in.
        $admin = User::where('company_id', $company->id)->firstOrFail();
        Notification::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'customer_id' => Customer::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail()->id,
            'event_type' => 'warehouse_receipt',
            'channel' => 'sms',
            'recipient' => '233240000999',
            'rendered_message' => 'filler',
            'idempotency_key' => 'pilot-filler-'.uniqid(),
            'delivery_status' => 'sent',
            'sent_at' => now(),
        ]);
        $company->update(['activated_at' => now()->subDays(90)]);

        $this->assertFalse(app(\App\Services\SmsMessagingGate::class)->allowed($company->fresh()),
            'this company is beyond its free window');

        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-cap'], 200)]);
        config([
            'services.notifications.simulate' => false,
            'services.sms.api_key' => 'test-arkesel-key',
        ]);

        $this->post(route('customer.join.store', $invite), $this->details());

        $code = Notification::withoutGlobalScopes()->where('event_type', 'customer_login_code')->latest('id')->firstOrFail();
        $this->assertSame('sms', $code->channel, 'the sign-up code goes by SMS regardless of the pilot cap');
        $this->assertSame('sent', $code->fresh()->delivery_status);

        unset($admin);
    }

    public function test_an_existing_importer_linking_a_second_company_still_just_confirms_their_pin(): void
    {
        $company = $this->company();
        $second = Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-carrier',
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 2222',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $this->signUpThroughInvite(CustomerInvite::issue($company), $this->details('+233 24 000 9002'));

        // Same person, second company's invite, existing PIN: no new account, no
        // new code — they are linked and dropped into the app, as before.
        $this->post(route('customer.join.store', CustomerInvite::issue($second)), [
            'location' => 'Kumasi', 'phone' => '+233 24 000 9002', 'pin' => '4821',
        ])->assertRedirect(route('customer.dashboard'));

        $this->assertSame(1, Customer::withoutGlobalScopes()
            ->where('company_id', $second->id)->where('phone', '233240009002')->count());
    }
}
