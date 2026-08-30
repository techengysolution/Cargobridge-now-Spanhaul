<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The traditional practice: a shipping company hands each importer a mark of
 * their own — the person's name plus a unique number — attached to the
 * warehouse address. Spanhaul now generates that mark automatically, one per
 * company, registers it against the importer, and prints it into the address
 * block they copy.
 */
class ShippingMarkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_a_new_importer_gets_a_mark_built_from_their_name(): void
    {
        $company = Company::firstOrFail();

        $customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-9001',
            'name' => 'Akosua Mensah',
            'phone' => '+233 20 123 9001',
            'communication_consent' => true,
            'consent_recorded_at' => now(),
            'is_active' => true,
        ]);

        $this->assertNotNull($customer->shipping_mark);
        $this->assertStringStartsWith('AKOSUA MENSAH-', $customer->shipping_mark);
        $this->assertMatchesRegularExpression('/-\d{3,}$/', $customer->shipping_mark);
    }

    public function test_two_importers_with_the_same_name_get_different_marks(): void
    {
        $company = Company::firstOrFail();

        $first = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9101',
            'name' => 'Yaw Darko', 'phone' => '+233 20 123 9101',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $second = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9102',
            'name' => 'Yaw Darko', 'phone' => '+233 20 123 9102',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $this->assertNotSame($first->shipping_mark, $second->shipping_mark);
    }

    public function test_the_same_person_at_two_companies_gets_two_different_marks(): void
    {
        $first = Company::firstOrFail();
        $second = Company::create([
            'name' => 'Second Line Cargo', 'slug' => 'second-line',
            'contact_name' => 'S', 'contact_email' => 's@test.test', 'contact_phone' => '+233 20 000 1111',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);

        $atFirst = Customer::create([
            'company_id' => $first->id, 'customer_code' => 'C-9201',
            'name' => 'Efi Ansah', 'phone' => '+233 24 555 9201',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $atSecond = Customer::create([
            'company_id' => $second->id, 'customer_code' => 'C-9201',
            'name' => 'Efi Ansah', 'phone' => '+233 24 555 9201',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $this->assertStringStartsWith('EFI ANSAH-', $atFirst->shipping_mark);
        $this->assertStringStartsWith('EFI ANSAH-', $atSecond->shipping_mark);
        $this->assertNotSame($atFirst->shipping_mark, $atSecond->shipping_mark,
            'Each company registers its own mark for the same person.');
    }

    public function test_a_pasted_mark_delivers_the_carton_to_its_registered_owner(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::firstOrFail();
        $warehouse = Warehouse::where('company_id', $company->id)->firstOrFail();

        $customer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9301',
            'name' => 'Kwesi Appiah', 'phone' => '+233 24 555 9301',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        // The carton arrives bearing exactly the mark the app gave Kwesi.
        $this->actingAs($admin)->post(route('receive.bulk'), [
            'warehouse_id' => $warehouse->id,
            'tracking_numbers' => 'MARK-TRK-9301 '.$customer->shipping_mark,
        ])->assertSessionHasNoErrors();

        $package = \App\Models\Package::where('courier_tracking_number', 'MARK-TRK-9301')->firstOrFail();
        $this->assertSame($customer->id, $package->customer_id);
        $this->assertSame('received_verified_china', $package->current_status);
    }

    public function test_the_importer_sees_their_updates_inside_the_app(): void
    {
        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);

        $this->withSession(['customer_phone_digits' => $phone])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->has('updates')
                ->whereType('updates.0.rendered_message', 'string')
                ->whereType('updates.0.package.internal_package_id', 'string'));
    }

    public function test_the_importer_portal_shows_the_mark_and_the_copy_includes_it(): void
    {
        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);

        $this->withSession(['customer_phone_digits' => $phone])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->where('companies.0.shipping_mark', $customer->shipping_mark));
    }
}
