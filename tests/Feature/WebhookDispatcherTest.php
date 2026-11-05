<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\IntegrationEvent;
use App\Models\WebhookDelivery;
use App\Services\WebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Contract tests for the outbound webhook dispatcher (slice 4).
 *
 * The promises pinned here: queued events are delivered to EVERY active
 * endpoint on the company, with a verifiable HMAC signature; failures retry
 * on the 1m/5m/30m/2h/6h ladder and exhaust after six attempts; the
 * delivery log is append-only; and the event is stamped dispatched only
 * when nothing is left owed.
 */
class WebhookDispatcherTest extends TestCase
{
    use \Tests\Concerns\ResolvesExampleHostsPublicly;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        Date::setTestNow(null); // release any time travel, in case one of the tests used it
        parent::tearDown();
    }

    private function company(string $tag): Company
    {
        $name = 'Webhook Test Co '.Str::upper(Str::random(6)).' '.$tag;

        return Company::create([
            'name' => $name,
            'slug' => 'webhook-test-'.Str::lower(Str::random(10)).$tag,
            'contact_name' => 'CT',
            'contact_email' => Str::random(10).'@webhook.test',
            'contact_phone' => '+233 20 '.Str::random(7, '0123456789'),
            'status' => 'active',
            'plan' => 'pilot',
            'staff_limit' => 5,
            'activated_at' => now(),
        ]);
    }

    private function endpoint(Company $company, string $url, ?string $secret = 'whsec_0123456789abcdef0123456789abcdef', array $extra = []): ApiCredential
    {
        return ApiCredential::create(array_merge([
            'company_id' => $company->id,
            'name' => 'ep-'.Str::random(10),
            'token_hash' => hash('sha256', Str::random(32)),
            'scopes' => [],
            'webhook_url' => $url,
            'webhook_secret' => $secret,
        ], $extra));
    }

    private function event(Company $company, array $payload = ['from' => 'a', 'to' => 'b'], string $type = 'package.status_changed'): IntegrationEvent
    {
        return IntegrationEvent::create([
            'event_type' => $type,
            'company_id' => $company->id,
            'idempotency_key' => 'wh-test-'.Str::random(12),
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    private function runDispatch(): void
    {
        $this->assertSame(0, Artisan::call('webhooks:dispatch'));
    }

    public function test_a_queued_event_is_delivered_to_every_endpoint_and_stamped(): void
    {
        $company = $this->company('both');
        $this->endpoint($company, 'https://one.example.com/hooks', 'whsec_one_secret');
        $this->endpoint($company, 'https://two.example.com/hooks', 'whsec_two_secret');
        $event = $this->event($company, ['from' => 'package_expected', 'to' => 'in_transit']);

        $seen = [];
        Http::fake(function (Request $request) use (&$seen, $event) {
            // In this framework version header() returns the raw PSR-7 value list.
            $header = fn (string $name): ?string => $request->header($name)[0] ?? null;
            $body = $request->body();
            $ts = (string) $header('X-Spanhaul-Timestamp');
            $secret = str_contains($request->url(), 'one.example.com') ? 'whsec_one_secret' : 'whsec_two_secret';
            $expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret);

            $this->assertSame($expected, $header('X-Spanhaul-Signature'), 'signature must be verifiable by the receiver');
            $this->assertSame((string) $event->id, (string) $header('X-Spanhaul-Event'));

            $envelope = json_decode($body, true);
            $this->assertSame($event->id, $envelope['id']);
            $this->assertSame($event->event_type, $envelope['type']);
            $this->assertSame(['from' => 'package_expected', 'to' => 'in_transit'], $envelope['data']);

            $seen[] = $request->url();

            return Http::response(['ok' => true], 200);
        });

        $this->runDispatch();

        $this->assertCount(2, $seen);
        $this->assertContains('https://one.example.com/hooks', $seen);
        $this->assertContains('https://two.example.com/hooks', $seen);

        $deliveries = WebhookDelivery::where('integration_event_id', $event->id)->orderBy('credential_id')->get();
        $this->assertCount(2, $deliveries);

        foreach ($deliveries as $delivery) {
            $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $delivery->status);
            $this->assertSame(200, $delivery->http_status);
            $this->assertNotNull($delivery->delivered_at);
        }

        $this->assertNotNull($event->fresh()->dispatched_at);
    }

    public function test_events_are_delivered_in_queued_order(): void
    {
        $company = $this->company('order');
        $this->endpoint($company, 'https://seq.example.com/hooks');
        $e1 = $this->event($company, ['n' => 1]);
        $e2 = $this->event($company, ['n' => 2]);

        $ids = [];
        Http::fake(function (Request $request) use (&$ids) {
            $ids[] = json_decode($request->body(), true)['id'];

            return Http::response(200);
        });

        $this->runDispatch();

        $this->assertSame([$e1->id, $e2->id], $ids);
    }

    public function test_failures_retry_on_the_backoff_schedule_until_exhausted(): void
    {
        $company = $this->company('retry');
        $this->endpoint($company, 'https://flaky.example.com/hooks');
        $event = $this->event($company);

        Http::fake(fn () => Http::response('nope', 500));

        $this->runDispatch();
        $row = WebhookDelivery::where('integration_event_id', $event->id)->first();
        $this->assertSame(1, $row->attempt);
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $row->status);
        $this->assertSame(500, $row->http_status);
        $this->assertSame('HTTP 500', $row->error);
        $this->assertLessThan(5, abs($row->next_retry_at->diffInRealSeconds(now()->addSeconds(60))));

        // A re-run before the deadline makes no new attempt.
        $this->runDispatch();
        $this->assertSame(1, WebhookDelivery::where('integration_event_id', $event->id)->count());

        // Each backoff step: travel past the deadline, run, expect the next attempt.
        $steps = [[61, 300], [301, 1800], [1801, 7200], [7201, 21600], [21601, null]];

        foreach ($steps as $i => [$travel, $next]) {
            Date::setTestNow(now()->addSeconds($travel));
            $this->runDispatch();

            $row = WebhookDelivery::where('integration_event_id', $event->id)->orderByDesc('attempt')->first();
            $this->assertSame($i + 2, $row->attempt);

            if ($next === null) {
                $this->assertSame(WebhookDelivery::STATUS_EXHAUSTED, $row->status);
                $this->assertNull($row->next_retry_at);
            } else {
                $this->assertSame(WebhookDelivery::STATUS_FAILED, $row->status);
                $this->assertLessThan(5, abs($row->next_retry_at->diffInRealSeconds(now()->addSeconds($next))));
            }
        }

        // Every endpoint is terminal: the event is stamped.
        $this->assertNotNull($event->fresh()->dispatched_at);

        // Exhausted stays exhausted: no seventh attempt, even long after.
        Date::setTestNow(now()->addHour());
        $this->runDispatch();
        $this->assertSame(6, WebhookDelivery::where('integration_event_id', $event->id)->count());
    }

    public function test_unreachable_endpoint_fails_and_retries(): void
    {
        $company = $this->company('unreachable');
        $this->endpoint($company, 'https://down.example.com/hooks');
        $event = $this->event($company);

        // One stub, flip-able: closure fakes merge into the factory, they never replace.
        $fail = true;
        Http::fake(function () use (&$fail) {
            if ($fail) {
                throw new RuntimeException('connect: connection refused');
            }

            return Http::response(['ok' => true], 200);
        });

        $this->runDispatch();
        $row = WebhookDelivery::where('integration_event_id', $event->id)->first();
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $row->status);
        $this->assertNull($row->http_status);
        $this->assertStringContainsString('connection refused', (string) $row->error);

        Date::setTestNow(now()->addSeconds(61));
        $fail = false;
        $this->runDispatch();

        $row = WebhookDelivery::where('integration_event_id', $event->id)->orderByDesc('attempt')->first();
        $this->assertSame(2, $row->attempt);
        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $row->status);
        $this->assertNotNull($event->fresh()->dispatched_at);
    }

    public function test_an_event_with_no_registered_endpoints_is_stamped_without_deliveries(): void
    {
        $company = $this->company('none');
        // A credential exists, but no endpoint is registered on it.
        ApiCredential::create([
            'company_id' => $company->id,
            'name' => 'api-only',
            'token_hash' => hash('sha256', Str::random(32)),
            'scopes' => ['read:packages'],
        ]);
        $event = $this->event($company);

        $this->runDispatch();

        $this->assertNotNull($event->fresh()->dispatched_at);
        $this->assertSame(0, WebhookDelivery::where('integration_event_id', $event->id)->count());
        Http::assertNothingSent();
    }

    public function test_inactive_credentials_and_blank_urls_are_not_endpoints(): void
    {
        $company = $this->company('inactive');
        $this->endpoint($company, 'https://off.example.com/hooks', extra: ['is_active' => false]);
        $this->endpoint($company, '   ');
        $event = $this->event($company);

        $this->runDispatch();

        $this->assertNotNull($event->fresh()->dispatched_at);
        $this->assertSame(0, WebhookDelivery::count());
        Http::assertNothingSent();
    }

    public function test_endpoint_url_policy(): void
    {
        $e = fn (?string $u): ?string => WebhookDispatcher::endpointError($u);

        $this->assertNull($e('https://hooks.example.com/x'));
        $this->assertSame('endpoint must use https', $e('http://hooks.example.com/x'));
        $this->assertSame('endpoint ip is not routable', $e('https://10.0.0.5/x'));
        $this->assertSame('endpoint ip is not routable', $e('https://172.16.3.4/x'));
        $this->assertSame('endpoint ip is not routable', $e('https://192.168.1.20/x'));
        $this->assertSame('endpoint ip is not routable', $e('https://127.0.0.1:8443/x'));
        $this->assertSame('endpoint ip is not routable', $e('https://169.254.169.254/latest/meta-data'));
        $this->assertSame('invalid endpoint url', $e('notaurl'));
        $this->assertSame('no endpoint registered', $e(null));
    }

    public function test_a_policy_violating_url_is_exhausted_without_any_request(): void
    {
        $company = $this->company('policy');
        $this->endpoint($company, 'http://insecure.example.com/hooks');
        $event = $this->event($company);

        $this->runDispatch();

        $row = WebhookDelivery::where('integration_event_id', $event->id)->first();
        $this->assertSame(WebhookDelivery::STATUS_EXHAUSTED, $row->status);
        $this->assertSame('endpoint must use https', $row->error);
        Http::assertNothingSent();
        $this->assertNotNull($event->fresh()->dispatched_at);
    }

    public function test_response_bodies_are_truncated_in_the_log(): void
    {
        $company = $this->company('trunc');
        $this->endpoint($company, 'https://chatty.example.com/hooks');
        $this->event($company);

        Http::fake(fn () => Http::response(str_repeat('x', 5000), 200));
        $this->runDispatch();

        $row = WebhookDelivery::orderBy('id')->first();
        $this->assertSame(2000, mb_strlen((string) $row->response_body));
    }

    public function test_the_test_command_fires_a_webhook_test_event(): void
    {
        $company = $this->company('testcmd');
        $ep = $this->endpoint($company, 'https://probe.example.com/hooks');

        Http::fake(fn () => Http::response(200));
        $this->assertSame(0, Artisan::call('webhooks:test', ['credential' => (string) $ep->id]));

        $event = IntegrationEvent::where('event_type', 'webhook.test')
            ->where('company_id', $company->id)
            ->firstOrFail();
        $row = WebhookDelivery::where('integration_event_id', $event->id)->firstOrFail();
        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $row->status);

        // Unknown credential fails cleanly.
        $this->assertSame(1, Artisan::call('webhooks:test', ['credential' => 'no-such-credential']));
    }

    public function test_replay_redelivers_an_exhausted_event_with_a_fresh_attempt(): void
    {
        $company = $this->company('replay');
        $this->endpoint($company, 'https://again.example.com/hooks');
        $event = $this->event($company);

        $fail = true;
        Http::fake(function () use (&$fail) {
            return $fail ? Http::response('nope', 500) : Http::response(200);
        });
        foreach ([0, 61, 301, 1801, 7201, 21601] as $offset) {
            Date::setTestNow(now()->addSeconds($offset));
            $this->runDispatch();
        }
        $this->assertSame(6, WebhookDelivery::where('integration_event_id', $event->id)->count());

        $fail = false;
        $this->assertSame(0, Artisan::call('webhooks:replay', ['event' => (string) $event->id]));

        $row = WebhookDelivery::where('integration_event_id', $event->id)->orderByDesc('attempt')->first();
        $this->assertSame(7, $row->attempt);
        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $row->status);
        $this->assertSame(7, WebhookDelivery::where('integration_event_id', $event->id)->count());
    }

    public function test_replay_of_an_event_without_endpoints_is_a_noop(): void
    {
        $company = $this->company('replaynone');
        $event = $this->event($company);

        $this->assertSame(0, Artisan::call('webhooks:replay', ['event' => (string) $event->id]));

        $this->assertSame(0, WebhookDelivery::count());
        Http::assertNothingSent();
    }

    public function test_a_dispatched_event_is_never_delivered_again(): void
    {
        $company = $this->company('once');
        $this->endpoint($company, 'https://once.example.com/hooks');
        $event = $this->event($company);

        Http::fake(fn () => Http::response(200));
        $this->runDispatch();
        $this->runDispatch();
        $this->runDispatch();

        $this->assertSame(1, WebhookDelivery::where('integration_event_id', $event->id)->count());
    }

    public function test_a_pending_row_left_by_a_crashed_run_is_reaped(): void
    {
        $company = $this->company('stale');
        $ep = $this->endpoint($company, 'https://stale.example.com/hooks');
        $event = $this->event($company);

        WebhookDelivery::create([
            'integration_event_id' => $event->id,
            'credential_id' => $ep->id,
            'attempt' => 1,
            'status' => WebhookDelivery::STATUS_PENDING,
            'updated_at' => now()->subMinutes(10),
        ]);

        Http::fake(fn () => Http::response(200));
        $this->runDispatch();

        $rows = WebhookDelivery::where('integration_event_id', $event->id)->orderBy('attempt')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $rows[0]->status);
        $this->assertStringContainsString('worker stopped', (string) $rows[0]->error);
        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $rows[1]->status);
        $this->assertSame(2, $rows[1]->attempt);
        $this->assertNotNull($event->fresh()->dispatched_at);
    }
}
