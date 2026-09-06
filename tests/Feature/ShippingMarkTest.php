<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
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
            'location' => 'Accra',
            'phone' => '+233 20 123 9001',
            'communication_consent' => true,
            'consent_recorded_at' => now(),
            'is_active' => true,
        ]);

        $this->assertNotNull($customer->shipping_mark);
        $this->assertMatchesRegularExpression('/^TCL\(AKOSUA-ACCRA-\d{3,}\)$/', $customer->shipping_mark);
    }

    public function test_two_importers_with_the_same_name_get_different_marks(): void
    {
        $company = Company::firstOrFail();

        $first = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9101',
            'name' => 'Yaw Darko', 'location' => 'Kumasi', 'phone' => '+233 20 123 9101',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $second = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9102',
            'name' => 'Yaw Darko', 'location' => 'Kumasi', 'phone' => '+233 20 123 9102',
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
            'warehouse_receiver_prefix' => 'SLC',
        ]);

        $atFirst = Customer::create([
            'company_id' => $first->id, 'customer_code' => 'C-9201',
            'name' => 'Efi Ansah', 'location' => 'Tema', 'phone' => '+233 24 555 9201',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $atSecond = Customer::create([
            'company_id' => $second->id, 'customer_code' => 'C-9201',
            'name' => 'Efi Ansah', 'location' => 'Tema', 'phone' => '+233 24 555 9201',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $this->assertStringStartsWith('TCL(EFI-TEMA-', $atFirst->shipping_mark);
        $this->assertStringStartsWith('SLC(EFI-TEMA-', $atSecond->shipping_mark);
        $this->assertNotSame($atFirst->shipping_mark, $atSecond->shipping_mark,
            'Each company registers its own mark for the same person.');
    }

    public function test_legacy_unwrapped_marks_are_projected_with_the_current_receiver_prefix(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::firstOrFail();
        $customer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9299',
            'name' => 'Ama Owusu', 'location' => 'Accra', 'phone' => '+233 24 555 9299',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $number = str_pad((string) $customer->id, 3, '0', STR_PAD_LEFT);
        $legacyMark = 'AMA ACCRA-'.$number;
        $customer->update(['shipping_mark' => $legacyMark]);

        $this->actingAs($admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'DCL',
        ])->assertSessionHasNoErrors();
        $company->refresh();
        $currentMark = 'DCL(AMA-ACCRA-'.$number.')';

        $this->assertSame($legacyMark, $customer->fresh()->getRawOriginal('shipping_mark'));
        $this->assertSame($currentMark, $customer->fresh()->currentShippingMark($company));
        $this->assertTrue($customer->fresh()->matchesShippingMark($legacyMark, $company));
        $this->assertTrue($customer->fresh()->matchesShippingMark($currentMark, $company));

        $this->actingAs($admin)
            ->get(route('customers.index', ['search' => $currentMark]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('customers.data.0.id', $customer->id)
                ->where('customers.data.0.shipping_mark', $currentMark));

        auth()->logout();
        $this->post(route('customer.request-code'), ['phone' => $currentMark])
            ->assertRedirect(route('customer.verify'))
            ->assertSessionHasNoErrors();
    }

    public function test_current_and_earlier_prefixes_deliver_cartons_to_the_registered_owner(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::firstOrFail();
        $warehouse = Warehouse::where('company_id', $company->id)->firstOrFail();

        $customer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9301',
            'name' => 'Kwesi Appiah', 'location' => 'Takoradi', 'phone' => '+233 24 555 9301',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $originalMark = $customer->shipping_mark;

        $this->actingAs($admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'ABC',
        ])->assertSessionHasNoErrors();
        $intermediateMark = $customer->currentShippingMark($company->fresh());

        $this->actingAs($admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'DCL',
        ])->assertSessionHasNoErrors();
        $currentMark = $customer->currentShippingMark($company->fresh());

        // Cartons may have been labelled before either settings change. All
        // accepted prefixes resolve to the same stable importer identity.
        $this->actingAs($admin)->post(route('receive.bulk'), [
            'warehouse_id' => $warehouse->id,
            'tracking_numbers' => implode("\n", [
                'MARK-TRK-OLD '.$originalMark,
                'MARK-TRK-MID '.$intermediateMark,
                'MARK-TRK-NEW '.$currentMark,
            ]),
        ])->assertSessionHasNoErrors();

        foreach (['MARK-TRK-OLD', 'MARK-TRK-MID', 'MARK-TRK-NEW'] as $tracking) {
            $package = Package::where('courier_tracking_number', $tracking)->firstOrFail();
            $this->assertSame($customer->id, $package->customer_id);
            $this->assertSame('received_verified_china', $package->current_status);
        }
    }

    public function test_importer_sign_in_accepts_current_and_previous_receiver_prefixes(): void
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $company = Company::firstOrFail();
        $customer = Customer::firstOrFail();

        $this->actingAs($admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'MID',
        ])->assertSessionHasNoErrors();
        $middleMark = $customer->currentShippingMark($company->fresh());

        $this->actingAs($admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'DCL',
        ])->assertSessionHasNoErrors();
        $currentMark = $customer->currentShippingMark($company->fresh());
        auth()->logout();

        foreach ([$middleMark, $currentMark] as $mark) {
            $this->post(route('customer.request-code'), ['phone' => $mark])
                ->assertRedirect(route('customer.verify'))
                ->assertSessionHasNoErrors();
            $this->assertSame(
                preg_replace('/\D+/', '', $customer->phone),
                session('otp_phone'),
            );
        }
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

    public function test_the_importer_portal_provides_one_exact_personalized_copy_block(): void
    {
        $customer = Customer::firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);
        $expected = "Mark: {$customer->shipping_mark}\n"
            ."Contact: +86 138 0000 0000\n"
            ."Address: Room 402, Baiyun District, Guangzhou, Guangdong, China\n\n"
            .$customer->shipping_mark;

        $this->withSession(['customer_phone_digits' => $phone])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->where('customer.name', $customer->name)
                ->where('companies.0.shipping_mark', $customer->shipping_mark)
                ->where('companies.0.location', $customer->location)
                ->where('companies.0.warehouse_address_block', $expected));
    }

    public function test_changing_the_prefix_updates_staff_and_importer_marks_without_losing_the_stable_identity(): void
    {
        $company = Company::firstOrFail();
        $customer = Customer::firstOrFail();
        $originalStoredMark = $customer->getRawOriginal('shipping_mark');
        $admin = User::where('role', 'company_admin')->firstOrFail();

        $this->actingAs($admin)->put(route('company.settings.update'), [
            'warehouse_receiver_prefix' => 'NEW',
        ])->assertSessionHasNoErrors();
        $customer->update(['name' => 'Changed Name', 'location' => 'Tamale']);
        $company->refresh();
        $expectedMark = $customer->fresh()->currentShippingMark($company);

        $this->assertSame($originalStoredMark, $customer->fresh()->getRawOriginal('shipping_mark'));
        $this->assertStringStartsWith('NEW(', $expectedMark);
        $this->assertStringContainsString($expectedMark, $company->personalizedWarehouseAddress($customer->fresh()));

        $this->actingAs($admin)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('customers.data', fn ($customers) => collect($customers)
                    ->contains(fn ($row) => $row['id'] === $customer->id && $row['shipping_mark'] === $expectedMark)));

        $package = Package::where('customer_id', $customer->id)->firstOrFail();
        $package->update(['shipping_mark' => $originalStoredMark]);
        // The staff list is paginated (20/page) and the seeded packages share a
        // timestamp, so an old package can land on page 2. Narrow the list to this
        // package's unique courier number so the current mark is always visible.
        $this->actingAs($admin)
            ->get(route('packages.index', ['search' => $package->courier_tracking_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('packages.data', fn ($packages) => collect($packages)
                    ->contains(fn ($row) => $row['id'] === $package->id && $row['current_shipping_mark'] === $expectedMark)));

        auth()->logout();
        $phone = preg_replace('/\D+/', '', $customer->phone);
        $this->withSession(['customer_phone_digits' => $phone])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('companies.0.shipping_mark', $expectedMark));

        $newCustomer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-9998',
            'name' => 'New Importer', 'location' => 'Tamale', 'phone' => '+233 24 555 9998',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $this->assertStringStartsWith('NEW(NEW-TAMALE-', $newCustomer->shipping_mark);
    }

    public function test_a_legacy_first_name_and_location_placeholder_is_personalized_automatically(): void
    {
        $company = Company::firstOrFail();
        $customer = Customer::firstOrFail();
        $company->update([
            'china_warehouse_address' => "Mark: TCL(FIRST NAME AND LOCATION)\nContact: +86 123\nAddress: Legacy Guangzhou address\n\nTCL(FIRST NAME AND LOCATION)",
        ]);

        $this->assertSame(
            "Mark: {$customer->shipping_mark}\nContact: +86 123\nAddress: Legacy Guangzhou address\n\n{$customer->shipping_mark}",
            $company->personalizedWarehouseAddress($customer),
        );
    }
}
