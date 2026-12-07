<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CargoBridgeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
    }

    public function test_authenticated_staff_can_open_core_operational_pages(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard')->has('metrics'));
        $this->get(route('packages.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Packages/Index')->has('packages.data', 20));
        $this->get(route('receive.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Receive/Index'));
    }

    public function test_package_status_tabs_show_totals(): void
    {
        $customer = Customer::firstOrFail();

        foreach (['in_transit', 'in_transit', 'delivered', 'arrived_ghana'] as $index => $status) {
            Package::create([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'secure_token' => (string) Str::uuid(),
                'internal_package_id' => 'TAB-COUNT-'.$index,
                'courier_tracking_number' => 'TAB-COUNT-'.$index,
                'description' => 'Tab count fixture',
                'expected_quantity' => 1,
                'current_status' => $status,
            ]);
        }

        $this->actingAs($this->admin);

        $count = fn (?string $status) => $status === null
            ? Package::count()
            : Package::where('current_status', $status)->count();

        $this->get(route('packages.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tabCounts.all', $count(null))
                ->where('tabCounts.package_expected', $count('package_expected'))
                ->where('tabCounts.received_verified_china', $count('received_verified_china'))
                ->where('tabCounts.in_transit', $count('in_transit'))
                ->where('tabCounts.arrived_ghana', $count('arrived_ghana'))
                ->where('tabCounts.delivered', $count('delivered')));
    }

    public function test_expected_package_registration_creates_history_and_idempotent_notifications(): void
    {
        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);

        // Importers register expected packages; staff only receive against
        // those registrations, so the test walks the importer's own route.
        $this->withSession(['customer_phone_digits' => $phone])
            ->post(route('customer.packages.store'), [
                'customer_id' => $customer->id,
                'courier_tracking_number' => 'TEST-CN-000001',
                'shipping_method' => 'air',
                'description' => 'Test goods',
                'expected_quantity' => 2,
            ])->assertRedirect();

        $package = Package::where('courier_tracking_number', 'TEST-CN-000001')->firstOrFail();
        $this->assertSame('package_expected', $package->current_status);
        $this->assertDatabaseHas('status_histories', ['package_id' => $package->id, 'new_status' => 'package_expected']);
        $this->assertSame(2, Notification::where('package_id', $package->id)->count());
    }

    public function test_staff_can_no_longer_register_expected_packages(): void
    {
        // The importer owns registration now; the staff routes are gone.
        $host = 'http://'.config('portals.staff_domain');
        $this->actingAs($this->admin)->get($host.'/packages/create')->assertNotFound();
        // 405: the path exists for GET (the package list) but POST — the old
        // staff registration — is no longer a method this route accepts.
        $this->actingAs($this->admin)->post($host.'/packages', [
            'customer_id' => Customer::firstOrFail()->id,
            'courier_tracking_number' => 'NOPE-001',
            'shipping_method' => 'air',
            'description' => 'Should not exist',
        ])->assertStatus(405);
    }

    public function test_warehouse_receipt_is_persisted_separately_from_courier_delivery(): void
    {
        $package = Package::where('courier_tracking_number', 'YT893472501CN')->firstOrFail();
        $warehouse = Warehouse::where('country_code', 'CN')->firstOrFail();

        $this->actingAs($this->admin)->post(route('receive.store', $package), [
            'warehouse_id' => $warehouse->id,
            'actual_weight' => 18.4,
            'received_quantity' => 2,
            'length_cm' => 62,
            'width_cm' => 48,
            'height_cm' => 44,
            'condition' => 'good',
            'warehouse_location' => 'A-04',
        ])->assertRedirect(route('receive.index'));

        $package->refresh();
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertNotNull($package->received_at);
        $this->assertDatabaseHas('status_histories', ['package_id' => $package->id, 'previous_status' => 'package_expected', 'new_status' => 'received_verified_china']);
    }

    public function test_public_tracking_response_excludes_customer_and_employee_information(): void
    {
        $package = Package::whereNotNull('customer_id')->firstOrFail();
        $this->get(route('tracking.show', $package->secure_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tracking/Show')
                ->where('package.internal_id', $package->internal_package_id)
                ->missing('package.customer')
                ->missing('package.received_by'));
    }

    public function test_company_global_scope_blocks_another_tenants_packages(): void
    {
        $otherCompany = Company::create(['name' => 'Other Freight', 'slug' => 'other-freight']);
        $otherPackage = Package::withoutGlobalScopes()->create([
            'company_id' => $otherCompany->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'OTHER-001',
            'courier_tracking_number' => 'OTHER-TRACKING-001',
            'current_status' => 'package_expected',
        ]);

        $this->actingAs($this->admin);
        $this->assertNull(Package::find($otherPackage->id));
        $this->get(route('packages.index', ['search' => 'OTHER-001']))
            ->assertInertia(fn (Assert $page) => $page->has('packages.data', 0));
    }

    public function test_importer_is_shown_the_warehouse_address_to_give_their_supplier(): void
    {
        $company = $this->admin->company;
        $company->update(['china_warehouse_address' => "Room 402, Baiyun District\nGuangzhou, Guangdong, China"]);

        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->phone);

        $this->withSession(['customer_phone_digits' => $phone])
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->where('companies.0.china_warehouse_address', "Room 402, Baiyun District\nGuangzhou, Guangdong, China"));
    }

    public function test_apply_update_command_reports_nothing_when_no_update_pending(): void
    {
        $this->artisan('spanhaul:apply-update')
            ->expectsOutput('No pending update to apply.')
            ->assertExitCode(0);
    }

    public function test_public_tracking_accepts_the_courier_tracking_number(): void
    {
        $package = \App\Models\Package::whereNotNull('courier_tracking_number')->firstOrFail();

        $this->get('http://'.config('portals.customer_domain').'/track?q='.urlencode($package->courier_tracking_number))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('package.internal_id', $package->internal_package_id));
    }

    public function test_public_tracking_does_not_resolve_by_internal_package_id(): void
    {
        $package = Package::whereNotNull('internal_package_id')->firstOrFail();

        // The sequential internal_package_id (CGH-YYMMDD-NNN) is scoped per company
        // and predictable, so it must never be a public search key. Searching by it
        // has to return "not found", not another importer's package.
        $this->get('http://'.config('portals.customer_domain').'/track?q='.urlencode($package->internal_package_id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tracking/Show')
                ->where('searched', true)
                ->where('package', null));
    }
}
