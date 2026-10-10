<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\IntegrationEvent;
use App\Models\Package;
use App\Models\StatusHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contract tests for the v1 write surface (docs/INTEGRATION-PLAN.md, slice 9):
 * POST /api/v1/packages registers expected cargo; PUT /api/v1/packages/{ref}
 * corrects it while it is still expected. Both ride the opt-in
 * write:packages scope, go through the same service layer as the portals,
 * and obey the trust boundary the whole API is built on: the company is
 * isolated, the journey is proved in the warehouse (status is never
 * writable), and every call — accepted or rejected — is audited.
 */
class ApiV1WriteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function companyNamed(string $suffix): Company
    {
        $name = 'Write API Test Co '.$suffix;

        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$suffix,
            'contact_name' => 'C',
            'contact_email' => $suffix.'-wapi@carrier.test',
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

    private function importer(Company $company, string $code, string $tag): \App\Models\Customer
    {
        return \App\Models\Customer::create([
            'company_id' => $company->id,
            'customer_code' => $code,
            'name' => 'WA Customer '.$tag,
            'phone' => '+233 24 000 '.substr(hash('crc32', 'wa-'.$tag), -4),
            'location' => 'Accra',
            'is_active' => true,
        ]);
    }

    /** A fixture package created directly (not via the API) for clash/idempotency cases. */
    private function packageFor(Company $company, ?\App\Models\Customer $customer, string $tracking, string $status = 'package_expected'): Package
    {
        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer?->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'WA-INT-'.Str::upper(Str::substr($tracking, 0, 4)),
            'courier_tracking_number' => $tracking,
            'shipping_mark' => 'WA(654321)',
            'description' => 'WA fixture cargo',
            'expected_quantity' => 1,
            'current_status' => $status,
            'shipping_method' => 'sea',
        ]);
    }

    private function registrationPayload(string $customerCode, string $tracking): array
    {
        return [
            'customer_code' => $customerCode,
            'courier_tracking_number' => $tracking,
            'shipping_method' => 'air',
            'description' => 'WA registered cargo',
            'expected_quantity' => 2,
            'expected_weight' => 10.5,
        ];
    }

    public function test_a_write_credential_registers_expected_cargo(): void
    {
        $company = $this->companyNamed('reg');
        $importer = $this->importer($company, 'C-WR-1', 'reg');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $response = $this->postJson('/api/v1/packages', $this->registrationPayload('C-WR-1', 'WA1TRACK'), $this->presentToken($plain));

        $response->assertStatus(201);
        $response->assertJsonPath('data.tracking_number', 'WA1TRACK');
        $response->assertJsonPath('data.status', 'package_expected');
        $response->assertJsonPath('data.method', 'air');
        $response->assertJsonPath('data.quantity.expected', 2);
        // Decimal column: the payload carries the stored string ('10.50'),
        // so compare numerically, not by identity.
        $this->assertEqualsWithDelta(10.5, (float) $response->json('data.expected_weight_kg'), 0.001);

        $internalId = $response->json('data.internal_id');
        $this->assertNotEmpty($internalId);

        $package = Package::where('internal_package_id', $internalId)->first();
        $this->assertNotNull($package);
        $this->assertSame($company->id, $package->company_id);
        $this->assertSame($importer->id, $package->customer_id);
        $this->assertSame('WA registered cargo', $package->description);
        $this->assertSame('cartons', $package->quantity_unit);
        $this->assertSame($importer->currentShippingMark($company), $package->shipping_mark);

        // Same service layer as the portals: the registration is a normal
        // package, and the first status row is the one that emits the event.
        $this->assertDatabaseHas('status_histories', [
            'package_id' => $package->id,
            'previous_status' => null,
            'new_status' => 'package_expected',
            'source' => 'customer',
        ]);
        $this->assertDatabaseHas('integration_events', [
            'event_type' => 'package.status_changed',
            'package_id' => $package->id,
        ]);

        // And the call is audited like every other API call.
        $this->assertDatabaseHas('api_audit_log', [
            'credential_id' => ApiCredential::byToken($plain)?->id ?? null,
            'method' => 'POST',
            'path' => 'api/v1/packages',
            'outcome' => 'ok',
        ]);
    }

    public function test_a_read_only_credential_cannot_register(): void
    {
        $company = $this->companyNamed('ro');
        $importer = $this->importer($company, 'C-RO-1', 'ro');
        [, $plain] = ApiCredential::issue($company, 'Read client', ['read:packages']);

        $this->postJson('/api/v1/packages', $this->registrationPayload('C-RO-1', 'RO1TRACK'), $this->presentToken($plain))
            ->assertStatus(403)
            ->assertJson(['error' => 'insufficient_scope', 'required_scope' => 'write:packages']);

        $this->assertSame(0, Package::where('company_id', $company->id)->count());
    }

    public function test_registration_with_an_unknown_importer_is_a_404(): void
    {
        $company = $this->companyNamed('unk');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $this->postJson('/api/v1/packages', $this->registrationPayload('C-NOPE', 'UNK1TRACK'), $this->presentToken($plain))
            ->assertStatus(404);

        $this->assertSame(0, Package::where('company_id', $company->id)->count());
    }

    public function test_another_companys_importer_code_is_the_same_404(): void
    {
        $companyA = $this->companyNamed('iso-a');
        $this->importer($companyA, 'C-SHARED', 'isoa');
        $companyB = $this->companyNamed('iso-b');
        [, $plain] = ApiCredential::issue($companyB, 'WMS client', ['write:packages']);

        // The code exists — in another company. The answer must be the same
        // bare 404 as if it did not exist at all.
        $this->postJson('/api/v1/packages', $this->registrationPayload('C-SHARED', 'ISO1TRACK'), $this->presentToken($plain))
            ->assertStatus(404);

        $this->assertSame(0, Package::where('courier_tracking_number', 'ISO1TRACK')->count());
    }

    public function test_registration_validates_the_payload(): void
    {
        $company = $this->companyNamed('val');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $payload = $this->registrationPayload('C-VAL-1', 'VAL1TRACK');
        unset($payload['customer_code']);
        $this->postJson('/api/v1/packages', $payload, $this->presentToken($plain))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_code']);

        $payload = $this->registrationPayload('C-VAL-1', 'VAL1TRACK');
        $payload['shipping_method'] = 'train';
        $this->postJson('/api/v1/packages', $payload, $this->presentToken($plain))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['shipping_method']);

        $payload = $this->registrationPayload('C-VAL-1', 'VAL1TRACK');
        $payload['expected_quantity'] = 0;
        $this->postJson('/api/v1/packages', $payload, $this->presentToken($plain))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expected_quantity']);

        $this->assertSame(0, Package::where('company_id', $company->id)->count());
    }

    public function test_a_number_the_warehouse_already_holds_is_claimed(): void
    {
        $company = $this->companyNamed('clm');
        $importer = $this->importer($company, 'C-CLM-1', 'clm');
        $unowned = $this->packageFor($company, null, 'WAUNOWNED', 'received_verified_china');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $response = $this->postJson('/api/v1/packages', $this->registrationPayload('C-CLM-1', 'WAUNOWNED'), $this->presentToken($plain));

        $response->assertStatus(201);
        $response->assertJsonPath('data.internal_id', $unowned->internal_package_id);

        $fresh = $unowned->fresh();
        $this->assertSame($importer->id, $fresh->customer_id);
        // Already verified at the warehouse: the claim attributes it, it does
        // not move the status backwards.
        $this->assertSame('received_verified_china', $fresh->current_status);
    }

    public function test_registering_ones_own_cargo_again_is_idempotent(): void
    {
        $company = $this->companyNamed('idem');
        $importer = $this->importer($company, 'C-IDEM-1', 'idem');
        $existing = $this->packageFor($company, $importer, 'WAIDEM', 'package_expected');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $response = $this->postJson('/api/v1/packages', $this->registrationPayload('C-IDEM-1', 'WAIDEM'), $this->presentToken($plain));

        $response->assertOk(); // 200, not 201
        $response->assertJsonPath('data.internal_id', $existing->internal_package_id);
        $this->assertSame(1, Package::where('company_id', $company->id)->count());
    }

    public function test_a_tracking_number_owned_by_another_importer_is_a_409(): void
    {
        $company = $this->companyNamed('clash');
        $other = $this->importer($company, 'C-CLASH-B', 'clashb');
        $mine = $this->importer($company, 'C-CLASH-A', 'clasha');
        $this->packageFor($company, $other, 'WAOTHERS', 'package_expected');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $response = $this->postJson('/api/v1/packages', $this->registrationPayload('C-CLASH-A', 'WAOTHERS'), $this->presentToken($plain));

        $response->assertStatus(409)
            ->assertJson(['error' => 'tracking_number_conflict']);
        // The answer must not name whose cargo it is — that is not the
        // caller's business, and the number is enough to raise a query.
        $this->assertStringNotContainsString($other->name, json_encode($response->json()));
        $this->assertSame(1, Package::where('company_id', $company->id)->count());
    }

    public function test_a_write_credential_can_correct_an_expected_package(): void
    {
        $company = $this->companyNamed('corr');
        $importer = $this->importer($company, 'C-CORR-1', 'corr');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $created = $this->postJson('/api/v1/packages', $this->registrationPayload('C-CORR-1', 'WACORR'), $this->presentToken($plain))
            ->assertStatus(201)
            ->json('data.internal_id');

        $packageId = Package::where('internal_package_id', $created)->value('id');
        $eventsBefore = IntegrationEvent::where('package_id', $packageId)->count();

        $this->putJson("/api/v1/packages/{$created}", [
            'description' => 'Corrected by the WMS',
            'expected_weight' => 11.25,
        ], $this->presentToken($plain))
            ->assertOk()
            ->assertJsonPath('data.tracking_number', 'WACORR');

        $package = Package::where('internal_package_id', $created)->first();
        $this->assertSame('Corrected by the WMS', $package->description);
        $this->assertEquals(11.25, $package->expected_weight);
        $this->assertSame('air', $package->shipping_method); // untouched fields stay

        // The same audit line the portal writes for an importer's correction.
        $this->assertDatabaseHas('status_histories', [
            'package_id' => $package->id,
            'previous_status' => 'package_expected',
            'new_status' => 'package_expected',
            'location' => 'Customer API edit',
            'source' => 'customer',
        ]);

        // ...and, exactly like the portal's, an edit-audit row emits no event:
        // previous == new is not a change, and a correction must not pretend
        // the journey moved.
        $this->assertSame($eventsBefore, IntegrationEvent::where('package_id', $package->id)->count());
    }

    public function test_corrections_stop_once_the_warehouse_has_the_carton(): void
    {
        $company = $this->companyNamed('late');
        $importer = $this->importer($company, 'C-LATE-1', 'late');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $created = $this->postJson('/api/v1/packages', $this->registrationPayload('C-LATE-1', 'WALATE'), $this->presentToken($plain))
            ->assertStatus(201)
            ->json('data.internal_id');

        // The warehouse receives and verifies it.
        Package::where('internal_package_id', $created)->update(['current_status' => 'received_verified_china']);

        $this->putJson("/api/v1/packages/{$created}", ['description' => 'Too late'], $this->presentToken($plain))
            ->assertStatus(422);
    }

    public function test_correcting_an_unknown_reference_is_a_404(): void
    {
        $company = $this->companyNamed('ref');
        $importer = $this->importer($company, 'C-REF-1', 'ref');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $this->putJson('/api/v1/packages/WA-MISSING', ['description' => 'x'], $this->presentToken($plain))
            ->assertStatus(404);
    }

    public function test_correcting_another_companys_package_is_the_same_404(): void
    {
        $companyA = $this->companyNamed('xco-a');
        $importerA = $this->importer($companyA, 'C-XCO-A', 'xcoca');
        $target = $this->packageFor($companyA, $importerA, 'WAXCO', 'package_expected');

        $companyB = $this->companyNamed('xco-b');
        [, $plainB] = ApiCredential::issue($companyB, 'WMS client', ['write:packages']);

        // Foreign reference: the bare 404, no "exists but not yours".
        $this->putJson("/api/v1/packages/{$target->internal_package_id}", ['description' => 'x'], $this->presentToken($plainB))
            ->assertStatus(404);

        // ...and the package is untouched.
        $this->assertSame('WA fixture cargo', $target->fresh()->description);
    }

    public function test_a_corrected_tracking_number_must_stay_unique_in_the_company(): void
    {
        $company = $this->companyNamed('uniq');
        $mine = $this->importer($company, 'C-UNIQ-A', 'uniqa');
        $other = $this->importer($company, 'C-UNIQ-B', 'uniqb');
        $taken = $this->packageFor($company, $other, 'WATAKEN', 'package_expected');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $created = $this->postJson('/api/v1/packages', $this->registrationPayload('C-UNIQ-A', 'WAUNIQ'), $this->presentToken($plain))
            ->assertStatus(201)
            ->json('data.internal_id');

        $this->putJson("/api/v1/packages/{$created}", ['courier_tracking_number' => 'WATAKEN '], $this->presentToken($plain))
            ->assertStatus(422); // trimmed before the clash check, like the portal

        $this->assertSame('WAUNIQ', Package::where('internal_package_id', $created)->value('courier_tracking_number'));
        $this->assertNotNull($taken->fresh());
    }

    public function test_a_correction_needs_at_least_one_field(): void
    {
        $company = $this->companyNamed('empty');
        $importer = $this->importer($company, 'C-EMPTY-1', 'empty');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $created = $this->postJson('/api/v1/packages', $this->registrationPayload('C-EMPTY-1', 'WAEMPTY'), $this->presentToken($plain))
            ->assertStatus(201)
            ->json('data.internal_id');

        $this->putJson("/api/v1/packages/{$created}", [], $this->presentToken($plain))
            ->assertStatus(422)
            ->assertJson(['error' => 'no_fields']);
    }

    public function test_status_is_never_writable_even_when_the_fields_are_sent(): void
    {
        $company = $this->companyNamed('stat');
        $importer = $this->importer($company, 'C-STAT-1', 'stat');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $created = $this->postJson('/api/v1/packages', $this->registrationPayload('C-STAT-1', 'WASTAT'), $this->presentToken($plain))
            ->assertStatus(201)
            ->json('data.internal_id');

        // A caller that sends current_status is not trusted for it: the field
        // is not in the writable set, so it is ignored, not applied.
        $this->putJson("/api/v1/packages/{$created}", [
            'description' => 'A real correction',
            'current_status' => 'delivered',
        ], $this->presentToken($plain))
            ->assertOk()
            ->assertJsonPath('data.status', 'package_expected');

        $this->assertSame('package_expected', Package::where('internal_package_id', $created)->value('current_status'));
        $this->assertSame('A real correction', Package::where('internal_package_id', $created)->value('description'));
    }

    public function test_rejected_writes_are_audited_like_every_other_call(): void
    {
        $company = $this->companyNamed('aud');
        $importer = $this->importer($company, 'C-AUD-1', 'aud');
        [, $plain] = ApiCredential::issue($company, 'WMS client', ['write:packages']);

        $this->postJson('/api/v1/packages', $this->registrationPayload('C-NOPE-AUD', 'WA-AUD-1'), $this->presentToken($plain))
            ->assertStatus(404);

        $this->putJson('/api/v1/packages/WA-AUD-404', ['description' => 'x'], $this->presentToken($plain))
            ->assertStatus(404);

        $credential = ApiCredential::byToken($plain);
        $this->assertDatabaseHas('api_audit_log', ['credential_id' => $credential->id, 'method' => 'POST', 'outcome' => 'not_found']);
        $this->assertDatabaseHas('api_audit_log', ['credential_id' => $credential->id, 'method' => 'PUT', 'outcome' => 'not_found']);
    }
}
