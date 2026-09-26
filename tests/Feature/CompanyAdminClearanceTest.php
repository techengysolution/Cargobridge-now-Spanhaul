<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomsClearance;
use App\Models\CustomsClearanceEvent;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Recording the customs process is the company administrator's job too.
 *
 * The owner, 26 September 2026: *"company admin should be able to record the
 * customs process. They should have that access if they can grant that
 * access."*
 *
 * An administrator is the person who creates a clearing agent's login, hands a
 * consignment to that agent and takes it back. Someone with that power over the
 * worklist has the worklist: they can open a declaration, record a stage on it
 * and have the importer told, exactly as the Ghana desk can. Nothing in the
 * server ever refused them — these tests exist so that nothing ever will, and
 * so the two halves of the owner's sentence stay true together:
 *
 *   - the administrator records stages themselves; and
 *   - the administrator is who grants the access (see ClearingAgentTest for the
 *     agent's scoped login, and TeamController for the roles on offer).
 */
class CompanyAdminClearanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(Company $company): User
    {
        return User::create([
            'company_id' => $company->id,
            'name' => 'Company Admin',
            'email' => 'admin.'.Str::random(6).'@carrier.test',
            'phone' => '+233 24 000 0000',
            'password' => bcrypt('password'),
            'role' => 'company_admin',
            'email_verified_at' => now(),
        ]);
    }

    private function importer(Company $company): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(5),
            'name' => 'Billing Importer',
            'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'location' => 'Accra',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    /** An importer with cartons on a shipment — the unit a declaration covers. */
    private function consignment(Company $company): array
    {
        $customer = $this->importer($company);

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

    // ------------------------------------------------- opening the declaration

    public function test_a_company_admin_can_open_a_declaration_themselves(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);

        $this->actingAs($this->admin($company))
            ->post(route('clearance.store'), [
                'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id,
                'boe_number' => 'BOE-2026-445566',
                'clearing_agent_name' => 'Tema Clearing Services',
            ])
            ->assertRedirect();

        $clearance = CustomsClearance::firstOrFail();
        $this->assertSame('BOE-2026-445566', $clearance->boe_number);
        $this->assertSame('lodged', $clearance->stage);
        $this->assertSame($company->id, $clearance->company_id);
    }

    // ------------------------------------------------------ recording a stage

    public function test_a_company_admin_records_a_stage_and_the_importer_is_told(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $admin = $this->admin($company);

        $this->actingAs($admin)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-445567',
        ])->assertRedirect();

        $clearance = CustomsClearance::firstOrFail();

        $this->actingAs($admin)
            ->post(route('clearance.advance', $clearance), [
                'stage' => 'released',
                'risk_channel' => 'green',
                'note' => 'Released at Tema, recorded by the office.',
            ])
            ->assertRedirect();

        $clearance->refresh();
        $this->assertSame('released', $clearance->stage);
        $this->assertNotNull($clearance->released_at);

        // A stage only means something if it is attributed and if the importer
        // sees it. Both halves are asserted: the record says who was there.
        $event = CustomsClearanceEvent::where('customs_clearance_id', $clearance->id)
            ->where('stage', 'released')
            ->firstOrFail();
        $this->assertSame('staff', $event->source);
        $this->assertSame($admin->id, $event->actor_user_id);
        $this->assertSame('Company Admin', $event->actor_name);
        $this->assertSame('Released at Tema, recorded by the office.', $event->note);

        $this->assertGreaterThan(0, Notification::where('company_id', $company->id)
            ->where('customer_id', $customer->id)
            ->count());
    }

    /**
     * The administrator's own screens: the worklist has to hand them what the
     * recording form needs — the stage vocabulary, the consignments that can
     * still be opened, and the agents they can hand work to. An administrator
     * who lands on a page with none of that has the access and no way to use it.
     */
    public function test_the_worklist_gives_the_admin_the_recording_desk(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);

        $agent = User::create([
            'company_id' => $company->id,
            'name' => 'Tema Clearing Services',
            'email' => 'agent.'.Str::random(6).'@carrier.test',
            'phone' => '+233 30 200 0000',
            'password' => bcrypt('password'),
            'role' => 'clearing_agent',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($this->admin($company))
            ->get(route('clearance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Not an agent: the page opens the recording form and the
                // declaration button rather than a read-only list.
                ->where('isAgent', false)
                ->where('stages.0.key', 'lodged')
                ->has('stages', count(config('customs.stages')))
                // The consignment that has no declaration yet can be opened.
                ->where('openable.0.customer_id', $customer->id)
                ->where('openable.0.shipment_batch_id', $batch->id)
                // And the agent they created is offered as the person to hand it to.
                ->where('agents.0.id', $agent->id)
                ->where('icums.tracking_url', config('customs.icums.tracking_url')));
    }

    // ------------------------------------------------------- granting, kept true

    public function test_the_admin_who_can_grant_the_access_also_records_the_stages(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $admin = $this->admin($company);

        // The grant itself: an administrator creates the clearing-agent login.
        $this->actingAs($admin)
            ->post(route('team.store'), [
                'name' => 'Port Runner',
                'email' => 'runner.'.Str::random(6).'@carrier.test',
                'phone' => '+233 30 200 0001',
                'role' => 'clearing_agent',
                'password' => 'a-long-enough-password',
            ])
            ->assertRedirect();

        $agent = User::where('role', 'clearing_agent')->where('company_id', $company->id)->firstOrFail();

        // Opening the declaration, handing it over, and recording a stage on it
        // — three moves the administrator made without the agent's login.
        $this->actingAs($admin)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-445568',
        ])->assertRedirect();

        $clearance = CustomsClearance::firstOrFail();

        $this->actingAs($admin)
            ->post(route('clearance.assign', $clearance), ['clearing_agent_id' => $agent->id])
            ->assertRedirect();

        $this->assertSame($agent->id, $clearance->fresh()->clearing_agent_id);

        $this->actingAs($admin)
            ->post(route('clearance.advance', $clearance), ['stage' => 'valued'])
            ->assertRedirect();

        $this->assertSame('valued', $clearance->fresh()->stage);
    }

    /**
     * The other reading of the owner's sentence — that whoever grants the
     * access hands out the recording power itself. An administrator can put a
     * colleague on the port desk (ghana_operations) or give an outside agent a
     * login scoped to the worklist, and the roles on offer are exactly the ones
     * the middleware and the screens understand.
     */
    public function test_the_roles_an_admin_can_grant_are_the_ones_the_port_screens_accept(): void
    {
        $company = Company::firstOrFail();
        $admin = $this->admin($company);

        foreach (['ghana_operations', 'clearing_agent'] as $role) {
            $this->actingAs($admin)
                ->post(route('team.store'), [
                    'name' => 'Port '.Str::random(4),
                    'email' => Str::random(8).'.'.$role.'@carrier.test',
                    'phone' => '+233 30 200 0002',
                    'role' => $role,
                    'password' => 'a-long-enough-password',
                ])
                ->assertRedirect();

            $this->assertGreaterThan(0, User::where('company_id', $company->id)->where('role', $role)->count());
        }
    }
}
