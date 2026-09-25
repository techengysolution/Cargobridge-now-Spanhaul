<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomsClearance;
use App\Models\CustomsClearanceEvent;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\StaffNotification;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The clearing agent's scoped login.
 *
 * The agent who clears cargo at Tema is not the shipping company's staff. They
 * need to record what happens at the port, and they must see nothing else: not
 * the company's packages, not its importers, not its money, and not another
 * agent's consignments — nor another company's, ever.
 *
 * The isolation has two halves, and both are held here:
 *   - the screens: an agent login reaches the worklist and recording a stage,
 *     and every other staff screen sends them back to the worklist;
 *   - the rows: on the worklist and on a stage record, only consignments
 *     actually assigned to that agent are reachable — the controller re-checks
 *     the record, so a hand-made request cannot reach past what was rendered.
 */
class ClearingAgentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function staff(string $role, Company $company, string $name = 'Staff'): User
    {
        return User::create([
            'company_id' => $company->id,
            'name' => $name,
            'email' => Str::random(6).'.'.$role.'@carrier.test',
            'phone' => '+233 24 111 0000',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function importer(Company $company, string $name = 'Agent Importer'): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(5),
            'name' => $name,
            'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'location' => 'Accra',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    /** An importer with cargo on a shipment: the unit a declaration covers. */
    private function consignment(Company $company, ?Customer $customer = null): array
    {
        $customer ??= $this->importer($company);

        $batch = ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'SEA-'.Str::random(6),
            'shipping_method' => 'sea',
            'origin' => 'Guangzhou',
            'destination' => 'Tema',
            'status' => 'arrived_ghana',
        ]);

        $package = Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-'.Str::random(5),
            'courier_tracking_number' => '4'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'shipping_mark' => 'GT('.Str::random(6).')',
            'description' => 'Household goods',
            'expected_quantity' => 2,
            'received_quantity' => 2,
            'current_status' => 'arrived_ghana',
            'received_at' => now(),
        ]);

        return [$customer, $batch, $package];
    }

    private function clearance(Company $company, string $boe = 'BOE-2026-100001', ?User $agent = null): CustomsClearance
    {
        [$customer, $batch] = $this->consignment($company);

        return CustomsClearance::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => $boe,
            'stage' => 'lodged',
            'currency' => 'GHS',
            'clearing_agent_id' => $agent?->id,
            'clearing_agent_name' => $agent?->name,
            'clearing_agent_phone' => $agent?->phone,
        ]);
    }

    // ------------------------------------------------------ creating the login

    public function test_a_company_admin_can_create_a_clearing_agent_login(): void
    {
        $company = Company::firstOrFail();
        $admin = $this->staff('company_admin', $company, 'Admin');

        $this->actingAs($admin)
            ->post(route('team.store'), [
                'name' => 'Tema Clearing Services',
                'email' => 'agent@temaclearing.test',
                'phone' => '+233 24 555 1234',
                'role' => 'clearing_agent',
                'password' => 'AgentPass!2026',
            ])
            ->assertRedirect();

        $agent = User::where('email', 'agent@temaclearing.test')->firstOrFail();
        $this->assertSame('clearing_agent', $agent->role);
        $this->assertSame($company->id, $agent->company_id, 'an agent belongs to the company that created them');
    }

    // --------------------------------------------------- what the agent sees

    public function test_an_agent_sees_only_the_consignments_assigned_to_them(): void
    {
        $company = Company::firstOrFail();
        $admin = $this->staff('company_admin', $company, 'Admin');
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $otherAgent = $this->staff('clearing_agent', $company, 'Second Agent');

        $mine = $this->clearance($company, 'BOE-MINE', $agent);
        $this->clearance($company, 'BOE-THEIRS', $otherAgent);
        $this->clearance($company, 'BOE-OFFICE');

        $this->actingAs($agent)
            ->get(route('clearance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('clearances.data', 1)
                ->where('clearances.data.0.boe_number', 'BOE-MINE')
                ->where('isAgent', true)
                ->where('openable', []));

        // The office still sees the whole company's work.
        $this->actingAs($admin)
            ->get(route('clearance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('clearances.data', 3));
    }

    public function test_an_agent_cannot_record_a_stage_on_a_consignment_they_were_not_given(): void
    {
        $company = Company::firstOrFail();
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $otherAgent = $this->staff('clearing_agent', $company, 'Second Agent');

        $mine = $this->clearance($company, 'BOE-MINE', $agent);
        $theirs = $this->clearance($company, 'BOE-THEIRS', $otherAgent);
        $officeOnly = $this->clearance($company, 'BOE-OFFICE');

        $this->actingAs($agent)
            ->post(route('clearance.advance', $mine), ['stage' => 'valued'])
            ->assertRedirect();

        $this->assertSame('valued', $mine->fresh()->stage);

        $this->actingAs($agent)
            ->post(route('clearance.advance', $theirs), ['stage' => 'valued'])
            ->assertForbidden();

        $this->actingAs($agent)
            ->post(route('clearance.advance', $officeOnly), ['stage' => 'valued'])
            ->assertForbidden();

        $this->assertSame('lodged', $theirs->fresh()->stage);
        $this->assertSame('lodged', $officeOnly->fresh()->stage);
    }

    public function test_a_stage_recorded_by_an_agent_says_so_in_the_history(): void
    {
        $company = Company::firstOrFail();
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $clearance = $this->clearance($company, 'BOE-AGENT', $agent);

        $this->actingAs($agent)
            ->post(route('clearance.advance', $clearance), ['stage' => 'valued', 'note' => 'Valuation awaited'])
            ->assertRedirect();

        $event = CustomsClearanceEvent::where('customs_clearance_id', $clearance->id)
            ->where('stage', 'valued')
            ->firstOrFail();

        $this->assertSame('agent', $event->source);
        $this->assertSame($agent->id, $event->actor_user_id);
        $this->assertSame($agent->name, $event->actor_name);

        // The company hears about it, exactly as it hears about a staff member's stage.
        $this->assertTrue(
            StaffNotification::where('company_id', $company->id)->where('event_type', 'customs_valued')->exists(),
            'staff are told when an agent records a stage',
        );
    }

    public function test_an_agent_cannot_reach_the_rest_of_the_staff_portal(): void
    {
        $company = Company::firstOrFail();
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $this->clearance($company, 'BOE-AGENT', $agent);

        foreach ([
            route('dashboard'),
            route('packages.index'),
            route('customers.index'),
            route('staff.alerts.index'),
            route('consolidations.index'),
            route('reports.index'),
            route('team.index'),
        ] as $url) {
            $this->actingAs($agent)
                ->get($url)
                ->assertRedirect(route('clearance.index'));
        }

        // And the worklist itself still answers.
        $this->actingAs($agent)->get(route('clearance.index'))->assertOk();
    }

    public function test_an_agent_cannot_open_a_declaration(): void
    {
        $company = Company::firstOrFail();
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        [$customer, $batch] = $this->consignment($company);

        // A POST an agent may not make comes back as the worklist with a line
        // explaining the limit — the same treatment as the rest of the portal,
        // rather than an error wall. What matters is that nothing is created.
        $this->actingAs($agent)
            ->post(route('clearance.store'), [
                'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id,
                'boe_number' => 'BOE-SNEAKY',
            ])
            ->assertRedirect(route('clearance.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, CustomsClearance::count());
    }

    // -------------------------------------------------------- the assignment

    public function test_the_office_assigns_a_consignment_to_an_agent(): void
    {
        $company = Company::firstOrFail();
        $admin = $this->staff('company_admin', $company, 'Admin');
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $clearance = $this->clearance($company, 'BOE-ASSIGN');

        $this->actingAs($admin)
            ->post(route('clearance.assign', $clearance), ['clearing_agent_id' => $agent->id])
            ->assertRedirect();

        $clearance->refresh();
        $this->assertSame($agent->id, $clearance->clearing_agent_id);
        $this->assertSame($agent->name, $clearance->clearing_agent_name);
        $this->assertSame($agent->phone, $clearance->clearing_agent_phone);

        // The agent's own worklist now holds it.
        $this->actingAs($agent)
            ->get(route('clearance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('clearances.data', 1)
                ->where('clearances.data.0.boe_number', 'BOE-ASSIGN'));

        // And the hand-over is on the company's record.
        $this->assertSame(1, ActivityLog::where('action', 'customs.agent_assigned')->count());
    }

    public function test_an_agent_from_another_company_cannot_be_assigned(): void
    {
        $company = Company::firstOrFail();
        $other = Company::create(['name' => 'Other Freight', 'slug' => 'other-freight-'.Str::random(4)]);
        $admin = $this->staff('company_admin', $company, 'Admin');
        $stranger = $this->staff('clearing_agent', $other, 'Stranger Clearing');
        $clearance = $this->clearance($company, 'BOE-STRANGER');

        $this->actingAs($admin)
            ->post(route('clearance.assign', $clearance), ['clearing_agent_id' => $stranger->id])
            ->assertSessionHas('error');

        $this->assertNull($clearance->fresh()->clearing_agent_id);

        // The same login cannot be pointed at another company's consignment
        // either. Route-model binding carries the company scope, so the record
        // is not found at all — which is the right answer: it never confirms
        // that somebody else's consignment exists.
        $this->actingAs($stranger)
            ->post(route('clearance.advance', $clearance), ['stage' => 'valued'])
            ->assertNotFound();

        $this->assertSame('lodged', $clearance->fresh()->stage);
    }

    public function test_an_agent_cannot_assign_work_to_themselves(): void
    {
        $company = Company::firstOrFail();
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $clearance = $this->clearance($company, 'BOE-SELF');

        // The assignment route is for company staff, not agents: an agent who
        // could assign themselves consignments could read the whole company.
        $this->actingAs($agent)
            ->post(route('clearance.assign', $clearance), ['clearing_agent_id' => $agent->id])
            ->assertRedirect(route('clearance.index'));

        $this->assertNull($clearance->fresh()->clearing_agent_id);
    }

    public function test_unassigning_returns_the_consignment_to_the_office(): void
    {
        $company = Company::firstOrFail();
        $admin = $this->staff('company_admin', $company, 'Admin');
        $agent = $this->staff('clearing_agent', $company, 'Tema Clearing');
        $clearance = $this->clearance($company, 'BOE-UNASSIGN', $agent);

        $this->actingAs($admin)
            ->post(route('clearance.assign', $clearance), ['clearing_agent_id' => ''])
            ->assertRedirect();

        $clearance->refresh();
        $this->assertNull($clearance->clearing_agent_id);
        // The typed agent details stay: the office wrote them, and the record
        // should still say who was clearing the cargo.
        $this->assertSame('Tema Clearing', $clearance->clearing_agent_name);

        $this->assertSame(1, ActivityLog::where('action', 'customs.agent_assigned')
            ->where('subject_id', $clearance->id)
            ->where('description', 'like', '%removed%')
            ->count());
    }
}
