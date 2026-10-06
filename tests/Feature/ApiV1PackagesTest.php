<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiAuditLogEntry;
use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contract tests for /api/v1/packages (docs/INTEGRATION-PLAN.md, slice 1).
 *
 * These pin down the promises a customer system is allowed to build on:
 * authentication is a per-company Bearer credential; a company can only
 * ever see its own packages; a reference belonging to another company is
 * indistinguishable from a reference that does not exist; the payload
 * never carries more than the public tracking page shows; and every call —
 * accepted or rejected — leaves a row in api_audit_log.
 */
class ApiV1PackagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function companyNamed(string $suffix): Company
    {
        $name = 'Integration Test Co '.$suffix;

        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$suffix,
            'contact_name' => 'C',
            'contact_email' => $suffix.'-it@carrier.test',
            'contact_phone' => '+233 20 000 0'.$suffix[0],
            'status' => 'active',
            'plan' => 'pilot',
            'staff_limit' => 5,
            'activated_at' => now(),
        ]);
    }

    private function presentToken(string $plain): array
    {
        return ['Authorization' => 'Bearer '.$plain];
    }

    private function packageFor(Company $company, string $status = 'in_transit', string $method = 'air', string $tag = '1'): Package
    {
        $customer = \App\Models\Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-IT-'.Str::upper($tag),
            'name' => 'IT Customer '.$tag,
            'phone' => '+233 24 000 '.substr(hash('crc32', 'it-'.$tag), -4),
            'location' => 'Accra',
            'is_active' => true,
        ]);

        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'IT-'.$tag.'-INT',
            'courier_tracking_number' => 'IT'.$tag.'TRACK',
            'shipping_mark' => 'IT('.Str::random(6).')',
            'description' => 'IT fixture cargo',
            'expected_quantity' => 2,
            'received_quantity' => 2,
            'actual_weight' => 12.5,
            'length_cm' => 60,
            'width_cm' => 40,
            'height_cm' => 35,
            'current_status' => $status,
            'shipping_method' => $method,
            'received_at' => now(),
            'internal_notes' => 'SENSITIVE internal note that must never leave the API',
            'customer_notes' => 'SENSITIVE customer note that must never leave the API',
            'declared_value' => 9999.0,
            'supplier' => 'SENSITIVE supplier name',
        ]);
    }

    public function test_it_rejects_requests_without_a_bearer_token(): void
    {
        $this->getJson('/api/v1/packages')
            ->assertStatus(401)
            ->assertJson(['error' => 'unauthenticated']);
    }

    public function test_it_rejects_an_unknown_token(): void
    {
        $this->getJson('/api/v1/packages', $this->presentToken('sh_live_does_not_exist'))
            ->assertStatus(401)
            ->assertJson(['error' => 'unauthenticated']);

        $this->assertDatabaseHas('api_audit_log', ['outcome' => 'unauthenticated', 'credential_id' => null]);
    }

    public function test_it_rejects_a_deactivated_credential(): void
    {
        $company = $this->companyNamed('deact');
        [$credential, $plain] = ApiCredential::issue($company, 'Retired client', ['read:packages']);
        $credential->forceFill(['is_active' => false])->save();

        $this->getJson('/api/v1/packages', $this->presentToken($plain))
            ->assertStatus(403)
            ->assertJson(['error' => 'inactive']);
    }

    public function test_it_rejects_a_credential_without_the_scope(): void
    {
        $company = $this->companyNamed('noscope');
        // Granted a scope that does not exist yet — proves existence is not
        // entitlement; only the named scope opens the route.
        [$credential, $plain] = ApiCredential::issue($company, 'No packages client', ['read:invoices']);

        $this->getJson('/api/v1/packages', $this->presentToken($plain))
            ->assertStatus(403)
            ->assertJson(['error' => 'insufficient_scope', 'required_scope' => 'read:packages']);
    }

    public function test_it_lists_only_its_own_company_packages(): void
    {
        $mine = $this->companyNamed('mine');
        $theirs = $this->companyNamed('theirs');
        $a = $this->packageFor($mine, tag: 'A');
        $b = $this->packageFor($mine, tag: 'B');
        $foreign = $this->packageFor($theirs, tag: 'X');

        [$credential, $plain] = ApiCredential::issue($mine, 'Test client', ['read:packages']);
        $response = $this->getJson('/api/v1/packages?per_page=100', $this->presentToken($plain))->assertOk()->json();

        $ids = collect($response['data'])->pluck('internal_id')->all();
        $this->assertSame([$b->internal_package_id, $a->internal_package_id], $ids);
        $this->assertNotContains($foreign->internal_package_id, $ids);
        $this->assertStringNotContainsString($foreign->courier_tracking_number, json_encode($response));
        $this->assertSame(2, $response['meta']['total']);
    }

    public function test_it_filters_by_status_and_by_method(): void
    {
        $company = $this->companyNamed('filter');
        $this->packageFor($company, 'in_transit', 'air', 'F1');
        $this->packageFor($company, 'in_transit', 'sea', 'F2');
        $this->packageFor($company, 'delivered', 'air', 'F3');

        [$credential, $plain] = ApiCredential::issue($company, 'Test client', ['read:packages']);

        $byStatus = $this->getJson('/api/v1/packages?status=in_transit', $this->presentToken($plain))
            ->assertOk()
            ->json();
        $this->assertCount(2, $byStatus['data']);

        $byMethod = $this->getJson('/api/v1/packages?method=sea', $this->presentToken($plain))
            ->assertOk()
            ->json();
        $this->assertCount(1, $byMethod['data']);
        $this->assertSame('IT-F2-INT', $byMethod['data'][0]['internal_id']);
    }

    public function test_it_shows_a_package_by_internal_id_and_by_tracking_number(): void
    {
        $company = $this->companyNamed('lookup');
        $package = $this->packageFor($company, 'ready_for_collection', 'air', 'L1');

        [$credential, $plain] = ApiCredential::issue($company, 'Test client', ['read:packages']);
        $headers = $this->presentToken($plain);

        $byInternal = $this->getJson('/api/v1/packages/'.$package->internal_package_id, $headers)
            ->assertOk()
            ->json('data');
        $this->assertSame($package->courier_tracking_number, $byInternal['tracking_number']);

        $byTracking = $this->getJson('/api/v1/packages/'.$package->courier_tracking_number, $headers)
            ->assertOk()
            ->json('data');
        $this->assertSame($package->internal_package_id, $byTracking['internal_id']);
        $this->assertSame($package->shipping_mark, $byTracking['shipping_mark']);
    }

    public function test_a_reference_from_another_company_is_indistinguishable_from_a_missing_one(): void
    {
        $mine = $this->companyNamed('iso1');
        $theirs = $this->companyNamed('iso2');
        $foreign = $this->packageFor($theirs, tag: 'SECRET');

        [$credential, $plain] = ApiCredential::issue($mine, 'Test client', ['read:packages']);
        $headers = $this->presentToken($plain);

        $this->getJson('/api/v1/packages/'.$foreign->internal_package_id, $headers)->assertNotFound();
        $this->getJson('/api/v1/packages/'.$foreign->courier_tracking_number, $headers)->assertNotFound();
        $this->getJson('/api/v1/packages/IT-NOPE-INT', $headers)->assertNotFound();
    }

    public function test_the_payload_never_exposes_internal_fields(): void
    {
        $company = $this->companyNamed('safe');
        $this->packageFor($company, tag: 'S1');

        [$credential, $plain] = ApiCredential::issue($company, 'Test client', ['read:packages']);
        $response = $this->getJson('/api/v1/packages?per_page=100', $this->presentToken($plain))->assertOk();
        $payload = $response->json('data.0');

        foreach (['internal_notes', 'customer_notes', 'declared_value', 'supplier', 'description', 'customer_id', 'received_by', 'secure_token'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $payload, $forbidden.' leaked into the API payload');
        }

        // And the actual sensitive text, if any key name changed, would be
        // caught by the raw body scan.
        $this->assertStringNotContainsString('SENSITIVE', $response->getContent(), 'sensitive content leaked into the API payload');
    }

    public function test_every_call_leaves_an_audit_row(): void
    {
        $company = $this->companyNamed('audit');
        $this->packageFor($company, tag: 'A1');
        [$credential, $plain] = ApiCredential::issue($company, 'Test client', ['read:packages']);

        $this->getJson('/api/v1/packages', $this->presentToken($plain))->assertOk();
        $this->getJson('/api/v1/packages/IT-A1-INT', $this->presentToken($plain))->assertOk();
        $this->getJson('/api/v1/packages', $this->presentToken('sh_live_wrong'))->assertStatus(401);

        $rows = ApiAuditLogEntry::query()
            ->where('company_id', $company->id)
            ->orWhereNull('credential_id')
            ->orderBy('id')
            ->get();

        $this->assertSame(3, $rows->count());
        $this->assertSame('ok', $rows[0]->outcome);
        $this->assertSame('api/v1/packages', $rows[0]->path);
        $this->assertSame(200, $rows[0]->status);
        $this->assertSame($credential->id, $rows[0]->credential_id);
        $this->assertSame('ok', $rows[1]->outcome);
        $this->assertSame('api/v1/packages/IT-A1-INT', $rows[1]->path);
        $this->assertSame('unauthenticated', $rows[2]->outcome);
        $this->assertNull($rows[2]->credential_id);
    }
}
