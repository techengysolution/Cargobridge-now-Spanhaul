<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendNotificationJob;
use App\Mail\CustomerUpdate;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Email as an update channel.
 *
 * The importer's record has offered three channels — SMS, WhatsApp and email —
 * for as long as the customer form has had those checkboxes. Two of them had
 * something behind them. Email had nothing: the row was written, the queue job
 * picked it up, and the job returned without sending, so an importer who chose
 * email heard about their cargo not at all.
 */
class CustomerEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function importer(Company $company, ?string $email = 'joseph@importer.test'): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(4),
            'name' => 'Email Importer',
            'phone' => '+233 54 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'email' => $email,
            'location' => 'Accra',
            'is_active' => true,
            'communication_consent' => true,
            'preferred_channels' => ['email'],
        ]);
    }

    private function packageFor(Company $company, Customer $customer): Package
    {
        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-'.Str::random(5),
            'courier_tracking_number' => '5'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'shipping_mark' => 'GT('.Str::random(6).')',
            'description' => 'Household goods',
            'expected_quantity' => 1,
            'current_status' => 'package_expected',
        ]);
    }

    // -------------------------------------------------------- staff can pick email

    public function test_a_company_can_set_email_as_an_importers_update_channel(): void
    {
        $company = Company::firstOrFail();
        $admin = User::create([
            'company_id' => $company->id, 'name' => 'Admin', 'email' => Str::random(6).'@carrier.test',
            'password' => bcrypt('password'), 'role' => 'company_admin', 'email_verified_at' => now(),
        ]);

        // The form offers SMS, WhatsApp and email. All three have to be accepted,
        // or the checkbox is a lie: until now the validation refused 'sms' even
        // though SMS is the channel the whole product is built around.
        foreach (['sms', 'whatsapp', 'email'] as $channel) {
            $this->actingAs($admin)
                ->post('http://'.config('portals.staff_domain').'/customers', [
                    'name' => 'Channel Test '.$channel,
                    'location' => 'Accra',
                    'phone' => '+233 54 111 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
                    'email' => $channel.'@importer.test',
                    'preferred_channels' => [$channel],
                    'communication_consent' => true,
                ])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Customer::where('company_id', $company->id)->whereIn('name', [
            'Channel Test sms', 'Channel Test whatsapp', 'Channel Test email',
        ])->count());
    }

    // -------------------------------------------------------------- it really sends

    public function test_an_update_reaches_the_importer_by_email(): void
    {
        config(['services.notifications.simulate' => false]);
        Mail::fake();
        Queue::fake();

        $company = Company::firstOrFail();
        $customer = $this->importer($company);
        $package = $this->packageFor($company, $customer);

        app(\App\Services\CustomerNotificationService::class)
            ->sendBulkReceipt(collect([$package]), 'China Warehouse');

        $notification = Notification::where('customer_id', $customer->id)->where('channel', 'email')->firstOrFail();

        /* It has already gone. Email used to wait for the next queue pass — up
           to a minute on the live host, which runs a database queue with no
           long-lived worker — and this test used to assert exactly that wait.
           The message leaves in the request now, and the queued copy stays
           behind as the retry if the mailer refuses. */
        $this->assertSame('sent', $notification->delivery_status, 'the email waited for a queue pass');
        $this->assertNotNull($notification->sent_at);

        Mail::assertSent(CustomerUpdate::class, function (CustomerUpdate $mail) use ($customer, $package) {
            return $mail->hasTo($customer->email)
                && str_contains((string) $mail->notification->rendered_message, $package->courier_tracking_number);
        });

        // And the safety net cannot send it a second time.
        (new SendNotificationJob($notification->id))->handle(
            app(\App\Services\WhatsAppCloudService::class),
            app(\App\Services\SmsGatewayService::class),
        );

        Mail::assertSentCount(1);
    }

    public function test_the_email_carries_the_company_name_and_the_link_to_the_shipment(): void
    {
        Mail::fake();

        $company = Company::firstOrFail();
        $company->update(['support_phone' => '+233 30 000 1111']);
        $customer = $this->importer($company);
        $package = $this->packageFor($company, $customer);

        $notification = Notification::create([
            'idempotency_key' => Str::random(40),
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'package_id' => $package->id,
            'event_type' => 'package_registered',
            'channel' => 'email',
            'recipient' => $customer->email,
            'rendered_message' => 'Hello '.$customer->name.', your expected package '.$package->courier_tracking_number.' has been registered.',
            'rendered_locale' => 'en',
            'delivery_status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mail = new CustomerUpdate($notification);
        $html = $mail->render();

        // Escaped, as HTML should be: a company whose name contains '&' must
        // arrive looking like its name, not like broken markup.
        $this->assertStringContainsString(e($company->name), $html, 'an email from the shipping company, not from software');
        $this->assertStringContainsString($package->courier_tracking_number, $html);
        $this->assertStringContainsString('/track?q='.$package->courier_tracking_number, $html, 'the link lands on the public tracking page with their reference prefilled');
        $this->assertStringContainsString(e($company->support_phone), $html);
    }

    public function test_an_importer_with_no_email_address_is_not_queued_an_email(): void
    {
        config(['services.notifications.simulate' => false]);
        Mail::fake();

        $company = Company::firstOrFail();
        $customer = $this->importer($company, null);
        $package = $this->packageFor($company, $customer);

        app(\App\Services\CustomerNotificationService::class)
            ->sendBulkReceipt(collect([$package]), 'China Warehouse');

        $this->assertSame(0, Notification::where('customer_id', $customer->id)->where('channel', 'email')->count());
        Mail::assertNothingSent();
    }

    // --------------------------------------------------- what is left alone

    public function test_an_email_that_already_went_out_is_not_sent_twice(): void
    {
        Mail::fake();

        $company = Company::firstOrFail();
        $customer = $this->importer($company);

        $sent = Notification::create([
            'idempotency_key' => Str::random(40),
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'event_type' => 'package_registered',
            'channel' => 'email',
            'recipient' => $customer->email,
            'rendered_message' => 'Hello.',
            'rendered_locale' => 'en',
            'delivery_status' => 'sent',
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new SendNotificationJob($sent->id))->handle(
            app(\App\Services\WhatsAppCloudService::class),
            app(\App\Services\SmsGatewayService::class),
        );

        Mail::assertNothingSent();
    }
}
