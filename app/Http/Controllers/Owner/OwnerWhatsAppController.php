<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\EnvironmentSettings;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OwnerWhatsAppController extends Controller
{
    public function index(): Response
    {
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
            'CUSTOMER_OTP_PREVIEW' => 'false',
        ]);

        return back()->with('success', 'WhatsApp Cloud API credentials saved securely. Configure the Meta webhook, then send a test message.');
    }

    public function activate(Request $request, EnvironmentSettings $environment): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']]);
        abort_unless(app(WhatsAppCloudService::class)->configured(), 422, 'Save the Meta credentials first.');
        $environment->update(['NOTIFICATION_SIMULATION' => 'false', 'CUSTOMER_OTP_PREVIEW' => 'false']);
        return back()->with('success', 'Live WhatsApp delivery is now active. Queued customer messages will use Meta Cloud API.');
    }

    public function pause(EnvironmentSettings $environment): RedirectResponse
    {
        $environment->update(['NOTIFICATION_SIMULATION' => 'true']);
        return back()->with('success', 'Live WhatsApp delivery is paused. New notifications will remain in simulation mode.');
    }

    public function test(Request $request, WhatsAppCloudService $whatsApp): RedirectResponse
    {
        $data = $request->validate(['recipient' => ['required', 'string', 'max:40']]);
        try {
            $id = $whatsApp->sendHelloWorld($data['recipient']);
            return back()->with('success', "Meta accepted the test message. Message ID: {$id}");
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    private function mask(string $value): ?string
    {
        if (! $value) { return null; }
        return strlen($value) <= 8 ? str_repeat('•', strlen($value)) : substr($value, 0, 4).'••••'.substr($value, -4);
    }
}
