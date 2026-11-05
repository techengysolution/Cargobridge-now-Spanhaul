<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\IntegrationEvent;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\IntegrationEventService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Slice 5 of customer integration: the owner portal page where the operator
 * registers a company's webhook endpoint (URL + one-time secret), fires a
 * signed test event, and replays events. All delivery semantics already have
 * their own dispatcher tests; these tests cover the owner-facing surface:
 * who may touch what, the once-only secret, the URL policy, and the
 * flash-driven feedback loop.
 */
class OwnerCompanyIntegrationTest extends TestCase
{
    use \Tests\Concerns\ResolvesExampleHostsPublicly;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        return User::factory()->create([
            'role' => 'system_admin',
            'company_id' => null,
            'is_active' => true,
        ]);
    }

    private function company(string $name = 'Hook Carrier'): Company
    {
        return Company::create([
            'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4),
            'contact_name' => 'H', 'contact_email' => Str::random(5).'@carrier.test', 'contact_phone' => '+233 20 000 5555',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    private function credential(Company $company, string $name = 'Main integration'): ApiCredential
    {
        [$credential] = ApiCredential::issue($company, $name, ['read:packages', 'read:statuses']);

        return $credential;
    }

    private function page(Company $company): string
    {
        return $this->ownerHost('/companies/'.$company->id.'/integrations');
    }

    private function ownerHost(string $path): string
    {
        return 'http://'.config('portals.owner_domain').$path;
    }

    private function giveEndpoint(ApiCredential $credential, string $secretSuffix = ''): void
    {
        $suffix = $secretSuffix !== '' ? $secretSuffix : str_repeat('ab', 24);

        $credential->forceFill([
            'webhook_url' => 'https://hooks.example.com/spanhaul',
            'webhook_secret' => 'whsec_'.$suffix,
        ])->save();
    }

    public function test_owner_can_open_the_company_integration_page(): void
    {
        $company = $this->company();
        $this->giveEndpoint($this->credential($company), str_repeat('beef', 6));

        $response = $this->actingAs($this->owner())
            ->get($this->page($company));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Companies/Integration')
                ->where('company.id', $company->id)
                ->where('credentials.0.name', 'Main integration')
                ->where('credentials.0.webhook_url', 'https://hooks.example.com/spanhaul')
                ->where('credentials.0.has_secret', true)
                ->where('credentials.0.secret_suffix', 'beef')
                ->where('credentials.0.last_delivery', null));

        // The plain secret must never leave the server, not even to its owner.
        $this->assertStringNotContainsString('whsec_'.str_repeat('beef', 6), $response->getContent());
    }

    public function test_a_company_admin_cannot_open_the_integration_page(): void
    {
        $company = $this->company();
        $admin = User::factory()->create([
            'role' => 'company_admin',
            'company_id' => $company->id,
            'is_active' => true,
        ]);

        // The identity layer refuses a company user on the owner host before
        // the permission middleware even runs: signed out at the console's
        // address, never served there (same contract as MultiPortalAccessTest).
        $this->actingAs($admin)
            ->get($this->page($company))
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');
    }

    public function test_registering_an_endpoint_shows_the_secret_exactly_once(): void
    {
        $owner = $this->owner();
        $company = $this->company();
        $credential = $this->credential($company);
        $this->assertNull($credential->webhook_secret);

        $this->actingAs($owner)
            ->from($this->page($company))
            ->put($this->page($company).'/endpoint', [
                'credential_id' => $credential->id,
                'webhook_url' => 'https://hooks.example.com/spanhaul',
            ])
            ->assertRedirect($this->page($company))
            ->assertSessionHas('success')
            ->assertSessionHas('integration_secret');

        $credential->refresh();
        $this->assertSame('https://hooks.example.com/spanhaul', $credential->webhook_url);
        $this->assertMatchesRegularExpression('/^whsec_[0-9a-f]{48}$/', $credential->webhook_secret);
        $secret = $credential->webhook_secret;

        // First render after the redirect shows it; the next render is bare.
        $this->actingAs($owner)
            ->get($this->page($company))
            ->assertInertia(fn (Assert $page) => $page->where('integration_secret', $secret));

        $this->actingAs($owner)
            ->get($this->page($company))
            ->assertInertia(fn (Assert $page) => $page->where('integration_secret', null));
    }

    public function test_endpoint_url_policy_is_enforced_at_registration(): void
    {
        $owner = $this->owner();
        $company = $this->company();
        $credential = $this->credential($company);

        foreach (['http://hooks.example.com/spanhaul', 'https://10.0.0.5/hook', 'https://192.168.1.10/hook'] as $bad) {
            $this->actingAs($owner)
                ->from($this->page($company))
                ->put($this->page($company).'/endpoint', [
                    'credential_id' => $credential->id,
                    'webhook_url' => $bad,
                ])
                ->assertSessionHas('error');
            $this->assertNull($credential->refresh()->webhook_url, "expected {$bad} to be rejected");
        }
    }

    public function test_saving_a_blank_url_deregisters_and_retires_the_secret(): void
    {
        $owner = $this->owner();
        $company = $this->company();
        $credential = $this->credential($company);
        $this->giveEndpoint($credential);

        $this->actingAs($owner)
            ->from($this->page($company))
            ->put($this->page($company).'/endpoint', [
                'credential_id' => $credential->id,
                'webhook_url' => '',
            ])
            ->assertSessionHas('success');

        $credential->refresh();
        $this->assertNull($credential->webhook_url);
        $this->assertNull($credential->webhook_secret);
    }

    public function test_a_credential_of_another_company_cannot_be_touched(): void
    {
        $company = $this->company();
        $otherCredential = $this->credential($this->company('Other Carrier'));

        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->put($this->page($company).'/endpoint', [
                'credential_id' => $otherCredential->id,
                'webhook_url' => 'https://hooks.example.com/spanhaul',
            ])
            ->assertNotFound();

        $this->assertNull($otherCredential->refresh()->webhook_url);
    }

    public function test_test_event_is_signed_and_delivered(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $company = $this->company();
        $credential = $this->credential($company);
        $this->giveEndpoint($credential);

        $this->actingAs($this->owner())
            ->post($this->page($company).'/test', ['credential_id' => $credential->id])
            ->assertSessionHas('success');

        Http::assertSent(function ($request) use ($credential): bool {
            $signature = (string) ($request->header('X-Spanhaul-Signature')[0] ?? '');
            $timestamp = (string) ($request->header('X-Spanhaul-Timestamp')[0] ?? '');

            return $timestamp !== ''
                && hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), $credential->webhook_secret), $signature);
        });

        $this->assertSame(1, IntegrationEvent::where('company_id', $company->id)->where('event_type', 'webhook.test')->count());

        $delivery = WebhookDelivery::first();
        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $delivery?->status);
        $this->assertSame(200, $delivery?->http_status);
    }

    public function test_test_event_without_an_endpoint_fails_cleanly(): void
    {
        Http::fake();

        $company = $this->company();
        $credential = $this->credential($company); // no endpoint

        $this->actingAs($this->owner())
            ->post($this->page($company).'/test', ['credential_id' => $credential->id])
            ->assertSessionHas('error');

        $this->assertSame(0, IntegrationEvent::where('company_id', $company->id)->count());
        Http::assertNothingSent();
    }

    public function test_replay_resends_the_event_and_appends_a_new_attempt(): void
    {
        Http::fake(['*' => Http::response(200)]);

        $company = $this->company();
        $this->giveEndpoint($this->credential($company));

        $event = app(IntegrationEventService::class)->publish(
            'package.status_changed',
            $company->id,
            idempotencyKey: 'replay-test-1',
            payload: ['internal_id' => 'PKG-REPLAY', 'status' => 'in_transit'],
        );

        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->post($this->page($company).'/events/'.$event->id.'/replay')
            ->assertSessionHas('success');

        $delivery = WebhookDelivery::where('integration_event_id', $event->id)->first();
        $this->assertNotNull($delivery);
        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, $delivery->status);
        $this->assertSame('package.status_changed', $delivery->event?->event_type);
    }

    public function test_replay_with_no_endpoints_says_so_honestly(): void
    {
        Http::fake();

        $company = $this->company();
        $this->credential($company); // exists but has no endpoint
        $event = app(IntegrationEventService::class)->publish(
            'package.status_changed',
            $company->id,
            idempotencyKey: 'replay-empty-1',
            payload: ['internal_id' => 'PKG-EMPTY'],
        );

        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->post($this->page($company).'/events/'.$event->id.'/replay')
            ->assertSessionHas('success', 'Event #'.$event->id.' has no active endpoints — nothing was sent.');

        $this->assertSame(0, WebhookDelivery::count());
        Http::assertNothingSent();
    }

    public function test_a_company_cannot_replay_another_companys_event(): void
    {
        $company = $this->company();
        $otherEvent = app(IntegrationEventService::class)->publish(
            'package.status_changed',
            $this->company('Other Carrier')->id,
            idempotencyKey: 'replay-other-1',
            payload: ['internal_id' => 'PKG-OTHER'],
        );

        $this->actingAs($this->owner())
            ->post($this->page($company).'/events/'.$otherEvent->id.'/replay')
            ->assertNotFound();

        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_rotating_the_secret_changes_the_signature(): void
    {
        $sent = [];
        Http::fake(['*' => function ($request) use (&$sent) {
            $sent[] = $request;

            return Http::response(200);
        }]);

        $owner = $this->owner();
        $company = $this->company();
        $credential = $this->credential($company);
        $this->giveEndpoint($credential, str_repeat('11', 24));
        $oldSecret = $credential->webhook_secret;

        $this->actingAs($owner)
            ->post($this->page($company).'/test', ['credential_id' => $credential->id])
            ->assertSessionHas('success');

        $this->actingAs($owner)
            ->from($this->page($company))
            ->put($this->page($company).'/endpoint', [
                'credential_id' => $credential->id,
                'webhook_url' => 'https://hooks.example.com/spanhaul',
                'rotate_secret' => true,
            ])
            ->assertSessionHas('integration_secret');

        $credential->refresh();
        $newSecret = $credential->webhook_secret;
        $this->assertNotSame($oldSecret, $newSecret);

        $this->actingAs($owner)
            ->post($this->page($company).'/test', ['credential_id' => $credential->id])
            ->assertSessionHas('success');

        $this->assertCount(2, $sent);

        // The first request was signed with the old secret only; the second
        // with the new one only.
        $oldTimestamp = (string) ($sent[0]->header('X-Spanhaul-Timestamp')[0] ?? '');
        $oldSignature = (string) ($sent[0]->header('X-Spanhaul-Signature')[0] ?? '');
        $this->assertSame('sha256='.hash_hmac('sha256', $oldTimestamp.'.'.$sent[0]->body(), $oldSecret), $oldSignature);
        $this->assertNotSame('sha256='.hash_hmac('sha256', $oldTimestamp.'.'.$sent[0]->body(), $newSecret), $oldSignature);

        $newTimestamp = (string) ($sent[1]->header('X-Spanhaul-Timestamp')[0] ?? '');
        $newSignature = (string) ($sent[1]->header('X-Spanhaul-Signature')[0] ?? '');
        $this->assertSame('sha256='.hash_hmac('sha256', $newTimestamp.'.'.$sent[1]->body(), $newSecret), $newSignature);
    }
}
