<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppReadiness;
use App\Services\ActivityLogger;
use App\Services\EnvironmentSettings;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OwnerWhatsAppController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(): Response
    {
        $readiness = WhatsAppReadiness::current();

        return Inertia::render('Owner/Integrations/WhatsApp', [
            'connection' => [
                'configured' => app(WhatsAppCloudService::class)->configured(),
                'phone_number_id' => $this->mask((string) config('services.whatsapp.phone_number_id')),
                'waba_id' => $this->mask((string) config('services.whatsapp.waba_id')),
                'graph_version' => config('services.whatsapp.graph_version'),
                'simulation' => (bool) config('services.notifications.simulate'),
            ],
            'callbackUrl' => route('webhooks.whatsapp.receive'),
            'templates' => [
                'login_code' => config('services.whatsapp.templates.login_code'),
                'shipment_update' => config('services.whatsapp.templates.shipment_update'),
                'payment_update' => config('services.whatsapp.templates.payment_update'),
            ],
            'readiness' => [
                'basic_test_accepted_at' => $readiness->basic_test_accepted_at,
                'launch_test_accepted_at' => $readiness->launch_test_accepted_at,
                'last_webhook_at' => $readiness->last_webhook_at,
                'login_template_approved' => $readiness->login_template_approved_at !== null,
                'shipment_template_approved' => $readiness->shipment_template_approved_at !== null,
                'billing_template_approved' => $readiness->billing_template_approved_at !== null,
                'test_recipient_masked' => $readiness->test_recipient_masked,
                'token_owner' => $readiness->token_owner,
                'webhook_owner' => $readiness->webhook_owner,
                'template_owner' => $readiness->template_owner,
                'token_rotated_at' => $readiness->token_rotated_at,
                'next_token_rotation_at' => $readiness->next_token_rotation_at,
                'launch_ready' => $readiness->launchReady(),
            ],
        ]);
    }

    public function update(Request $request, EnvironmentSettings $environment): RedirectResponse
    {
        $data = $request->validate([
            'phone_number_id' => ['required', 'string', 'max:100'],
            'waba_id' => ['required', 'string', 'max:100'],
            'access_token' => ['required', 'string', 'min:40', 'max:1000'],
            'app_secret' => ['required', 'string', 'min:20', 'max:255'],
            'verify_token' => ['required', 'string', 'min:20', 'max:255'],
            'graph_version' => ['required', 'regex:/^v\d{2}\.\d$/'],
        ]);

        $environment->update([
            'WHATSAPP_PHONE_NUMBER_ID' => $data['phone_number_id'],
            'WHATSAPP_WABA_ID' => $data['waba_id'],
            'WHATSAPP_ACCESS_TOKEN' => $data['access_token'],
            'WHATSAPP_APP_SECRET' => $data['app_secret'],
            'WHATSAPP_VERIFY_TOKEN' => $data['verify_token'],
            'WHATSAPP_GRAPH_VERSION' => $data['graph_version'],
            'WHATSAPP_TEMPLATE_LANGUAGE' => 'en_US',
            'WHATSAPP_TEMPLATE_LOGIN_CODE' => 'cargobridge_login_code',
            'WHATSAPP_TEMPLATE_SHIPMENT_UPDATE' => 'shipment_update',
            'WHATSAPP_TEMPLATE_PAYMENT_UPDATE' => 'payment_update',
            'CUSTOMER_OTP_PREVIEW' => 'false',
        ]);

        $readiness = WhatsAppReadiness::current();
        $readiness->update([
            'basic_test_accepted_at' => null,
            'launch_test_accepted_at' => null,
            'last_webhook_at' => null,
            'test_recipient_masked' => null,
            'test_message_ids' => null,
            'token_rotated_at' => now(),
            'next_token_rotation_at' => now()->addDays(90),
            'updated_by' => $request->user()->id,
        ]);
        $this->activity->record('whatsapp.credentials_updated', $readiness, 'Updated WhatsApp Cloud API credentials; launch tests must be repeated.');

        return back()->with('success', __('WhatsApp Cloud API credentials saved securely. Configure the Meta webhook, then complete both launch tests.'));
    }

    public function saveReadiness(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login_template_approved' => ['required', 'boolean'],
            'shipment_template_approved' => ['required', 'boolean'],
            'billing_template_approved' => ['required', 'boolean'],
            'token_owner' => ['required', 'string', 'max:191'],
            'webhook_owner' => ['required', 'string', 'max:191'],
            'template_owner' => ['required', 'string', 'max:191'],
            'next_token_rotation_at' => ['required', 'date', 'after:today'],
        ]);

        $readiness = WhatsAppReadiness::current();
        $readiness->update([
            'login_template_approved_at' => $data['login_template_approved']
                ? ($readiness->login_template_approved_at ?? now())
                : null,
            'shipment_template_approved_at' => $data['shipment_template_approved']
                ? ($readiness->shipment_template_approved_at ?? now())
                : null,
            'billing_template_approved_at' => $data['billing_template_approved']
                ? ($readiness->billing_template_approved_at ?? now())
                : null,
            'token_owner' => $data['token_owner'],
            'webhook_owner' => $data['webhook_owner'],
            'template_owner' => $data['template_owner'],
            'next_token_rotation_at' => $data['next_token_rotation_at'],
            'updated_by' => $request->user()->id,
        ]);

        $this->activity->record('whatsapp.readiness_updated', $readiness, 'Updated WhatsApp launch approvals and operational ownership.');

        return back()->with('success', __('WhatsApp launch responsibilities and template approvals saved.'));
    }

    public function activate(Request $request, EnvironmentSettings $environment): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']]);
        abort_unless(app(WhatsAppCloudService::class)->configured(), 422, 'Save the Meta credentials first.');

        $readiness = WhatsAppReadiness::current();
        if (! $readiness->launchReady()) {
            throw ValidationException::withMessages([
                'confirm' => 'Complete the login, shipment and billing template test, receive its signed webhook, assign all three owners, and set a future token-rotation date before going live.',
            ]);
        }

        $environment->update(['NOTIFICATION_SIMULATION' => 'false', 'CUSTOMER_OTP_PREVIEW' => 'false']);
        $this->activity->record('whatsapp.live_activated', $readiness, 'Activated live WhatsApp delivery after every launch gate passed.');

        return back()->with('success', __('Live WhatsApp delivery is now active. Queued customer messages will use Meta Cloud API.'));
    }

    public function pause(EnvironmentSettings $environment): RedirectResponse
    {
        $environment->update(['NOTIFICATION_SIMULATION' => 'true']);

        return back()->with('success', __('Live WhatsApp delivery is paused. New notifications will remain in simulation mode.'));
    }

    public function test(Request $request, WhatsAppCloudService $whatsApp): RedirectResponse
    {
        $data = $request->validate(['recipient' => ['required', 'string', 'max:40']]);
        try {
            $id = $whatsApp->sendHelloWorld($data['recipient']);
            $readiness = WhatsAppReadiness::current();
            $readiness->update([
                'basic_test_accepted_at' => now(),
                'test_recipient_masked' => $this->maskPhone($data['recipient']),
                'test_message_ids' => ['hello_world' => $id],
                'updated_by' => $request->user()->id,
            ]);

            return back()->with('success', __('Meta accepted the basic hello_world test. Message ID: :id', ['id' => $id]));
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function launchTest(Request $request, WhatsAppCloudService $whatsApp): RedirectResponse
    {
        $data = $request->validate(['recipient' => ['required', 'string', 'max:40']]);
        $readiness = WhatsAppReadiness::current();
        if (! $readiness->login_template_approved_at || ! $readiness->shipment_template_approved_at || ! $readiness->billing_template_approved_at) {
            throw ValidationException::withMessages([
                'recipient' => 'Record Meta approval for all three production templates before sending the launch test.',
            ]);
        }

        try {
            $loginId = $whatsApp->sendTemplate(
                $data['recipient'],
                (string) config('services.whatsapp.templates.login_code'),
                ['code' => '246810'],
            );
            $shipmentId = $whatsApp->sendTemplate(
                $data['recipient'],
                (string) config('services.whatsapp.templates.shipment_update'),
                ['parameters' => ['Spanhaul launch test: your shipment notification channel is ready.']],
            );
            $billingId = $whatsApp->sendTemplate(
                $data['recipient'],
                (string) config('services.whatsapp.templates.payment_update'),
                ['parameters' => ['Spanhaul launch test: bill and payment reminders are ready.']],
            );

            $readiness->update([
                'launch_test_accepted_at' => now(),
                'last_webhook_at' => null,
                'test_recipient_masked' => $this->maskPhone($data['recipient']),
                'test_message_ids' => ['login_code' => $loginId, 'shipment_update' => $shipmentId, 'payment_update' => $billingId],
                'updated_by' => $request->user()->id,
            ]);
            $this->activity->record('whatsapp.launch_test_accepted', $readiness, 'Meta accepted all three approved production-template tests; awaiting the signed webhook.');

            return back()->with('success', __('Meta accepted all approved templates. Wait for the signed delivery webhook; activation unlocks when it arrives.'));
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    private function mask(string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return strlen($value) <= 8 ? str_repeat('•', strlen($value)) : substr($value, 0, 4).'••••'.substr($value, -4);
    }

    private function maskPhone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value);

        return strlen($digits) <= 4 ? str_repeat('•', strlen($digits)) : str_repeat('•', strlen($digits) - 4).substr($digits, -4);
    }
}
