<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TrackingController;
use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\IntegrationEvent;
use App\Models\WebhookDelivery;
use App\Services\ActivityLogger;
use App\Services\WebhookDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer integration, slice 5: the owner registers each shipping
 * company's webhook endpoint (URL + one-time signing secret), fires a signed
 * test event, and replays past events. The UI over the slice-4 dispatcher —
 * nothing in this controller sends HTTP itself; every delivery goes through
 * WebhookDispatcher, and every mutation is written to the company's
 * activity log.
 */
class OwnerCompanyIntegrationController extends Controller
{
    public function __construct(
        private readonly WebhookDispatcher $dispatcher,
        private readonly ActivityLogger $activity,
    ) {}

    public function show(Company $company): Response
    {
        $credentials = $company->credentials()
            ->with(['latestDelivery' => fn ($query) => $query->orderByDesc('id')])
            ->get()
            ->values()
            ->map(fn (ApiCredential $credential): array => [
                'id' => $credential->id,
                'name' => $credential->name,
                'scopes' => $credential->scopes ?? [],
                'is_active' => $credential->is_active,
                'webhook_url' => $credential->webhook_url,
                'has_secret' => (bool) $credential->webhook_secret,
                'secret_suffix' => $credential->webhook_secret ? substr((string) $credential->webhook_secret, -4) : null,
                'last_delivery' => $credential->latestDelivery?->only(['id', 'status', 'attempt', 'http_status', 'error', 'created_at']),
            ]);

        $events = IntegrationEvent::query()
            ->where('company_id', $company->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (IntegrationEvent $event): array => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'reference' => $event->payload['internal_id']
                    ?? $event->payload['tracking_number']
                    ?? $event->payload['reference']
                    ?? $event->payload['payment_reference']
                    ?? '#'.$event->id,
                'created_at' => $event->created_at?->toIso8601String(),
                'dispatched_at' => $event->dispatched_at?->toIso8601String(),
            ]);

        $deliveries = WebhookDelivery::query()
            ->whereHas('event', fn ($query) => $query->where('company_id', $company->id))
            ->with(['credential:id,name', 'event:id,event_type'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (WebhookDelivery $delivery): array => [
                'id' => $delivery->id,
                'credential_name' => $delivery->credential?->name,
                'event_type' => $delivery->event?->event_type,
                'event_id' => $delivery->integration_event_id,
                'attempt' => $delivery->attempt,
                'status' => $delivery->status,
                'http_status' => $delivery->http_status,
                'error' => $delivery->error,
                'created_at' => $delivery->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Owner/Companies/Integration', [
            'company' => $company->only(['id', 'name', 'slug']),
            'credentials' => $credentials,
            'events' => $events,
            'deliveries' => $deliveries,
            'queuedCount' => IntegrationEvent::query()
                ->where('company_id', $company->id)
                ->whereNull('dispatched_at')
                ->count(),
            /* Slice 8: the one-line website widget — the same snippet
               the partner docs show, so they can never drift apart. */
            'widget' => [
                'url' => 'https://'.config('portals.customer_domain').'/widget',
                'snippet' => TrackingController::widgetSnippet(),
            ],
        ]);
    }

    /**
     * Register (or change, or deregister) the webhook endpoint on one of the
     * company's credentials. A secret is generated the first time an endpoint
     * exists, and again whenever rotation is requested. The plain secret is
     * flashed once — session-pulled on render — and never shown again.
     */
    public function updateEndpoint(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'credential_id' => ['required', 'integer', 'exists:api_credentials,id'],
            'webhook_url' => ['nullable', 'string', 'max:2048'],
            'rotate_secret' => ['boolean'],
        ]);

        $credential = ApiCredential::query()
            ->where('id', (int) $data['credential_id'])
            ->where('company_id', $company->id)
            ->firstOrFail();

        $url = trim((string) ($data['webhook_url'] ?? ''));

        if ($url !== '' && ($policyError = WebhookDispatcher::endpointError($url)) !== null) {
            return back()->withInput()->with('error', $policyError);
        }

        $showSecret = false;
        $action = 'integration.webhook_updated';

        if ($url === '') {
            // Deregistering the endpoint retires its secret with it: a secret
            // with no endpoint can only be an orphan in the database.
            $credential->webhook_url = null;
            $credential->webhook_secret = null;
            $action = 'integration.webhook_deregistered';
        } else {
            $credential->webhook_url = $url;

            if (! empty($data['rotate_secret']) || $credential->webhook_secret === null) {
                $credential->webhook_secret = $this->freshSecret();
                $showSecret = true;
            }
        }

        $credential->save();

        $this->activity->record(
            $action,
            $credential,
            $url === ''
                ? "Removed the webhook endpoint from {$credential->name}."
                : "Webhook endpoint for {$credential->name}: {$url}.",
            companyId: $company->id,
        );

        $flash = match (true) {
            $url === '' => "Webhook endpoint removed from {$credential->name}. Its signing secret is gone too.",
            $showSecret => "Endpoint saved for {$credential->name}. The signing secret is shown once, on this page — copy it now.",
            default => "Endpoint saved for {$credential->name}.",
        };

        $response = back()->with('success', $flash);

        if ($showSecret) {
            $response->with('integration_secret', $credential->webhook_secret);
        }

        return $response;
    }

    /**
     * Fire a signed webhook.test event at one of the company's endpoints.
     */
    public function test(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'credential_id' => ['required', 'integer', 'exists:api_credentials,id'],
        ]);

        $credential = ApiCredential::query()
            ->where('id', (int) $data['credential_id'])
            ->where('company_id', $company->id)
            ->firstOrFail();

        if (trim((string) $credential->webhook_url) === '') {
            return back()->with('error', "{$credential->name} has no endpoint registered yet — save an endpoint first.");
        }

        $delivery = $this->dispatcher->test($credential);

        if ($delivery === null || $delivery->status === WebhookDelivery::STATUS_PENDING) {
            return back()->with('error', 'No new attempt was made yet — the endpoint is still cooling off from a previous attempt.');
        }

        if ($delivery->status === WebhookDelivery::STATUS_DELIVERED) {
            $this->activity->record(
                'integration.webhook_test',
                $credential,
                "Test event to {$credential->name}: HTTP {$delivery->http_status} (attempt {$delivery->attempt}).",
                companyId: $company->id,
            );

            return back()->with('success', "Test event delivered — HTTP {$delivery->http_status} (attempt {$delivery->attempt}).");
        }

        $detail = $delivery->error ?? 'HTTP '.$delivery->http_status;

        $this->activity->record(
            'integration.webhook_test_failed',
            $credential,
            "Test event to {$credential->name} {$delivery->status}: {$detail}.",
            companyId: $company->id,
        );

        return back()->with('error', "Test event {$delivery->status}: {$detail}.");
    }

    /**
     * Re-send one of the company's events to every active endpoint on it.
     * Append-only: replaying never rewrites an existing delivery row.
     */
    public function replayEvent(Company $company, IntegrationEvent $event): RedirectResponse
    {
        if ((int) $event->company_id !== (int) $company->id) {
            abort(404);
        }

        $deliveries = $this->dispatcher->replay($event);

        $this->activity->record(
            'integration.event_replayed',
            $event,
            "Replayed event #{$event->id} ({$event->event_type}) to ".count($deliveries).' endpoint(s).',
            companyId: $company->id,
        );

        return back()->with('success', $deliveries === []
            ? "Event #{$event->id} has no active endpoints — nothing was sent."
            : "Event #{$event->id} re-sent to ".count($deliveries).' endpoint(s). Watch the delivery log below.');
    }

    /**
     * Issue a new API credential for the company — the portal twin of
     * api:credentials:create. The plain token is flashed exactly once
     * (session-pulled on render) and only its hash is stored.
     */
    public function storeCredential(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', Rule::in(ApiCredential::SCOPES)],
        ]);

        $scopes = array_values(array_unique($data['scopes']));

        [$credential, $plain] = ApiCredential::issue($company, trim($data['name']), $scopes);

        $this->activity->record(
            'integration.credential_issued',
            $credential,
            "Issued API credential {$credential->name} (scopes: ".implode(', ', $scopes).").",
            companyId: $company->id,
        );

        return back()
            ->with('success', "Credential {$credential->name} issued. Its API token is shown once, below — hand it to your customer now.")
            ->with('credential_token', $plain);
    }

    /**
     * Revoke a credential (soft): the token stops working at once and the
     * credential stops receiving webhooks, while the row — and its audit
     * history — stays visible for the record.
     */
    public function revokeCredential(Company $company, ApiCredential $credential): RedirectResponse
    {
        if ((int) $credential->company_id !== (int) $company->id) {
            abort(404);
        }

        $credential->forceFill(['is_active' => false])->save();

        $this->activity->record(
            'integration.credential_revoked',
            $credential,
            "Revoked API credential {$credential->name}: its token no longer works and it stops receiving webhooks.",
            companyId: $company->id,
        );

        return back()->with('success', "Credential {$credential->name} revoked. Its token no longer works, and it stops receiving webhooks.");
    }

    /**
     * A fresh 48-hex signing secret. Stored plainly (it must stay signable)
     * and shown to the operator exactly once.
     */
    private function freshSecret(): string
    {
        return 'whsec_'.bin2hex(random_bytes(24));
    }
}
