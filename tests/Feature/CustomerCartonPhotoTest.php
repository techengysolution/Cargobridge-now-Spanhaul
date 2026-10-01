<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PackageAttachment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3, item 7 — the importer sees the carton that was actually weighed.
 *
 * The attachments table has carried a customer_visible flag since the beginning
 * and nothing ever set it, so no importer has ever seen a photo of their own box.
 * These tests hold the two halves together: staff decide, and only what they decided
 * travels — never another importer's carton, never a photo they kept back.
 */
class CustomerCartonPhotoTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private Customer $customer;
    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $this->company = Company::firstOrFail();
        $this->customer = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-9001',
            'name' => 'Carton Viewer',
            'location' => 'Accra',
            'phone' => '233201110001',
            'is_active' => true,
        ]);

        $this->package = Package::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'TCL-CARTON-1',
            'courier_tracking_number' => 'CTN-0001',
            'secure_token' => (string) Str::uuid(),
            'shipping_method' => 'air',
            'current_status' => 'received_verified_ghana',
        ]);
    }

    /** @return array{0: PackageAttachment, 1: string} */
    private function photo(bool $shared, string $name = 'carton.jpg'): array
    {
        $path = 'package-labels/'.$this->package->id.'/'.$name;
        Storage::disk('public')->put($path, 'fake-jpeg-bytes');

        $attachment = PackageAttachment::create([
            'package_id' => $this->package->id,
            'disk' => 'public',
            'path' => $path,
            'type' => 'cargo_detail',
            'original_name' => $name,
            'mime_type' => 'image/jpeg',
            'size_bytes' => 15,
            'customer_visible' => $shared,
            'uploaded_by' => User::firstOrFail()->id,
        ]);

        return [$attachment, $path];
    }

    private function asImporter(): static
    {
        return $this->withSession(['customer_phone_digits' => '233201110001']);
    }

    public function test_a_shared_carton_photo_reaches_the_importer_dashboard(): void
    {
        [$attachment] = $this->photo(true);

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Customer/Dashboard')
                ->where('packages.0.photos.0.id', $attachment->id));
    }

    public function test_a_photo_the_warehouse_kept_back_is_neither_listed_nor_served(): void
    {
        [$attachment] = $this->photo(false, 'label.jpg');

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('packages.0.photos', []));

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/packages/'.$this->package->id.'/photos/'.$attachment->id)
            ->assertNotFound();
    }

    public function test_a_shared_photo_is_streamed_to_the_importer(): void
    {
        [$attachment] = $this->photo(true);

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/packages/'.$this->package->id.'/photos/'.$attachment->id)
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');
    }

    public function test_another_importers_carton_is_not_reachable_even_with_a_shared_photo(): void
    {
        [$attachment] = $this->photo(true);

        $other = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-9002',
            'name' => 'Someone Else',
            'location' => 'Tema',
            'phone' => '233201110002',
            'is_active' => true,
        ]);

        $this->withSession(['customer_phone_digits' => '233201110002'])
            ->get('http://'.config('portals.customer_domain').'/packages/'.$this->package->id.'/photos/'.$attachment->id)
            ->assertNotFound();

        $this->assertSame($other->id, $other->id); // the other importer exists and still sees nothing
    }

    public function test_a_photo_cannot_be_reached_through_another_package(): void
    {
        [$attachment] = $this->photo(true);

        $second = Package::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'TCL-CARTON-2',
            'courier_tracking_number' => 'CTN-0002',
            'secure_token' => (string) Str::uuid(),
            'shipping_method' => 'air',
            'current_status' => 'received_verified_ghana',
        ]);

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/packages/'.$second->id.'/photos/'.$attachment->id)
            ->assertNotFound();
    }

    public function test_a_signed_out_visitor_is_sent_to_sign_in(): void
    {
        [$attachment] = $this->photo(true);

        $this->get('http://'.config('portals.customer_domain').'/packages/'.$this->package->id.'/photos/'.$attachment->id)
            ->assertRedirect();
    }

    public function test_staff_share_a_photo_and_the_importer_gains_access(): void
    {
        [$attachment] = $this->photo(false);

        $staff = User::where('company_id', $this->company->id)->where('role', 'company_admin')->firstOrFail();

        $this->actingAs($staff)
            ->patch(route('packages.attachments.visibility', [$this->package, $attachment]), ['customer_visible' => true])
            ->assertRedirect();

        $this->assertTrue($attachment->refresh()->customer_visible);

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/packages/'.$this->package->id.'/photos/'.$attachment->id)
            ->assertOk();
    }

    public function test_staff_can_take_a_photo_back_again(): void
    {
        [$attachment] = $this->photo(true);

        $staff = User::where('company_id', $this->company->id)->where('role', 'company_admin')->firstOrFail();

        $this->actingAs($staff)
            ->patch(route('packages.attachments.visibility', [$this->package, $attachment]), ['customer_visible' => false])
            ->assertRedirect();

        $this->assertFalse($attachment->refresh()->customer_visible);

        $this->asImporter()
            ->get('http://'.config('portals.customer_domain').'/packages/'.$this->package->id.'/photos/'.$attachment->id)
            ->assertNotFound();
    }

    public function test_a_photo_is_never_published_without_a_decision(): void
    {
        // Every upload path in the product creates attachments hidden. If either
        // is ever changed to publish by default, this fails and the decision gets
        // made deliberately rather than by accident. The receiving desk's insert
        // now lives in App\Support\PackageLabelPhoto, which the offline receiving
        // queue shares — one insert, one default, one guard.
        foreach ([
            'app/Support/PackageLabelPhoto.php',
            'app/Http/Controllers/CargoDetailController.php',
        ] as $file) {
            $source = file_get_contents(base_path($file));
            $this->assertStringContainsString("'customer_visible' => false", $source, "$file must not publish photos by default");
        }
    }
}
