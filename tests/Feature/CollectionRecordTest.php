<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The moment goods leave the counter.
 *
 * A collection is the one status change that must name a person. Everything
 * else a package does is our own movement — received, loaded, on the water,
 * cleared — and a date is enough. Collection is a handover, and the proof of
 * delivery that gets printed months later answers exactly one question: who
 * took this carton, and can we reach them?
 *
 * That is why the two fields are required *only* when the chosen status is a
 * collection, and why the packaged history keeps the story when a second visit
 * overwrites the columns: cargo is booked out in two visits often enough that
 * the mechanism has to be right the first time.
 */
class CollectionRecordTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->company = Company::firstOrFail();
        $this->customer = Customer::firstOrFail();
    }

    private function staff(string $role = 'ghana_operations'): User
    {
        return User::create([
            'company_id' => $this->company->id,
            'name' => 'Staff '.$role,
            'email' => 'staff.'.$role.'.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function package(array $overrides = []): Package
    {
        return Package::create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-260928-'.Str::random(3),
            'courier_tracking_number' => '4352249'.random_int(100000, 999999),
            'shipping_mark' => 'GT(COLLECT-901)',
            'expected_quantity' => 1,
            'current_status' => 'ready_for_collection',
            'received_at' => now(),
        ], $overrides));
    }

    public function test_collecting_a_package_records_who_took_it_and_writes_the_story(): void
    {
        $package = $this->package();

        $this->actingAs($this->staff())
            ->post(route('packages.collect', $package), [
                'collected_by_name' => 'Ama Mensah',
                'collected_by_phone' => '+233 24 555 0101',
                'collected_by_relation' => 'Wife',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $package->refresh();

        $this->assertSame('Ama Mensah', $package->collected_by_name);
        $this->assertSame('+233 24 555 0101', $package->collected_by_phone);
        $this->assertSame('Wife', $package->collected_by_relation);
        $this->assertNotNull($package->collected_at);
        $this->assertSame('delivered', $package->current_status, 'The stored value stays `delivered`.');

        // The history is the part that survives a second visit: it says who
        // came, in the order they came.
        $note = $package->histories()->latest('id')->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString('Collected by Ama Mensah', (string) $note->note);
        $this->assertStringContainsString('+233 24 555 0101', (string) $note->note);
    }

    public function test_a_collection_without_a_name_is_refused(): void
    {
        $package = $this->package();

        $this->actingAs($this->staff())
            ->post(route('packages.collect', $package), [
                'collected_by_name' => '',
                'collected_by_phone' => '+233 24 555 0101',
            ])
            ->assertSessionHasErrors('collected_by_name');

        $this->assertNull($package->refresh()->collected_at);
        $this->assertSame('ready_for_collection', $package->current_status);
    }

    public function test_a_collection_without_a_phone_is_refused(): void
    {
        $package = $this->package();

        $this->actingAs($this->staff())
            ->post(route('packages.collect', $package), [
                'collected_by_name' => 'Ama Mensah',
                'collected_by_phone' => '',
            ])
            ->assertSessionHasErrors('collected_by_phone');

        $this->assertNull($package->refresh()->collected_at);
    }

    /**
     * The same rules from the list screen. A staff member who ticks twenty
     * cartons and picks "Collected" is recording twenty handovers, so the
     * bulk path asks the same question and refuses the same blanks.
     */
    public function test_the_bulk_path_demands_a_collector_too(): void
    {
        $first = $this->package(['internal_package_id' => 'CGH-260928-A01']);
        $second = $this->package(['internal_package_id' => 'CGH-260928-A02']);

        // The list's bulk actions sit behind the company-admin/warehouse roles,
        // so a bulk collection is booked by an admin or the warehouse desk.
        $staff = $this->staff('company_admin');

        // Blank name: nothing happens.
        $this->actingAs($staff)
            ->post(route('packages.bulk'), [
                'ids' => [$first->id, $second->id],
                'action' => 'status',
                'status' => 'delivered',
                'collected_by_name' => '',
                'collected_by_phone' => '+233 20 000 0000',
            ])
            ->assertSessionHasErrors('collected_by_name');

        $this->assertNull($first->refresh()->collected_at);

        // Named: both cartons carry the person and the status.
        $this->actingAs($staff)
            ->post(route('packages.bulk'), [
                'ids' => [$first->id, $second->id],
                'action' => 'status',
                'status' => 'delivered',
                'collected_by_name' => 'Kwesi Boateng',
                'collected_by_phone' => '+233 20 000 0000',
                'collected_by_relation' => 'Driver',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        foreach ([$first->refresh(), $second->refresh()] as $package) {
            $this->assertSame('Kwesi Boateng', $package->collected_by_name);
            $this->assertSame('Driver', $package->collected_by_relation);
            $this->assertSame('delivered', $package->current_status);
        }
    }

    /** Every other status change stays a one-line action. */
    public function test_an_ordinary_status_change_still_needs_no_collector(): void
    {
        $package = $this->package(['current_status' => 'arrived_ghana']);

        $this->actingAs($this->staff('company_admin'))
            ->post(route('packages.bulk'), [
                'ids' => [$package->id],
                'action' => 'status',
                'status' => 'customs_clearance',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('customs_clearance', $package->current_status);
        $this->assertNull($package->collected_by_name);
    }

    public function test_another_companys_package_cannot_be_collected(): void
    {
        $other = Company::create([
            'name' => 'Other Carrier', 'slug' => 'other-carrier-'.Str::random(4),
            'contact_name' => 'O', 'contact_email' => 'o@carrier.test', 'contact_phone' => '+233 20 000 3333',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $package = Package::create([
            'company_id' => $other->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'OTH-260928-001',
            'courier_tracking_number' => '99999999999999',
            'expected_quantity' => 1,
            'current_status' => 'ready_for_collection',
        ]);

        $this->actingAs($this->staff())
            ->post(route('packages.collect', $package), [
                'collected_by_name' => 'Ama Mensah',
                'collected_by_phone' => '+233 24 555 0101',
            ])
            ->assertNotFound();

        $this->assertNull($package->refresh()->collected_at);
    }

    /** A collection made at the counter is what the proof of delivery prints. */
    public function test_the_collection_reaches_the_proof_of_delivery(): void
    {
        $package = $this->package();

        $this->actingAs($this->staff())
            ->post(route('packages.collect', $package), [
                'collected_by_name' => 'Ama Mensah',
                'collected_by_phone' => '+233 24 555 0101',
                'collected_by_relation' => 'Wife',
            ]);

        $this->actingAs($this->staff('company_admin'))
            ->get(route('documents.pod.pdf', $package->refresh()->consolidation_id ?? 1))
            ->assertStatus(404); // still not somebody else's document

        // And on a real shipment, the name the desk recorded is on the paper.
        $consolidation = \App\Models\Consolidation::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'CON-260928-COL',
            'total_cbm' => 0.1,
            'rate_per_cbm' => 400,
            'currency' => 'GHS',
            'charge_amount' => 40,
            'status' => 'confirmed',
            'confirmed_at' => now(),
        ]);
        $package->refresh()->update(['consolidation_id' => $consolidation->id]);

        $this->actingAs($this->staff('company_admin'))
            ->get(route('documents.pod', $consolidation))
            ->assertOk()
            ->assertSee('Ama Mensah')
            ->assertSee('+233 24 555 0101');
    }
}
