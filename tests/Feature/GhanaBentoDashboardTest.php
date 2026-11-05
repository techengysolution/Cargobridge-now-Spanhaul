<?php

namespace Tests\Feature;

use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The Ghana desk's arrival action and its Delayed rule.
 *
 * Ghana staff may move one batch straight from Departed China to Arrived
 * Ghana. Every other China-stage change is still refused to Ghana, and every
 * Ghana-stage change is still refused to China.
 */
class GhanaBentoDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ghana;

    protected User $china;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $companyId = $this->admin->company_id;

        $this->ghana = User::create([
            'company_id' => $companyId,
            'name' => 'Ghana Desk',
            'email' => 'ghana-bento@techengysolutions.com',
            'phone' => '+233 30 0000 0001',
            'role' => 'ghana_operations',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->china = User::create([
            'company_id' => $companyId,
            'name' => 'China Desk',
            'email' => 'china-bento@techengysolutions.com',
            'phone' => '+86 20 0000 0001',
            'role' => 'china_warehouse',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    private function batch(string $status, ?string $arrivalAt): ShipmentBatch
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id,
            'reference' => 'BENTO-'.strtoupper(substr(md5($status.$arrivalAt), 0, 6)),
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'status' => $status,
        ]);
        $batch->forceFill(['estimated_arrival_at' => $arrivalAt])->save();

        return $batch;
    }

    public function test_ghana_staff_can_mark_a_departed_batch_arrived(): void
    {
        $batch = $this->batch('departed_china', now()->addDay()->toDateTimeString());

        $this->actingAs($this->ghana)
            ->post(route('batches.setStatus', $batch), ['status' => 'arrived_ghana'])
            ->assertRedirect();

        $this->assertSame('arrived_ghana', $batch->fresh()->status);
    }

    public function test_china_staff_cannot_mark_a_batch_arrived(): void
    {
        $batch = $this->batch('departed_china', now()->addDay()->toDateTimeString());

        $this->actingAs($this->china)
            ->post(route('batches.setStatus', $batch), ['status' => 'arrived_ghana'])
            ->assertForbidden();

        $this->assertSame('departed_china', $batch->fresh()->status);
    }

    public function test_ghana_staff_cannot_skip_to_arrived_from_before_departure(): void
    {
        $batch = $this->batch('loading', now()->addDay()->toDateTimeString());

        $this->actingAs($this->ghana)
            ->post(route('batches.setStatus', $batch), ['status' => 'arrived_ghana'])
            ->assertForbidden();

        $this->assertSame('loading', $batch->fresh()->status);
    }

    public function test_the_desk_flags_overdue_batches_and_offers_the_arrival_action_only_when_departed(): void
    {
        // The seeded demo data has its own batches on the way; set them aside so the list is exactly this test's.
        ShipmentBatch::whereIn('status', ['departed_china', 'in_transit'])->update(['status' => 'closed']);

        $overdue = $this->batch('departed_china', now()->subDays(2)->toDateTimeString());
        $onTime = $this->batch('in_transit', now()->addDays(5)->toDateTimeString());

        $this->actingAs($this->ghana)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/GhanaDashboard')
                ->has('expectedArrivals', 2)
                ->where('expectedArrivals.0.id', $overdue->id)
                ->where('expectedArrivals.0.delayed', true)
                ->where('expectedArrivals.0.can_mark_arrived', true)
                ->where('expectedArrivals.1.id', $onTime->id)
                ->where('expectedArrivals.1.delayed', false)
                ->where('expectedArrivals.1.can_mark_arrived', false)
                ->has('bento')
            );
    }
}
