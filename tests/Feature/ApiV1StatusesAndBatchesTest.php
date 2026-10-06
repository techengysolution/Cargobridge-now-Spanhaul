<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\StatusHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contract tests for /api/v1 statuses and batches (slice 2).
 *
 * The promises pinned here: a package's status history comes back oldest
 * first and shows no staff identities; a shipment batch shows the schedule
 * and the vessel/flight/container references but never the office notes or
 * who created it; and both surfaces obey the same tenancy rule as packages
 * — a foreign reference is a plain 404.
 */
class ApiV1StatusesAndBatchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function companyNamed(string $suffix): Company
    {
        $name = 'Slice2 Test Co '.$suffix;

        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$suffix,
            'contact_name' => 'C',
            'contact_email' => $suffix.'-s2@carrier.test',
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

    /** @param  list<string>  $scopes */
    private function issue(Company $company, array $scopes): array
    {
        return ApiCredential::issue($company, 'Slice2 client', $scopes);
    }

    private function packageWithHistory(Company $company, string $tag): Package
    {
        $customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-S2-'.Str::upper($tag),
            'name' => 'S2 Customer '.$tag,
            'phone' => '+233 24 000 '.substr(hash('crc32', 's2-'.$tag), -4),
            'location' => 'Accra',
            'is_active' => true,
        ]);

        $package = Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'S2-'.$tag.'-INT',
            'courier_tracking_number' => 'S2'.$tag.'TRACK',
            'expected_quantity' => 1,
            'received_quantity' => 1,
            'current_status' => 'in_transit',
            'shipping_method' => 'air',
        ]);

        $history = [
            [null, 'package_expected', 'Customer registration', 'Registered online', now()->subDays(6)],
            ['package_expected', 'received_verified_china', 'Guangzhou Warehouse', 'All 1 carton present', now()->subDays(4)],
            ['received_verified_china', 'in_transit', 'In the air', 'Boarded flight TK 6492', now()->subDay()],
        ];

        foreach ($history as $i => [$from, $to, $location, $note, $at]) {
            StatusHistory::create([
                'company_id' => $company->id,
                'package_id' => $package->id,
                'previous_status' => $from,
                'new_status' => $to,
                'location' => $location,
                'note' => $note,
                'created_at' => $at,
            ]);
        }

        return $package;
    }

    public function test_it_rejects_status_lookup_without_the_statuses_scope(): void
    {
        $company = $this->companyNamed('noscope');
        $package = $this->packageWithHistory($company, 'NS');
        // read:packages is granted, read:statuses is not.
        [, $plain] = $this->issue($company, ['read:packages']);

        $this->getJson('/api/v1/packages/'.$package->internal_package_id.'/statuses', $this->presentToken($plain))
            ->assertStatus(403)
            ->assertJson(['error' => 'insufficient_scope', 'required_scope' => 'read:statuses']);
    }

    public function test_it_returns_status_history_oldest_first_with_no_staff_identities(): void
    {
        $company = $this->companyNamed('statuses');
        $package = $this->packageWithHistory($company, 'ST');
        [, $plain] = $this->issue($company, ['read:statuses']);

        $response = $this->getJson('/api/v1/packages/'.$package->internal_package_id.'/statuses', $this->presentToken($plain))
            ->assertOk()
            ->json('data');

        $this->assertCount(3, $response);
        $this->assertSame(['package_expected', 'received_verified_china', 'in_transit'], array_column($response, 'to'));
        $this->assertNull($response[0]['from']);
        $this->assertSame('package_expected', $response[1]['from']);
        $this->assertSame('Guangzhou Warehouse', $response[1]['location']);
        $this->assertSame('All 1 carton present', $response[1]['note']);

        foreach ($response as $entry) {
            foreach (['changed_by', 'source', 'company_id', 'package_id'] as $forbidden) {
                $this->assertArrayNotHasKey($forbidden, $entry, $forbidden.' leaked into the status history');
            }
        }
    }

    public function test_a_foreign_package_reference_is_a_plain_404_on_statuses(): void
    {
        $mine = $this->companyNamed('iso1');
        $theirs = $this->companyNamed('iso2');
        $foreign = $this->packageWithHistory($theirs, 'FX');
        [, $plain] = $this->issue($mine, ['read:statuses']);

        $this->getJson('/api/v1/packages/'.$foreign->internal_package_id.'/statuses', $this->presentToken($plain))
            ->assertNotFound();
    }

    public function test_it_lists_only_its_own_batches_with_counts_and_no_office_fields(): void
    {
        $mine = $this->companyNamed('batches');
        $theirs = $this->companyNamed('bother');

        $air = ShipmentBatch::create([
            'company_id' => $mine->id,
            'reference' => 'S2-AIR-1',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'status' => 'in_transit',
            'estimated_departure_at' => now()->subDay(),
            'actual_departure_at' => now()->subDay(),
            'estimated_arrival_at' => now()->addDays(2),
            'flight_reference' => 'TK 6492',
            'notes' => 'SENSITIVE office note about the pilot',
        ]);
        $sea = ShipmentBatch::create([
            'company_id' => $mine->id,
            'reference' => 'S2-SEA-1',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China',
            'destination' => 'Tema, Ghana',
            'status' => 'loading',
            'container_reference' => 'MSKU 111111-1',
            'notes' => 'SENSITIVE container assignment note',
        ]);
        $foreign = ShipmentBatch::create(['company_id' => $theirs->id, 'reference' => 'S2-FOREIGN', 'shipping_method' => 'air', 'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana']);

        // One package on the air batch, none on the sea batch.
        $package = $this->packageWithHistory($mine, 'BA');
        $package->forceFill(['shipment_batch_id' => $air->id])->save();

        [, $plain] = $this->issue($mine, ['read:batches']);
        $response = $this->getJson('/api/v1/batches?per_page=100', $this->presentToken($plain))->assertOk()->json();

        $refs = array_column($response['data'], 'reference');
        $this->assertSame(['S2-SEA-1', 'S2-AIR-1'], $refs); // newest first
        $this->assertNotContains('S2-FOREIGN', $refs);
        $this->assertStringNotContainsString('SENSITIVE', json_encode($response), 'office notes leaked into the batch payload');

        $airRow = collect($response['data'])->firstWhere('reference', 'S2-AIR-1');
        $this->assertSame(1, $airRow['package_count']);
        $this->assertSame('TK 6492', $airRow['flight_reference']);
        $seaRow = collect($response['data'])->firstWhere('reference', 'S2-SEA-1');
        $this->assertSame(0, $seaRow['package_count']);

        foreach ($response['data'] as $row) {
            foreach (['notes', 'created_by', 'company_id'] as $forbidden) {
                $this->assertArrayNotHasKey($forbidden, $row, $forbidden.' leaked into the batch payload');
            }
        }
    }

    public function test_it_shows_a_batch_by_reference_and_404s_foreign_ones(): void
    {
        $mine = $this->companyNamed('bshow');
        $theirs = $this->companyNamed('btheirs');
        ShipmentBatch::create(['company_id' => $mine->id, 'reference' => 'S2-MINE-1', 'shipping_method' => 'sea', 'origin' => 'Shenzhen, China', 'destination' => 'Tema, Ghana', 'container_reference' => 'MSKU 222222-2']);
        $foreign = ShipmentBatch::create(['company_id' => $theirs->id, 'reference' => 'S2-THEIRS-1', 'shipping_method' => 'air', 'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana']);

        [, $plain] = $this->issue($mine, ['read:batches']);
        $headers = $this->presentToken($plain);

        $own = $this->getJson('/api/v1/batches/S2-MINE-1', $headers)->assertOk()->json('data');
        $this->assertSame('MSKU 222222-2', $own['container_reference']);

        $this->getJson('/api/v1/batches/'.$foreign->reference, $headers)->assertNotFound();
        $this->getJson('/api/v1/batches/S2-NOPE', $headers)->assertNotFound();
    }

    public function test_it_rejects_batch_lookup_without_the_batches_scope(): void
    {
        $company = $this->companyNamed('bnope');
        [, $plain] = $this->issue($company, ['read:packages']);

        $this->getJson('/api/v1/batches', $this->presentToken($plain))
            ->assertStatus(403)
            ->assertJson(['error' => 'insufficient_scope', 'required_scope' => 'read:batches']);
    }
}
