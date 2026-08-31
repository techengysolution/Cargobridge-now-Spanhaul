<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PackageExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
    }

    public function test_staff_can_export_the_filtered_package_list_as_a_tenant_safe_csv(): void
    {
        $included = $this->makePackage($this->admin->company_id, 'EXPORT-INCLUDED', 'air', '=HYPERLINK("https://bad.example")');
        $excludedByFilter = $this->makePackage($this->admin->company_id, 'EXPORT-SEA-EXCLUDED', 'sea');

        $otherCompany = Company::create([
            'name' => 'Other Freight',
            'slug' => 'other-freight-export',
            'status' => 'active',
        ]);
        $otherTenant = $this->makePackage($otherCompany->id, 'EXPORT-OTHER-TENANT', 'air');

        $response = $this->actingAs($this->admin)->get(route('packages.export', [
            'search' => 'EXPORT',
            'method' => 'air',
            'status' => 'package_expected',
        ]));

        $response->assertOk();
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment; filename=spanhaul-packages-', $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Internal package ID\",\"Courier tracking number\"", $csv);
        $this->assertStringContainsString($included->internal_package_id, $csv);
        $this->assertStringNotContainsString($excludedByFilter->internal_package_id, $csv);
        $this->assertStringNotContainsString($otherTenant->internal_package_id, $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'Spreadsheet formulas must be neutralised.');
    }

    public function test_the_package_details_page_opens_for_staff(): void
    {
        $package = Package::where('company_id', $this->admin->company_id)->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('packages.show', $package))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Packages/Show')
                ->where('package.id', $package->id));
    }

    private function makePackage(int $companyId, string $tracking, string $method, ?string $description = null): Package
    {
        return Package::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-'.strtoupper(Str::random(12)),
            'courier_tracking_number' => $tracking,
            'description' => $description,
            'shipping_method' => $method,
            'current_status' => 'package_expected',
        ]);
    }
}
