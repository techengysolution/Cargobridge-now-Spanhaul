<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiAuditLogEntry;
use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\User;
use App\Services\IntegrationEventService;
use App\Services\WebhookDispatcher;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Slice 6 of customer integration: the onboarding kit. Issuing and revoking
 * API credentials from the owner console (the portal twin of
 * api:credentials:create), and the private per-customer integration docs page.
 * Delivery semantics belong to the dispatcher tests; here the contract is the
 * operator surface: who may issue, the once-only token, soft revocation, and
 * the docs page that never leaks and never gets indexed.
 */
class OwnerCredentialManagementTest extends TestCase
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

    private function company(string $name = 'Kit Carrier'): Company
    {
        return Company::create([
            'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4),
            'contact_name' => 'K', 'contact_email' => Str::random(5).'@carrier.test', 'contact_phone' => '+233 20 000 5555',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    private function page(Company $company): string
    {
        return $this->ownerHost('/companies/'.$company->id.'/integrations');
    }

    private function ownerHost(string $path): string
    {
        return 'http://'.config('portals.owner_domain').$path;
    }

    /**
     * Issue a credential through the console and return the plain token from
     * the one-time flash (the only place it exists outside the customer's
     * hands).
     */
    private function issue(Company $company, string $name = 'Demo ERP', array $scopes = ['read:packages', 'read:statuses']): array
    {
        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->post($this->page($company).'/credentials', ['name' => $name, 'scopes' => $scopes])
            ->assertSessionHas('success')
            ->assertSessionHas('credential_token');

        $token = (string) $this->app['session.store']->get('credential_token');
        $credential = ApiCredential::where('company_id', $company->id)->where('name', $name)->firstOrFail();

        return [$credential, $token];
    }

    public function test_owner_can_issue_a_credential_and_is_shown_the_token_exactly_once(): void
    {
        $owner = $this->owner();
        $company = $this->company();

        $this->actingAs($owner)
            ->from($this->page($company))
            ->post($this->page($company).'/credentials', [
                'name' => 'Demo ERP',
                'scopes' => ['read:packages', 'read:statuses'],
            ])
            ->assertRedirect($this->page($company))
            ->assertSessionHas('success')
            ->assertSessionHas('credential_token');

        $token = (string) $this->app['session.store']->get('credential_token');
        $this->assertMatchesRegularExpression('/^sh_live_[0-9a-f]{48}$/', $token);

        $credential = ApiCredential::where('company_id', $company->id)->where('name', 'Demo ERP')->firstOrFail();
        $this->assertTrue($credential->is_active);
        $this->assertSame(['read:packages', 'read:statuses'], $credential->scopes);
        $this->assertSame(hash('sha256', $token), $credential->token_hash);
        // The plain token never lives in the database.
        $this->assertStringNotContainsString($token, (string) $credential->fresh());

        // First render after the redirect shows it; the next render is bare.
        $this->actingAs($owner)
            ->get($this->page($company))
            ->assertInertia(fn (Assert $page) => $page->where('credential_token', $token));

        $this->actingAs($owner)
            ->get($this->page($company))
            ->assertInertia(fn (Assert $page) => $page->where('credential_token', null));
    }

    public function test_issueing_with_an_unknown_scope_is_rejected(): void
    {
        $company = $this->company();

        // read:telemetry is not in ApiCredential::SCOPES (write:packages is,
        // since slice 9, and is asserted issuable below).
        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->post($this->page($company).'/credentials', [
                'name' => 'Bad ERP',
                'scopes' => ['read:telemetry'],
            ])
            ->assertSessionHasErrors(['scopes.0']);

        $this->assertSame(0, ApiCredential::where('company_id', $company->id)->count());
    }

    public function test_issueing_without_any_scope_is_rejected(): void
    {
        $company = $this->company();

        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->post($this->page($company).'/credentials', [
                'name' => 'No-Read ERP',
                'scopes' => [],
            ])
            ->assertSessionHasErrors(['scopes']);

        $this->assertSame(0, ApiCredential::where('company_id', $company->id)->count());
    }

    public function test_a_company_admin_cannot_issue_credentials(): void
    {
        $company = $this->company();
        $admin = User::factory()->create([
            'role' => 'company_admin',
            'company_id' => $company->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post($this->page($company).'/credentials', ['name' => 'Sneaky ERP', 'scopes' => ['read:packages']])
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');

        $this->assertSame(0, ApiCredential::where('company_id', $company->id)->count());
    }

    public function test_a_revoked_credential_stops_working_immediately(): void
    {
        $company = $this->company();
        [$credential, $token] = $this->issue($company);

        $this->actingAs($this->owner())
            ->from($this->page($company))
            ->post($this->page($company).'/credentials/'.$credential->id.'/revoke')
            ->assertSessionHas('success');

        $this->assertFalse($credential->refresh()->is_active);

        // The API refuses it at once, and the refusal is audited.
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/packages')
            ->assertForbidden()
            ->assertJsonPath('error', 'inactive');

        $this->assertDatabaseHas('api_audit_log', ['credential_id' => $credential->id]);
    }

    public function test_revoke_of_another_companys_credential_is_a_404(): void
    {
        $company = $this->company();
        $foreign = ApiCredential::issue($this->company('Other Carrier'), 'Foreign ERP', ['read:packages'])[0];

        $this->actingAs($this->owner())
            ->post($this->page($company).'/credentials/'.$foreign->id.'/revoke')
            ->assertNotFound();

        $this->assertTrue($foreign->refresh()->is_active);
    }

    public function test_a_revoked_credential_stops_receiving_webhooks(): void
    {
        Http::fake(['*' => Http::response(200)]);

        $company = $this->company();
        [$credential, $token] = $this->issue($company);
        $credential->forceFill([
            'webhook_url' => 'https://hooks.example.com/spanhaul',
            'webhook_secret' => 'whsec_'.str_repeat('cd', 24),
        ])->save();

        $first = app(IntegrationEventService::class)->publish(
            'package.status_changed', $company->id,
            idempotencyKey: 'cred-mgmt-first', payload: ['internal_id' => 'PKG-CM1', 'status' => 'in_transit'],
        );

        // dispatchEvent, not dispatchDue: the seeder leaves its own event
        // backlog in the queue, and a limited sweep could starve this one.
        app(WebhookDispatcher::class)->dispatchEvent($first);
        $this->assertSame(1, \App\Models\WebhookDelivery::where('integration_event_id', $first->id)->count());

        // Revoke, then a new event must not reach the dead endpoint.
        $this->actingAs($this->owner())
            ->post($this->page($company).'/credentials/'.$credential->id.'/revoke')
            ->assertSessionHas('success');

        $second = app(IntegrationEventService::class)->publish(
            'package.status_changed', $company->id,
            idempotencyKey: 'cred-mgmt-second', payload: ['internal_id' => 'PKG-CM2', 'status' => 'in_transit'],
        );

        $attempts = app(WebhookDispatcher::class)->dispatchEvent($second);
        $this->assertSame(0, $attempts);
        $this->assertSame(0, \App\Models\WebhookDelivery::where('integration_event_id', $second->id)->count());
        // Nothing was owed anymore: the event is stamped dispatched, not stuck.
        $this->assertNotNull($second->refresh()->dispatched_at);
    }

    public function test_the_integration_docs_page_renders_for_an_active_company(): void
    {
        $company = $this->company();

        $response = $this->get('https://'.config('portals.legacy_domain').'/partners/integration/'.$company->slug);

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketing/IntegrationDocs')
                ->where('company.name', $company->name)
                ->where('apiBase', 'https://spanhaul.techengysolutions.com/api/v1'));

        // Private by design: never indexed.
        $this->assertStringContainsString('noindex', $response->getContent());
    }

    public function test_the_docs_page_404s_for_an_unknown_company(): void
    {
        $this->get('https://'.config('portals.legacy_domain').'/partners/integration/does-not-exist-123')
            ->assertNotFound();
    }

    public function test_the_docs_page_404s_for_an_inactive_company(): void
    {
        $company = $this->company();
        $company->forceFill(['status' => 'suspended'])->save();

        $this->get('https://'.config('portals.legacy_domain').'/partners/integration/'.$company->slug)
            ->assertNotFound();
    }
}
