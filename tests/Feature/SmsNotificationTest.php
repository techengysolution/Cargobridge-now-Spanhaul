<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use App\Services\SmsGatewayService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SmsNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'services.notifications.simulate' => false,
            'services.sms.provider' => 'arkesel',
            'services.sms.api_key' => 'test-arkesel-key',
            'services.sms.sender_id' => 'TECHENGY',
        ]);
    }

    public function test_customers_without_channel_preference_get_sms_with_tracking_link(): void
    {
        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-1'], 200)]);

        $customer = Customer::firstOrFail();
        $customer->update(['preferred_channels' => null, 'phone' => '0240000001', 'communication_consent' => true]);
        $package = Package::where('customer_id', $customer->id)->firstOrFail();

        $sent = app(CustomerNotificationService::class)->sendBulkReceipt(collect([$package]));

        $this->assertSame(1, $sent);
        $notification = Notification::where('customer_id', $customer->id)->where('event_type', 'warehouse_receipt')->firstOrFail();
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('sent', $notification->fresh()->delivery_status);
        $this->assertStringContainsString('https://'.config('portals.customer_domain'), $notification->rendered_message);
        $this->assertLessThanOrEqual(160, strlen($notification->rendered_message), 'SMS text must fit one segment where possible');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sms.arkesel.com')
            && str_contains($request->url(), 'to=233240000001')
            && str_contains($request->url(), 'from=TECHENGY'));
    }

    public function test_login_code_is_sent_by_sms_when_the_gateway_is_configured(): void
    {
        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-otp'], 200)]);

        $customer = Customer::firstOrFail();
        $customer->update(['phone' => '0240000002', 'pin_hash' => null]);

        $this->post(route('customer.request-code'), ['phone' => '0240000002'])->assertSessionHasNoErrors();

        $notification = Notification::where('event_type', 'customer_login_code')->latest('id')->firstOrFail();
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('sent', $notification->fresh()->delivery_status);
        $this->assertStringContainsString('code', $notification->rendered_message);
        // The importer recognises the shipping company that invited them, not
        // the platform their company happens to run on.
        $this->assertStringContainsString($customer->company->name, $notification->rendered_message);
        $this->assertNull($notification->template_name, 'SMS must not depend on Meta templates');
    }

    public function test_whatsapp_preferring_customers_fall_back_to_sms_when_meta_is_not_connected(): void
    {
        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-fb'], 200)]);

        $customer = Customer::firstOrFail();
        $customer->update(['preferred_channels' => ['whatsapp'], 'phone' => '0240000006', 'whatsapp_number' => null, 'communication_consent' => true]);
        $package = Package::where('customer_id', $customer->id)->firstOrFail();

        $sent = app(CustomerNotificationService::class)->sendBulkReceipt(collect([$package]));

        $this->assertSame(1, $sent);
        $notification = Notification::where('customer_id', $customer->id)->where('event_type', 'warehouse_receipt')->firstOrFail();
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('sent', $notification->fresh()->delivery_status);
    }

    public function test_package_status_updates_fall_back_to_single_segment_sms_for_whatsapp_preferring_customers(): void
    {
        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-pw'], 200)]);

        $customer = Customer::firstOrFail();
        $customer->update(['preferred_channels' => ['whatsapp'], 'phone' => '0240000007', 'whatsapp_number' => null, 'communication_consent' => true]);
        $package = Package::where('customer_id', $customer->id)->firstOrFail();

        app(PackageWorkflowService::class)->transition($package, 'in_transit', 'Accra');

        // The status→event map (ca5d766) names an in-transit transition
        // package_in_transit; 'status_update' is only the fallback for bulk
        // staff updates that carry no mapped event.
        $notification = Notification::where('package_id', $package->id)->where('event_type', 'package_in_transit')->firstOrFail();
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('sent', $notification->fresh()->delivery_status);
        $this->assertLessThanOrEqual(160, strlen($notification->rendered_message), 'SMS text must fit one segment where possible');
        $this->assertStringContainsString('https://'.config('portals.customer_domain').'/track?q='.$package->courier_tracking_number, $notification->rendered_message);
    }

    public function test_gateway_rejection_throws_so_the_job_records_a_failure(): void
    {
        Http::fake(['sms.arkesel.com/*' => Http::response('gateway down', 500)]);

        $this->expectException(RuntimeException::class);
        app(SmsGatewayService::class)->send('0240000003', 'hello');
    }

    public function test_unconfigured_gateway_never_sends(): void
    {
        config(['services.sms.api_key' => null]);
        Http::fake();

        $this->assertFalse(app(SmsGatewayService::class)->configured());
        $this->expectException(RuntimeException::class);
        app(SmsGatewayService::class)->send('0240000004', 'hello');
    }
}
