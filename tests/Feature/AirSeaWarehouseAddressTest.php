<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AirSeaWarehouseAddressTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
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

        $this->admin = User::create([
            'company_id' => $this->company->id,
            'name' => 'Company Admin',
            'email' => 'admin@asterline.example',
            'role' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('SecretPass!2026'),
        ]);

        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'name' => 'Akosua Mensah',
            'phone' => '233245550142',
            'location' => 'Tema',
            'customer_code' => 'C-0106',
            'portal_pin_hash' => bcrypt('4821'),
            'communication_consent' => true,
        ]);
    }

    public function test_enabling_separate_sea_warehouse_requires_sea_address(): void
    {
        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'has_separate_sea_warehouse' => true,
            'china_sea_warehouse_address' => '',
        ])->assertSessionHasErrors(['china_sea_warehouse_address']);

        $this->assertFalse($this->company->fresh()->hasSeparateSeaWarehouse());
    }

    public function test_company_admin_saves_separate_air_and_sea_addresses_and_warehouses(): void
    {
        $this->actingAs($this->admin)->put(route('company.settings.update'), [
            'has_separate_sea_warehouse' => true,
            'china_warehouse_address' => 'Unit 7, Baiyun Air Hub, Guangzhou, China',
            'china_warehouse_contact' => '+86 20 8888 1234',
            'china_sea_warehouse_address' => 'Bay 14, Nansha Sea Port Park, Guangzhou, China',
            'china_sea_warehouse_contact' => '+86 20 8888 5678',
        ])->assertRedirect();

        $this->company->refresh();
        $this->assertTrue($this->company->hasSeparateSeaWarehouse());
        $this->assertSame('Unit 7, Baiyun Air Hub, Guangzhou, China', $this->company->chinaAddressForMethod('air'));
        $this->assertSame('Bay 14, Nansha Sea Port Park, Guangzhou, China', $this->company->chinaAddressForMethod('sea'));
        $this->assertSame('+86 20 8888 5678', $this->company->chinaContactForMethod('sea'));

        $this->actingAs($this->admin)->post(route('company.warehouses.store'), [
            'name' => 'Nansha Sea Consolidation Yard',
            'city' => 'Guangzhou',
            'country_code' => 'CN',
            'address' => 'Bay 14, Nansha Sea Port Park, Guangzhou',
            'shipping_method' => 'sea',
        ])->assertRedirect();

        $warehouse = Warehouse::where('name', 'Nansha Sea Consolidation Yard')->firstOrFail();
        $this->assertSame('sea', $warehouse->shipping_method);

        $this->actingAs($this->admin)->patch(route('company.warehouses.update', $warehouse), [
            'shipping_method' => 'air',
        ])->assertRedirect();
        $this->assertSame('air', $warehouse->fresh()->shipping_method);
    }

    public function test_importer_portal_and_supplier_cards_render_air_and_sea_separately(): void
    {
        $this->company->update([
            'has_separate_sea_warehouse' => true,
            'china_warehouse_address' => 'Air Hub 1, Baiyun District, Guangzhou',
            'china_warehouse_contact' => '+86 20 8888 1111',
            'china_sea_warehouse_address' => 'Sea Yard 9, Nansha Port, Guangzhou',
            'china_sea_warehouse_contact' => '+86 20 8888 2222',
        ]);

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('companies.0.has_separate_sea_warehouse', true)
                ->has('companies.0.warehouse_addresses', 2)
                ->where('companies.0.warehouse_addresses.0.method', 'air')
                ->where('companies.0.warehouse_addresses.1.method', 'sea')
            );

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('companies.0.has_separate_sea_warehouse', true)
            );

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.documents.supplier-card', ['customer_id' => $this->customer->id]))
            ->assertOk()
            ->assertSee('Air cargo warehouse (China)')
            ->assertSee('Sea cargo warehouse (China)')
            ->assertSee('Air Hub 1, Baiyun District, Guangzhou')
            ->assertSee('Sea Yard 9, Nansha Port, Guangzhou');

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.documents.supplier-card', ['customer_id' => $this->customer->id, 'method' => 'air']))
            ->assertOk()
            ->assertSee('Air cargo supplier card')
            ->assertSee('Air Hub 1, Baiyun District, Guangzhou')
            ->assertDontSee('Sea Yard 9, Nansha Port, Guangzhou');

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.documents.supplier-card', ['customer_id' => $this->customer->id, 'method' => 'sea']))
            ->assertOk()
            ->assertSee('Sea cargo supplier card')
            ->assertSee('Sea Yard 9, Nansha Port, Guangzhou')
            ->assertDontSee('Air Hub 1, Baiyun District, Guangzhou');
    }

    public function test_platform_owner_can_edit_separate_sea_warehouse(): void
    {
        $owner = User::factory()->create(['role' => 'system_admin', 'company_id' => null, 'is_active' => true]);

        $this->actingAs($owner)->put(route('owner.companies.update', $this->company), [
            'name' => $this->company->name,
            'contact_name' => $this->company->contact_name,
            'contact_email' => $this->company->contact_email,
            'contact_phone' => $this->company->contact_phone,
            'plan' => $this->company->plan,
            'staff_limit' => $this->company->staff_limit,
            'china_warehouse_address' => 'Air Base, Guangzhou',
            'china_warehouse_contact' => '+86 20 8888 1234',
            'has_separate_sea_warehouse' => true,
            'china_sea_warehouse_address' => 'Sea Terminal, Foshan',
            'china_sea_warehouse_contact' => '+86 20 8888 9999',
        ])->assertRedirect();

        $this->company->refresh();
        $this->assertTrue($this->company->hasSeparateSeaWarehouse());
        $this->assertSame('Sea Terminal, Foshan', $this->company->china_sea_warehouse_address);
    }

    public function test_sea_waybill_uses_sea_warehouse_address_when_separate_sea_is_enabled(): void
    {
        $this->company->update([
            'has_separate_sea_warehouse' => true,
            'china_warehouse_address' => 'Air Base, Guangzhou',
            'china_warehouse_contact' => '+86 20 8888 1111',
            'china_sea_warehouse_address' => 'Sea Terminal, Nansha',
            'china_sea_warehouse_contact' => '+86 20 8888 9999',
        ]);

        $consolidation = Consolidation::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-SEA-901',
            'status' => 'billed',
            'charge_amount' => 500,
        ]);
        $consolidation->packages()->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'PKG-SEA-901',
            'courier_tracking_number' => '435322493880901',
            'description' => 'Sea goods',
            'shipping_method' => 'sea',
            'current_status' => 'in_transit', 'secure_token' => 'toksea901',
        ]);

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.documents.waybill', $consolidation))
            ->assertOk()
            ->assertSee('Sea Terminal, Nansha')
            ->assertSee('+86 20 8888 9999');
    }

    public function test_settings_page_and_single_mode_dashboard_expose_air_sea_props(): void
    {
        $warehouse = Warehouse::create([
            'company_id' => $this->company->id,
            'name' => 'Guangzhou Air Hub',
            'code' => 'CN-01',
            'country_code' => 'CN',
            'city' => 'Guangzhou',
            'shipping_method' => 'air',
            'timezone' => 'Asia/Shanghai',
            'is_active' => true,
        ]);

        $this->withSession(['customer_phone_digits' => '233245550142'])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('companies.0.has_separate_sea_warehouse', false)
                ->has('companies.0.warehouse_addresses', 1)
                ->where('companies.0.warehouse_addresses.0.method', 'both')
            );

        $this->actingAs($this->admin)
            ->get(route('company.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.has_separate_sea_warehouse', false)
                ->where('warehouses.0.id', $warehouse->id)
                ->where('warehouses.0.shipping_method', 'air')
            );
    }

    public function test_owner_edit_page_exposes_air_sea_props(): void
    {
        $owner = User::factory()->create(['role' => 'system_admin', 'company_id' => null, 'is_active' => true]);

        $this->actingAs($owner)
            ->get(route('owner.companies.edit', $this->company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.has_separate_sea_warehouse', false)
                ->where('company.china_warehouse_contact', '+86 20 8888 1234')
            );
    }
}
