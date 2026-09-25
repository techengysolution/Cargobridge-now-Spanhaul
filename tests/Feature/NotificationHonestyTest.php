<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendNotificationJob;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * What the importer is told, and what they are told about.
 *
 * Three defects found on a real phone on 25 September 2026:
 *
 *  1. One event arrived as two identical updates, because each channel is its
 *     own row and the portal showed one line per row.
 *  2. A verification the owner believed he had made was never recorded — the
 *     save had failed, and the screen looked exactly the same either way.
 *  3. A queued SMS was silently cancelled when the importer opened their
 *     portal first: the read was recorded as a delivery status, and the job
 *     then refused to send it. Two of three package texts on production were
 *     dropped this way, recorded as "read" without ever being sent.
 */
class NotificationHonestyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        // A real gateway is never called: Http is faked. The key only has to be
        // present, exactly as SmsNotificationTest arranges.
        config([
            'services.sms.provider' => 'arkesel',
            'services.sms.api_key' => 'test-arkesel-key',
            'services.sms.sender_id' => 'TECHENGY',
        ]);
    }

    private function staff(string $role = 'china_warehouse', ?Company $company = null): User
    {
        $company ??= Company::firstOrFail();

        return User::create([
            'company_id' => $company->id,
            'name' => 'Staff '.$role,
            'email' => 'staff.'.$role.'.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function importer(Company $company, string $name = 'Joshua Binka'): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(5),
            'name' => $name,
            'phone' => '+233 54 '.str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT),
            'location' => 'Accra',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    /** An expected package, the state the real one was in. */
    private function expectedPackage(Company $company, Customer $customer): Package
    {
        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-'.Str::random(5),
            'courier_tracking_number' => '9'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'shipping_mark' => 'GT('.Str::random(6).')',
            'description' => 'Household goods',
            'expected_quantity' => 1,
            'current_status' => 'package_expected',
        ]);
    }

    private function asImporter(Customer $customer): static
    {
        return $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', $customer->phone)]);
    }

    // -------------------------------------------------- 1. one event, one update

    public function test_an_event_sent_on_two_channels_shows_the_importer_one_update(): void
    {
        $company = Company::firstOrFail();
        $customer = $this->importer($company);
        $package = $this->expectedPackage($company, $customer);

        // The real shape: one row per channel, created together.
        foreach (['sms', 'app'] as $channel) {
            Notification::create([
                'idempotency_key' => hash('sha256', 'two-channels-'.$package->id.'-'.$channel),
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'package_id' => $package->id,
                'event_type' => 'package_registered',
                'channel' => $channel,
                'recipient' => $channel === 'sms' ? $customer->phone : 'customer:'.$customer->id,
                'rendered_message' => $channel === 'sms'
                    ? 'Package X registered. We will update after China checks.'
                    : 'Hello '.$customer->name.', your expected package X has been registered. We will notify you after physical verification at our China warehouse.',
                'rendered_locale' => 'en',
                'delivery_status' => $channel === 'app' ? 'delivered' : 'queued',
                'sent_at' => $channel === 'app' ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->asImporter($customer)
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('updates', 1)
                ->where('updates.0.channels', ['sms', 'app'])
                // The fuller wording is the one shown, not the short text form.
                ->where('updates.0.rendered_message', fn ($message) => str_contains((string) $message, 'physical verification'))
                // One event, so one thing to catch up on — not two.
                ->where('unreadCount', 1));
    }

    // ------------------------------------------------- 2. a read is not a delivery

    public function test_reading_an_update_in_the_portal_does_not_cancel_the_text(): void
    {
        config(['services.notifications.simulate' => false]);
        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'ok', 'message_id' => 'ark-live'], 200)]);
        Queue::fake();   // hold the job so the read can happen before it runs, as it did in life

        $company = Company::firstOrFail();
        $customer = $this->importer($company);
        $package = $this->expectedPackage($company, $customer);

        $sms = Notification::create([
            'idempotency_key' => hash('sha256', 'queued-sms-'.$package->id),
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'package_id' => $package->id,
            'event_type' => 'package_registered',
            'channel' => 'sms',
            'recipient' => $customer->phone,
            'rendered_message' => 'Package registered. :link',
            'rendered_locale' => 'en',
            'delivery_status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The importer opens their portal first — which is exactly what happens
        // when they register a package and the dashboard reloads.
        $this->asImporter($customer)->post('http://'.config('portals.customer_domain').'/notifications/read');

        // Seen, yes. But not "delivered", because no text has gone out.
        $this->assertNotNull($sms->fresh()->read_at, 'seeing it in the portal is recorded');
        $this->assertSame('queued', $sms->fresh()->delivery_status, 'a text that has not been sent is not marked read');

        // Now the queue gets to it. It must still send.
        (new SendNotificationJob($sms->id))->handle(
            app(\App\Services\WhatsAppCloudService::class),
            app(\App\Services\SmsGatewayService::class),
        );

        Http::assertSent(fn ($request) => str_contains($request->url(), 'arkesel'));
        $this->assertNotNull($sms->fresh()->sent_at, 'the queued text is still owed to the importer and must go out');
        $this->assertSame('sent', $sms->fresh()->delivery_status);
    }

    public function test_a_text_that_has_already_gone_out_is_not_sent_twice(): void
    {
        config(['services.notifications.simulate' => false]);
        Http::fake();

        $company = Company::firstOrFail();
        $customer = $this->importer($company);

        $sms = Notification::create([
            'idempotency_key' => hash('sha256', 'already-sent-'.$customer->id),
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'event_type' => 'package_registered',
            'channel' => 'sms',
            'recipient' => $customer->phone,
            'rendered_message' => 'Package registered.',
            'rendered_locale' => 'en',
            'delivery_status' => 'sent',
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new SendNotificationJob($sms->id))->handle(
            app(\App\Services\WhatsAppCloudService::class),
            app(\App\Services\SmsGatewayService::class),
        );

        Http::assertNothingSent();
    }

    // ------------------------------------- 3. the verification screen closes, loudly

    public function test_a_verification_that_saved_closes_the_screen_and_shows_the_carton(): void
    {
        $company = Company::firstOrFail();
        $company->update(['cargo_detail_stage' => 'china']);
        $customer = $this->importer($company);
        $package = $this->expectedPackage($company, $customer);

        $warehouse = Warehouse::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();

        $response = $this->actingAs($this->staff('china_warehouse', $company))
            ->post(route('receive.store', $package), [
                'warehouse_id' => $warehouse->id,
                'actual_weight' => 12.5,
                'received_quantity' => 1,
                'condition' => 'good',
                'warehouse_location' => 'A-14',
            ]);

        // The screen closes: the redirect carries no tracking number, so the
        // verify panel is gone and the desk is ready for the next carton.
        $response->assertRedirect(route('receive.index'));
        $this->assertStringNotContainsString('tracking=', (string) $response->headers->get('Location'));

        // And what was saved is stated plainly, from the carton's own record.
        $response->assertSessionHas('just_verified', fn ($payload) => $payload['internal_package_id'] === $package->internal_package_id
            && $payload['weight'] === 12.5
            && $payload['location'] === 'A-14'
            && $payload['customer'] === $customer->name);

        $this->assertSame('received_verified_china', $package->fresh()->current_status);
        $this->assertSame('A-14', $package->fresh()->warehouse_location);
    }

    public function test_a_verification_that_failed_leaves_the_carton_expected_and_says_so(): void
    {
        $company = Company::firstOrFail();
        $company->update(['cargo_detail_stage' => 'china']);
        $customer = $this->importer($company);
        $package = $this->expectedPackage($company, $customer);

        $warehouse = Warehouse::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();

        // The real attempt: weight and location left blank at the desk.
        $response = $this->actingAs($this->staff('china_warehouse', $company))
            ->post(route('receive.store', $package), [
                'warehouse_id' => $warehouse->id,
                'actual_weight' => '',
                'received_quantity' => 1,
                'condition' => 'good',
                'warehouse_location' => '',
            ]);

        $response->assertSessionHasErrors(['actual_weight', 'warehouse_location']);

        // Nothing was received, and — the part that matters on a phone — nothing
        // was queued to the customer, so no one is told about a receipt that
        // did not happen.
        $this->assertSame('package_expected', $package->fresh()->current_status);
        $this->assertSame(0, Notification::where('package_id', $package->id)->count());

        // The desk is handed back the failing fields so it can say so out loud.
        $response->assertSessionHas('errors', fn ($errors) => count($errors->get('actual_weight')) > 0);
    }
}
