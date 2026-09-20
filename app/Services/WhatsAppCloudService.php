<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\PackageAttachment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class WhatsAppCloudService
{
    public function configured(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_number_id'));
    }

    public function sendNotification(Notification $notification): string
    {
        // If this is a warehouse receipt and package has a label photo, try to send image + caption first
        // Owner request: attach scanned label photo to WhatsApp automated messages when enabled
        if ($notification->package_id && in_array($notification->event_type, ['warehouse_receipt', 'package_registered'], true)) {
            $attachment = $this->findLabelAttachment($notification->package_id);
            if ($attachment) {
                try {
                    $mediaId = $this->uploadMediaAttachment($attachment);
                    if ($mediaId) {
                        return $this->sendImageMessage($notification->recipient, $mediaId, $notification->rendered_message);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('WhatsApp label image failed, falling back to template', [
                        'notification' => $notification->id,
                        'error' => $e->getMessage(),
                    ]);
                    // Fall through to template
                }
            }
        }

        $template = $notification->template_name ?: config('services.whatsapp.templates.shipment_update', 'shipment_update');
        $data = $notification->template_data ?: ['parameters' => [$notification->rendered_message]];
        return $this->sendTemplate($notification->recipient, $template, $data);
    }

    private function findLabelAttachment(int $packageId): ?PackageAttachment
    {
        return PackageAttachment::where('package_id', $packageId)
            ->where(function($q){
                $q->where('type', 'label')->orWhere('path', 'like', '%package-labels%');
            })
            ->latest()
            ->first();
    }

    private function uploadMediaAttachment(PackageAttachment $attachment): ?string
    {
        $disk = $attachment->disk ?: 'public';
        if (! Storage::disk($disk)->exists($attachment->path)) {
            return null;
        }
        $fullPath = Storage::disk($disk)->path($attachment->path);
        $mime = $attachment->mime_type ?: 'image/jpeg';

        return $this->uploadMedia($fullPath, $mime);
    }

    public function uploadMedia(string $filePath, string $mimeType = 'image/jpeg'): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp Cloud API credentials are not configured.');
        }

        $version = config('services.whatsapp.graph_version', 'v23.0');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/media";

        $response = $this->client()->attach('file', file_get_contents($filePath), basename($filePath), ['Content-Type' => $mimeType])
            ->post($url, [
                'messaging_product' => 'whatsapp',
                'type' => $mimeType,
            ]);

        if ($response->failed()) {
            $message = $response->json('error.message') ?: 'WhatsApp media upload failed.';
            $code = $response->json('error.code');
            throw new RuntimeException($code ? "{$message} (Meta code {$code})" : $message);
        }

        $mediaId = $response->json('id');
        if (! $mediaId) {
            throw new RuntimeException('Meta accepted media upload but returned no ID.');
        }
        return (string) $mediaId;
    }

    public function sendImageMessage(string $recipient, string $mediaId, ?string $caption = null): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp Cloud API credentials are not configured.');
        }

        $to = preg_replace('/\D+/', '', $recipient);
        if (! $to || strlen($to) < 8) {
            throw new RuntimeException('The WhatsApp recipient number is invalid.');
        }

        $version = config('services.whatsapp.graph_version', 'v23.0');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

        $imagePayload = ['id' => $mediaId];
        if ($caption) {
            // WhatsApp caption limit 1024 chars
            $imagePayload['caption'] = mb_substr($caption, 0, 1024);
        }

        $response = $this->client()->post($url, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'image',
            'image' => $imagePayload,
        ]);

        if ($response->failed()) {
            $message = $response->json('error.message') ?: 'WhatsApp rejected the image message.';
            $code = $response->json('error.code');
            throw new RuntimeException($code ? "{$message} (Meta code {$code})" : $message);
        }

        $messageId = $response->json('messages.0.id');
        if (! $messageId) {
            throw new RuntimeException('Meta accepted image but returned no message ID.');
        }
        return (string) $messageId;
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
