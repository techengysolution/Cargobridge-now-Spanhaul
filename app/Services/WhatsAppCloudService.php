<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsAppCloudService
{
    public function configured(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_number_id'));
    }

    public function sendNotification(Notification $notification): string
    {
        $template = $notification->template_name ?: config('services.whatsapp.templates.shipment_update', 'shipment_update');
        $data = $notification->template_data ?: ['parameters' => [$notification->rendered_message]];
        return $this->sendTemplate($notification->recipient, $template, $data);
    }

    public function sendTemplate(string $recipient, string $template, array $data = []): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp Cloud API credentials are not configured.');
        }

        $to = preg_replace('/\D+/', '', $recipient);
        if (! $to || strlen($to) < 8) {
            throw new RuntimeException('The WhatsApp recipient number is invalid.');
        }

        $templatePayload = [
            'name' => $template,
            'language' => ['code' => $data['language'] ?? config('services.whatsapp.language', 'en_US')],
        ];
        $components = $this->components($template, $data);
        if ($components) {
            $templatePayload['components'] = $components;
        }

        $version = config('services.whatsapp.graph_version', 'v23.0');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";
        $response = $this->client()->post($url, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $templatePayload,
        ]);

        if ($response->failed()) {
            $message = $response->json('error.message') ?: 'WhatsApp rejected the message request.';
            $code = $response->json('error.code');
            throw new RuntimeException($code ? "{$message} (Meta code {$code})" : $message);
        }

        $messageId = $response->json('messages.0.id');
        if (! $messageId) {
            throw new RuntimeException('Meta accepted the request but returned no message ID.');
        }
        return (string) $messageId;
    }

    public function sendHelloWorld(string $recipient): string
    {
        return $this->sendTemplate($recipient, 'hello_world', ['language' => 'en_US']);
    }

    private function components(string $template, array $data): array
    {
        $otpTemplate = config('services.whatsapp.templates.login_code', 'cargobridge_login_code');
        if ($template === $otpTemplate && isset($data['code'])) {
            $code = (string) $data['code'];
            return [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
            ];
        }

        $parameters = $data['parameters'] ?? [];
        if (! $parameters) {
            return [];
        }
        return [[
            'type' => 'body',
            'parameters' => array_map(fn ($value) => ['type' => 'text', 'text' => (string) $value], $parameters),
        ]];
    }

    private function client(): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->withToken((string) config('services.whatsapp.token'))->timeout(20)->retry(2, 500);
        $secret = config('services.whatsapp.app_secret');
        if ($secret) {
            $proof = hash_hmac('sha256', (string) config('services.whatsapp.token'), (string) $secret);
            $request = $request->withQueryParameters(['appsecret_proof' => $proof]);
        }
        return $request;
    }
}
