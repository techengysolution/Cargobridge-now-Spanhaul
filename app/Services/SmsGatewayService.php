<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\Http;
use App\Support\GhanaPhone;
use RuntimeException;

/**
 * Transactional SMS through a Ghana aggregator (Arkesel by default).
 * The provider sits behind config so the account can change without code:
 * sign up, register the sender ID (TECHENGY), paste the API key into .env.
 */
class SmsGatewayService
{
    public function configured(): bool
    {
        return config('services.sms.provider', 'arkesel') === 'arkesel'
            && filled(config('services.sms.api_key'));
    }

    public function sendNotification(Notification $notification): string
    {
        return $this->send($notification->recipient, $notification->rendered_message);
    }

    /** Sends one SMS and returns the provider reference; throws on failure. */
    public function send(string $recipient, string $message): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('SMS provider is not configured (set ARKESEL_API_KEY in .env).');
        }

        // One canonical Ghana form, however the number was entered or stored.
        $to = GhanaPhone::canonical($recipient);

        if ($to === null) {
            // Not a Ghana mobile: keep the previous generic behaviour so other
            // destinations still work.
            $to = preg_replace('/\D+/', '', $recipient);
            if (str_starts_with($to, '00')) {
                $to = substr($to, 2);
            }
            if (str_starts_with($to, '0')) {
                $to = '233'.substr($to, 1);
            }
        }

        if (! $to || strlen($to) < 9) {
            throw new RuntimeException('The SMS recipient number is invalid.');
        }

        $response = Http::acceptJson()->timeout(15)->get(config('services.sms.base_url'), [
            'action' => 'send-sms',
            'api_key' => config('services.sms.api_key'),
            'to' => $to,
            'from' => config('services.sms.sender_id', 'TECHENGY'),
            'sms' => $message,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('SMS gateway HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300));
        }

        $payload = $response->json() ?? [];
        $code = strtolower((string) ($payload['code'] ?? ''));
        if ($code !== '' && str_contains($code, 'error')) {
            throw new RuntimeException('SMS gateway rejected the message: '.($payload['message'] ?? $code));
        }

        return (string) ($payload['message_id'] ?? $payload['id'] ?? mb_substr($response->body(), 0, 191));
    }
}
