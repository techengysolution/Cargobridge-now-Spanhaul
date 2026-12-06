<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\StaffPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The company-owned half of the role gates: staff.role decides what a role can
 * EVER reach; staff.can applies this company's tightening on top. These tests
 * hold the line on both halves — especially that a switch on the Team screen
 * actually locks the door it names.
 */
class StaffCapabilityGateTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->usePublicPath(base_path('public'));

        $this->company = Company::create([
            'name' => 'Asterline Freight',
            'slug' => 'asterline-freight',
            'contact_name' => 'Kofi Mensah',
            'contact_email' => 'ops@asterline.example',
            'contact_phone' => '+233 24 000 1000',
            'support_phone' => '+233 24 000 1001',
            'china_warehouse_address' => 'Unit 7, 88 Baiyun Road, Guangzhou, China',
            'warehouse_receiver_prefix' => 'AFRGH',
            'china_warehouse_contact' => '+86 20 8888 1234',
            'ghana_office_address' => '12 Liberation Road, Accra',
            'status' => 'active',
            'plan' => 'growth',
            'staff_limit' => 20,
        ]);
    }

    private function staff(string $role, string $email): User
    {
        return User::create([
            'company_id' => $this->company->id,
            'name' => 'Staff '.$role,
            'email' => $email,
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('SecretPass!2026'),
        ]);
    }

    private function permissions(): StaffPermissions
    {
        return app(StaffPermissions::class);
    }

    // ------------------------------------------------------------ defaults

    public function test_by_default_every_role_reaches_its_areas(): void
    {
        $china = $this->staff('china_warehouse', 'china@asterline.example');
        $finance = $this->staff('finance', 'finance@asterline.example');

        $this->actingAs($china)->get(route('packages.index'))->assertOk();
        $this->actingAs($finance)->get(route('clearance.index'))->assertOk();
    }

    // ------------------------------------------------- the switches are real

    public function test_turning_cargo_off_blocks_the_role_but_never_the_admin(): void
    {
        $admin = $this->staff('company_admin', 'admin@asterline.example');
        $china = $this->staff('china_warehouse', 'china@asterline.example');

        $this->permissions()->set($this->company->id, 'china_warehouse', 'cargo', false);

        $this->actingAs($china)->get(route('packages.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('packages.index'))->assertOk();
    }

    public function test_turning_customs_off_closes_the_worklist_for_that_role(): void
    {
        $finance = $this->staff('finance', 'finance@asterline.example');

        $this->permissions()->set($this->company->id, 'finance', 'customs', false);

        $this->actingAs($finance)->get(route('clearance.index'))->assertForbidden();
    }

    public function test_turning_customers_off_closes_the_problems_inbox_for_that_role(): void
    {
        $china = $this->staff('china_warehouse', 'china@asterline.example');

        $this->permissions()->set($this->company->id, 'china_warehouse', 'customers', false);

        $this->actingAs($china)->get(route('staff.problems.index'))->assertForbidden();
    }

    public function test_restoring_an_area_reopens_it(): void
    {
        $china = $this->staff('china_warehouse', 'china@asterline.example');

        $this->permissions()->set($this->company->id, 'china_warehouse', 'cargo', false);
        $this->actingAs($china)->get(route('packages.index'))->assertForbidden();

        $this->permissions()->set($this->company->id, 'china_warehouse', 'cargo', true);
        $this->actingAs($china)->get(route('packages.index'))->assertOk();
    }

    // ------------------------------------------------------- always reachable

    public function test_the_staff_inbox_stays_reachable_when_areas_are_off(): void
    {
        $china = $this->staff('china_warehouse', 'china@asterline.example');

        $this->permissions()->set($this->company->id, 'china_warehouse', 'cargo', false);
        $this->permissions()->set($this->company->id, 'china_warehouse', 'customs', false);

        $this->actingAs($china)->get(route('staff.alerts.index'))->assertOk();
    }

    public function test_the_team_screen_permission_switch_writes_the_matrix(): void
    {
        $admin = $this->staff('company_admin', 'admin@asterline.example');
        $china = $this->staff('china_warehouse', 'china@asterline.example');

        $this->actingAs($admin)
            ->post(route('team.permissions'), [
                'role' => 'china_warehouse',
                'capability' => 'cargo',
                'allowed' => false,
            ])
            ->assertRedirect();

        $this->assertFalse($this->permissions()->allows($this->company->id, 'china_warehouse', 'cargo'));
        $this->actingAs($china)->get(route('packages.index'))->assertForbidden();
    }
}
