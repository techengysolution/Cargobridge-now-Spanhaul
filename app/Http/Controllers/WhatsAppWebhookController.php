<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\WebhookEvent;
use App\Models\WhatsAppReadiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub.mode', $request->query('hub_mode'));
        $token = $request->query('hub.verify_token', $request->query('hub_verify_token'));
        $challenge = $request->query('hub.challenge', $request->query('hub_challenge'));

        if ($mode === 'subscribe' && $token && hash_equals((string) config('services.whatsapp.verify_token'), (string) $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Webhook verification failed.', 403);
    }

    public function receive(Request $request): JsonResponse
    {
        $secret = (string) config('services.whatsapp.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        if (! $secret || ! $signature || ! hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Invalid webhook signature.'], 401);
        }

        $payload = $request->json()->all();
        $readiness = WhatsAppReadiness::current();
        $launchIds = collect($readiness->test_message_ids ?? [])->values()->map(fn ($id) => (string) $id);
        $successfulLaunchWebhook = false;

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                foreach ($value['statuses'] ?? [] as $status) {
                    $this->processStatus($status, $payload);
                    $successfulLaunchWebhook = $successfulLaunchWebhook || (
                        $launchIds->contains((string) ($status['id'] ?? ''))
                        && in_array((string) ($status['status'] ?? ''), ['delivered', 'read'], true)
                    );
                }
                foreach ($value['messages'] ?? [] as $message) {
                    $key = 'message:'.($message['id'] ?? hash('sha256', json_encode($message)));
                    WebhookEvent::firstOrCreate(['event_key' => $key], ['provider' => 'whatsapp', 'payload' => $payload, 'processed_at' => now()]);
                }
            }
        }

        if ($successfulLaunchWebhook) {
            $readiness->update(['last_webhook_at' => now()]);
        }

        return response()->json(['received' => true]);
    }

    private function processStatus(array $status, array $payload): void
    {
        $id = (string) ($status['id'] ?? '');
        $state = (string) ($status['status'] ?? 'unknown');
        if (! $id) {
            return;
        }
        $key = "status:{$id}:{$state}:".($status['timestamp'] ?? '');
        $event = WebhookEvent::firstOrCreate(['event_key' => $key], ['provider' => 'whatsapp', 'payload' => $payload]);
        if (! $event->wasRecentlyCreated) {
            return;
        }

        $updates = ['delivery_status' => $state];
        if ($state === 'sent') {
            $updates['sent_at'] = now();
        }
        if ($state === 'delivered') {
            $updates['delivered_at'] = now();
        }
        if ($state === 'read') {
            $updates['read_at'] = now();
        }
        if ($state === 'failed') {
            $updates['error_message'] = collect($status['errors'] ?? [])->pluck('title')->filter()->implode('; ') ?: 'WhatsApp delivery failed.';
        }
        Notification::withoutGlobalScopes()->where('provider_reference', $id)->update($updates);
        $event->update(['processed_at' => now()]);
    }
}
