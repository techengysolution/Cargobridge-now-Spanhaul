<?php

namespace Tests\Feature;

use App\Models\ShipmentBatch;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Transit-days lead time and the Ghana desk's "expected arrivals" feed.
 *
 * When staff record a shipment's transit duration (days) together with an
 * estimated departure, the estimated arrival is derived as
 * departure + transit days, so the desk always has a concrete arrival date to
 * plan customs clearance and collection. Batches departing China or already in
 * transit are surfaced on the Ghana dashboard, and any arriving within two days
 * is flagged so the warehouse prepares to receive.
 */
class ShippingTransitArrivalsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ghana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $company = $this->admin->company;

        $this->ghana = User::create([
            'company_id' => $company->id,
            'name' => 'Ghana Desk',
            'email' => 'ghana@techengysolutions.com',
            'phone' => '+233 30 0000 0000',
            'role' => 'ghana_operations',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    public function test_transit_days_derive_the_estimated_arrival_on_create(): void
    {
        $departure = '2026-09-10 09:00:00';
        $this->actingAs($this->admin)->post(route('batches.store'), [
            'reference' => 'TRANSIT-A',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'estimated_departure_at' => $departure,
            'transit_days' => 5,
        ])->assertRedirect()->assertSessionHas('success');

        $batch = ShipmentBatch::where('reference', 'TRANSIT-A')->firstOrFail();
        $this->assertSame(5, $batch->transit_days);
        $this->assertSame('2026-09-15 09:00:00', Carbon::parse($batch->estimated_arrival_at)->format('Y-m-d H:i:s'));
    }

    public function test_a_manually_entered_arrival_is_kept_when_no_transit_days_are_given(): void
    {
        $this->actingAs($this->admin)->post(route('batches.store'), [
            'reference' => 'MANUAL-A',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'estimated_arrival_at' => '2026-09-20 12:00:00',
        ])->assertRedirect();

        $batch = ShipmentBatch::where('reference', 'MANUAL-A')->firstOrFail();
        $this->assertNull($batch->transit_days);
        $this->assertSame('2026-09-20 12:00:00', Carbon::parse($batch->estimated_arrival_at)->format('Y-m-d H:i:s'));
    }

    public function test_updating_transit_days_recomputes_the_arrival(): void
    {
        $this->actingAs($this->admin)->post(route('batches.store'), [
            'reference' => 'TRANSIT-B',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China',
            'destination' => 'Tema, Ghana',
            'estimated_departure_at' => '2026-09-05 08:00:00',
            'transit_days' => 10,
        ]);
        $batch = ShipmentBatch::where('reference', 'TRANSIT-B')->firstOrFail();
        $this->assertSame('2026-09-15 08:00:00', Carbon::parse($batch->estimated_arrival_at)->format('Y-m-d H:i:s'));

        $this->actingAs($this->admin)->put(route('batches.update', $batch), [
            'reference' => 'TRANSIT-B',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China',
            'destination' => 'Tema, Ghana',
            'estimated_departure_at' => '2026-09-05 08:00:00',
            'transit_days' => 20,
        ])->assertRedirect();

        $fresh = $batch->fresh();
        $this->assertSame(20, $fresh->transit_days);
        $this->assertSame('2026-09-25 08:00:00', Carbon::parse($fresh->estimated_arrival_at)->format('Y-m-d H:i:s'));
    }

    public function test_the_ghana_dashboard_lists_only_departed_and_in_transit_batches_with_an_arrival_date(): void
    {
        $company = $this->admin->company;

        // Isolate the feed from seeded batches that carry their own arrival dates.
        ShipmentBatch::query()->update(['estimated_arrival_at' => null]);

        ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'EXPECTED-1',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'status' => 'in_transit',
            'estimated_arrival_at' => now()->addHours(20), // arriving within 2 days → prepare now
            'created_by' => $this->admin->id,
        ]);
        ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'EXPECTED-2',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China',
            'destination' => 'Tema, Ghana',
            'status' => 'departed_china',
            'estimated_arrival_at' => now()->addDays(10),
            'created_by' => $this->admin->id,
        ]);
        // A batch still being loaded is not headed to Ghana yet, so it is omitted.
        ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'NOT-EXPECTED',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China',
            'destination' => 'Tema, Ghana',
            'status' => 'loading',
            'estimated_arrival_at' => now()->addDays(5),
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->ghana)->get(route('dashboard'));
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Staff/GhanaDashboard')
            ->has('expectedArrivals', 2)
            ->where('expectedArrivals.0.reference', 'EXPECTED-1')
            ->where('expectedArrivals.0.days_until', 1)
            ->where('expectedArrivals.0.arriving_soon', true)
            ->where('expectedArrivals.1.reference', 'EXPECTED-2')
            ->where('expectedArrivals.1.arriving_soon', false)
        );
    }
}
