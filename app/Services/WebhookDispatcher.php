<?php

namespace App\Services;

use App\Models\ApiCredential;
use App\Models\IntegrationEvent;
use App\Models\WebhookDelivery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The outbound webhook dispatcher (slice 4) — the ONLY code in the system
 * that delivers integration events.
 *
 * Driven by the one-minute `webhooks:dispatch` schedule (plus the owner's
 * test/replay commands), it polls events whose dispatched_at is still null
 * and delivers each one to every active endpoint registered on the event's
 * company credential. Controllers never deliver anything themselves.
 *
 * Envelope: {"id","type","created_at","data"} where data is the captured
 * payload. Signature: X-Spanhaul-Signature = "sha256=HMAC_SHA256(secret,
 * "<timestamp>.<raw-body>")" alongside X-Spanhaul-Timestamp, so a receiver
 * can verify authenticity and freshness (and reject replays on its own
 * window).
 *
 * Retries: a failed attempt is re-due after 1m, 5m, 30m, 2h, 6h; the sixth
 * failed attempt is exhausted. Every attempt is a row in
 * webhook_deliveries (append-only).
 *
 * An event whose company has no active endpoints is stamped dispatched
 * immediately — nothing was owed — and webhooks:replay can still deliver
 * it later, once an endpoint exists.
 */
class WebhookDispatcher
{
    public const MAX_ATTEMPTS = 6;

    /** Seconds before the next attempt, keyed by the failed attempt number. */
    private const BACKOFF_SECONDS = [
        1 => 60,
        2 => 300,
        3 => 1800,
        4 => 7200,
        5 => 21600,
    ];

    private const RESPONSE_BODY_LIMIT = 2000;

    private const STALE_PENDING_MINUTES = 5;

    /**
     * Work every event that is still owed, up to $limit.
     *
     * @return array{0: int, 1: int} [events worked, delivery attempts made]
     */
    public function dispatchDue(int $limit = 200): array
    {
        $events = IntegrationEvent::query()
            ->whereNull('dispatched_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $attempts = 0;

        foreach ($events as $event) {
            $attempts += $this->dispatchEvent($event);
        }

        return [$events->count(), $attempts];
    }

    /**
     * Work one event: each due endpoint gets its next attempt, and the event
     * is stamped dispatched once nothing is left owed.
     */
    public function dispatchEvent(IntegrationEvent $event): int
    {
        $this->reapStalePending($event);

        $attempts = 0;

        foreach ($this->endpointsFor($event) as $credential) {
            if ($this->deliverToCredential($event, $credential)) {
                $attempts++;
            }
        }

        if ($this->nothingOutstanding($event)) {
            $event->forceFill(['dispatched_at' => now()])->save();
        }

        return $attempts;
    }

    /**
     * One delivery attempt of $event to $credential, when that attempt is due.
     * Returns true when a request (or a policy verdict) happened this call.
     */
    public function deliverToCredential(IntegrationEvent $event, ApiCredential $credential, bool $force = false): bool
    {
        $latest = $this->latestDelivery($event, $credential);

        if ($latest !== null && ! $force) {
            if ($latest->isTerminal()) {
                return false; // delivered, or exhausted: nothing more to do
            }
            if ($latest->next_retry_at !== null && $latest->next_retry_at->isFuture()) {
                return false; // still cooling off
            }
        }

        $attempt = ($latest?->attempt ?? 0) + 1;

        try {
            $delivery = WebhookDelivery::create([
                'integration_event_id' => $event->id,
                'credential_id' => $credential->id,
                'attempt' => $attempt,
                'status' => WebhookDelivery::STATUS_PENDING,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false; // a concurrent run already took this attempt
        }

        $url = trim((string) $credential->webhook_url);

        if (($policyError = static::endpointError($url)) !== null) {
            // A policy violation will not fix itself: no retry ladder.
            $delivery->forceFill([
                'status' => WebhookDelivery::STATUS_EXHAUSTED,
                'error' => $policyError,
            ])->save();

            return true;
        }

        $body = json_encode($this->envelope($event), JSON_UNESCAPED_SLASHES);
        $timestamp = now()->getTimestamp();
        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'Spanhaul-Webhooks/1.0',
            'X-Spanhaul-Event' => (string) $event->id,
            'X-Spanhaul-Timestamp' => (string) $timestamp,
        ];

        if (trim((string) $credential->webhook_secret) !== '') {
            $headers['X-Spanhaul-Signature'] = 'sha256='
                .hash_hmac('sha256', $timestamp.'.'.$body, (string) $credential->webhook_secret);
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post($url);

            if ($response->successful()) {
                $delivery->forceFill([
                    'status' => WebhookDelivery::STATUS_DELIVERED,
                    'http_status' => $response->status(),
                    'response_body' => $this->truncate((string) $response->body()),
                    'delivered_at' => now(),
                ])->save();

                return true;
            }

            $this->recordFailure($delivery, $attempt, $response->status(), 'HTTP '.$response->status(), $this->truncate((string) $response->body()));
        } catch (ConnectionException $e) {
            $this->recordFailure($delivery, $attempt, null, 'connection: '.$e->getMessage());
        } catch (Throwable $e) {
            $this->recordFailure($delivery, $attempt, null, $e->getMessage());
        }

        return true;
    }

    /**
     * Fire a webhook.test event at one endpoint and return its delivery.
     * The test event is a real outbox row, so it is replayable like any other.
     */
    public function test(ApiCredential $credential): ?WebhookDelivery
    {
        $event = IntegrationEvent::firstOrCreate(
            ['idempotency_key' => 'webhook-test:'.(int) $credential->id.':'.now()->getTimestamp()],
            [
                'event_type' => 'webhook.test',
                'company_id' => $credential->company_id,
                'payload' => ['note' => 'test delivery', 'credential' => $credential->name],
                'created_at' => now(),
            ],
        );

        $this->deliverToCredential($event, $credential, force: true);

        return $this->latestDelivery($event, $credential);
    }

    /**
     * Re-deliver one event to every active endpoint on its company. Appends
     * fresh attempts (even to exhausted ones); never rewrites history.
     *
     * @return list<WebhookDelivery>
     */
    public function replay(IntegrationEvent $event): array
    {
        $deliveries = [];

        foreach ($this->endpointsFor($event) as $credential) {
            $this->deliverToCredential($event, $credential, force: true);

            if (($latest = $this->latestDelivery($event, $credential)) !== null) {
                $deliveries[] = $latest;
            }
        }

        if ($this->nothingOutstanding($event)) {
            $event->forceFill(['dispatched_at' => now()])->save();
        }

        return $deliveries;
    }

    /**
     * The JSON body sent for one event.
     *
     * @return array<string, mixed>
     */
    public function envelope(IntegrationEvent $event): array
    {
        return [
            'id' => $event->id,
            'type' => $event->event_type,
            'created_at' => $event->created_at?->toIso8601String(),
            'data' => $event->payload ?? [],
        ];
    }

    /**
     * Endpoint URL policy: https only, and a host that is a literal IP must
     * be publicly routable (no loopback/private/link-local — SSRF guard).
     * Owner-registered hostnames pass as-is.
     */
    public static function endpointError(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return 'no endpoint registered';
        }

        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return 'invalid endpoint url';
        }

        if ($parts['scheme'] !== 'https') {
            return 'endpoint must use https';
        }

        $host = strtolower($parts['host']);

        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1); // strip IPv6 brackets
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) === false
        ) {
            return 'endpoint ip is not routable';
        }

        return null;
    }

    /**
     * A row left 'pending' by a crashed run (the process died mid-request)
     * is failed and made due immediately, so the next attempt can proceed.
     */
    private function reapStalePending(IntegrationEvent $event): void
    {
        WebhookDelivery::query()
            ->where('integration_event_id', $event->id)
            ->where('status', WebhookDelivery::STATUS_PENDING)
            ->where('updated_at', '<', now()->subMinutes(self::STALE_PENDING_MINUTES))
            ->get()
            ->each(function (WebhookDelivery $delivery): void {
                $delivery->forceFill([
                    'status' => WebhookDelivery::STATUS_FAILED,
                    'error' => 'worker stopped before response',
                    'next_retry_at' => now(),
                ])->save();
            });
    }

    /**
     * The event's company's active endpoints.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, ApiCredential>
     */
    private function endpointsFor(IntegrationEvent $event)
    {
        return ApiCredential::query()
            ->where('company_id', $event->company_id)
            ->where('is_active', true)
            ->whereNotNull('webhook_url')
            ->where('webhook_url', '!=', '')
            ->get()
            ->filter(fn (ApiCredential $c): bool => trim((string) $c->webhook_url) !== '');
    }

    /**
     * True when the event is fully worked: no endpoint at all, or every
     * endpoint's latest row is terminal (delivered or exhausted). An
     * endpoint still cooling on its backoff keeps the event queued.
     */
    private function nothingOutstanding(IntegrationEvent $event): bool
    {
        $endpoints = $this->endpointsFor($event);

        if ($endpoints->isEmpty()) {
            return true;
        }

        foreach ($endpoints as $credential) {
            $latest = $this->latestDelivery($event, $credential);

            if ($latest === null || ! $latest->isTerminal()) {
                return false;
            }
        }

        return true;
    }

    private function latestDelivery(IntegrationEvent $event, ApiCredential $credential): ?WebhookDelivery
    {
        return WebhookDelivery::query()
            ->where('integration_event_id', $event->id)
            ->where('credential_id', $credential->id)
            ->orderByDesc('attempt')
            ->first();
    }

    private function recordFailure(WebhookDelivery $delivery, int $attempt, ?int $httpStatus, string $error, ?string $responseBody = null): void
    {
        $exhausted = $attempt >= self::MAX_ATTEMPTS;

        $delivery->forceFill([
            'status' => $exhausted ? WebhookDelivery::STATUS_EXHAUSTED : WebhookDelivery::STATUS_FAILED,
            'http_status' => $httpStatus,
            'error' => mb_substr($error, 0, 490),
            'response_body' => $responseBody,
            'next_retry_at' => $exhausted ? null : now()->addSeconds(self::BACKOFF_SECONDS[$attempt] ?? self::BACKOFF_SECONDS[5]),
        ])->save();
    }

    private function truncate(string $body): ?string
    {
        $body = mb_substr($body, 0, self::RESPONSE_BODY_LIMIT);

        return $body === '' ? null : $body;
    }
}
