<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppReadiness;
use App\Services\EnvironmentSettings;
use App\Services\WhatsAppCloudService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WhatsAppIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'services.whatsapp.graph_version' => 'v23.0',
            'services.whatsapp.token' => 'test-access-token-abcdefghijklmnopqrstuvwxyz',
            'services.whatsapp.phone_number_id' => '1234567890',
            'services.whatsapp.waba_id' => '99887766',
            'services.whatsapp.app_secret' => 'test-app-secret-1234567890',
            'services.whatsapp.verify_token' => 'test-verify-token-1234567890',
            'services.whatsapp.templates.login_code' => 'cargobridge_login_code',
            'services.whatsapp.templates.shipment_update' => 'shipment_update',
            'services.whatsapp.templates.payment_update' => 'payment_update',
        ]);
    }

    public function test_owner_can_open_whatsapp_connection_page(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->get(route('owner.integrations.whatsapp'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Owner/Integrations/WhatsApp')->where('connection.configured', true));
    }

    public function test_cloud_service_sends_a_template_and_returns_meta_message_id(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test123']]], 200)]);
        $customer = Customer::firstOrFail();
        $notification = Notification::create([
            'company_id' => $customer->company_id,
            'customer_id' => $customer->id,
            'event_type' => 'customer_login_code',
            'channel' => 'whatsapp',
            'recipient' => '+233240000000',
            'rendered_message' => 'Your code is 123456',
            'template_name' => 'cargobridge_login_code',
            'template_data' => ['code' => '123456'],
            'idempotency_key' => hash('sha256', 'whatsapp-test'),
        ]);

        $id = app(WhatsAppCloudService::class)->sendNotification($notification);
        $this->assertSame('wamid.test123', $id);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v23.0/1234567890/messages')
            && $request['template']['name'] === 'cargobridge_login_code'
            && $request['to'] === '233240000000');
    }

    public function test_live_activation_requires_approvals_production_templates_and_their_signed_webhook(): void
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)
            ->post(route('owner.integrations.whatsapp.activate'), ['confirm' => true])
            ->assertSessionHasErrors('confirm');

        $this->actingAs($owner)->post(route('owner.integrations.whatsapp.readiness'), [
            'login_template_approved' => true,
            'shipment_template_approved' => true,
            'billing_template_approved' => true,
            'token_owner' => 'Platform Operator',
            'webhook_owner' => 'Support Lead',
            'template_owner' => 'Communications Lead',
            'next_token_rotation_at' => now()->addDays(60)->toDateString(),
        ])->assertSessionHasNoErrors();

        Http::fakeSequence()
            ->push(['messages' => [['id' => 'wamid.login-launch']]], 200)
            ->push(['messages' => [['id' => 'wamid.shipment-launch']]], 200)
            ->push(['messages' => [['id' => 'wamid.billing-launch']]], 200);
        $this->actingAs($owner)->post(route('owner.integrations.whatsapp.launch-test'), [
            'recipient' => '+233240000000',
        ])->assertSessionHasNoErrors();

        $readiness = WhatsAppReadiness::current()->fresh();
        $this->assertNotNull($readiness->launch_test_accepted_at);
        $this->assertNull($readiness->last_webhook_at);
        $this->assertFalse($readiness->launchReady());

        $failedPayload = ['entry' => [['changes' => [['value' => ['statuses' => [[
            'id' => 'wamid.login-launch', 'status' => 'failed', 'timestamp' => '1786929999',
        ]]]]]]]];
        $failedJson = json_encode($failedPayload);
        $this->call('POST', route('webhooks.whatsapp.receive'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $failedJson, 'test-app-secret-1234567890'),
        ], $failedJson)->assertOk();
        $this->assertNull($readiness->fresh()->last_webhook_at);

        $payload = ['entry' => [['changes' => [['value' => ['statuses' => [[
            'id' => 'wamid.shipment-launch', 'status' => 'delivered', 'timestamp' => '1786930000',
        ]]]]]]]];
        $json = json_encode($payload);
        $signature = 'sha256='.hash_hmac('sha256', $json, 'test-app-secret-1234567890');
        $this->call('POST', route('webhooks.whatsapp.receive'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $json)->assertOk();

        $this->assertTrue($readiness->fresh()->launchReady());
        $this->mock(EnvironmentSettings::class, function ($mock): void {
            $mock->shouldReceive('update')
                ->once()
                ->with(['NOTIFICATION_SIMULATION' => 'false', 'CUSTOMER_OTP_PREVIEW' => 'false']);
        });
        $this->actingAs($owner)
            ->post(route('owner.integrations.whatsapp.activate'), ['confirm' => true])
            ->assertSessionHasNoErrors();
    }

    public function test_meta_can_verify_the_webhook(): void
    {
        $this->get(route('webhooks.whatsapp.verify', [
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'test-verify-token-1234567890',
            'hub_challenge' => 'challenge-9876',
        ]))->assertOk()->assertSeeText('challenge-9876');
    }

    public function test_signed_webhook_updates_message_delivery_status(): void
    {
        $customer = Customer::firstOrFail();
        $notification = Notification::create([
            'company_id' => $customer->company_id,
            'customer_id' => $customer->id,
            'event_type' => 'test',
            'channel' => 'whatsapp',
            'recipient' => '+233240000000',
            'rendered_message' => 'Test',
            'idempotency_key' => hash('sha256', 'webhook-test'),
            'provider_reference' => 'wamid.test123',
            'delivery_status' => 'sent',
        ]);
        $payload = ['entry' => [['changes' => [['value' => ['statuses' => [[
            'id' => 'wamid.test123', 'status' => 'delivered', 'timestamp' => '1786930000',
        ]]]]]]]];
        $json = json_encode($payload);
        $signature = 'sha256='.hash_hmac('sha256', $json, 'test-app-secret-1234567890');

        $this->call('POST', route('webhooks.whatsapp.receive'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $json)->assertOk();

        $this->assertSame('delivered', $notification->fresh()->delivery_status);
        $this->assertNotNull($notification->fresh()->delivered_at);
    }
}
