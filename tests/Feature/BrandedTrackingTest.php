<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Slice 7 — company-branded tracking pages (server contract).
 *
 * The moment a tracking link resolves to a package, the page must be able
 * to wear the shipping company's brand. The brand is rendered by the
 * page component (masthead, accent tokens, the powered-by line), so the
 * rendered markup is covered by preview/render-check.mjs, which executes
 * the real component; this test pins the server side of the contract:
 * the page receives the company's name, logo and colour — and a company
 * that has chosen no branding sends exactly the house page, with nothing
 * for the page to brand with.
 */
class BrandedTrackingTest extends TestCase
{
    use RefreshDatabase;

    /** A colour no house token uses, so finding it proves where it came from. */
    private const OURS = '#1F5C3D';

    private const LOGO = 'data:image/png;base64,SLICE7BRANDLOGO';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function host(): string
    {
        return 'http://'.config('portals.customer_domain');
    }

    private function makePackage(?Company $company = null): Package
    {
        $company ??= Company::firstOrFail();

        $customer = Customer::where('company_id', $company->id)->first();
        if (! $customer) {
            $customer = Customer::create([
                'company_id' => $company->id,
                'customer_code' => 'C-'.Str::random(5),
                'name' => 'Brand Importer',
                'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
                'location' => 'Accra',
                'is_active' => true,
            ]);
        }

        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-BRAND-'.random_int(1000, 9999),
            'courier_tracking_number' => 'YT'.random_int(1000000000000, 9999999999999),
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]);
    }

    public function test_the_page_receives_everything_it_needs_to_wear_the_brand(): void
    {
        $company = Company::firstOrFail();
        $company->update([
            'brand_color' => self::OURS,
            'logo_data' => self::LOGO,
            'logo_path' => 'https://cdn.example.com/goldfileds-logo.png',
        ]);
        $package = $this->makePackage($company);

        $this->get($this->host().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('query', $package->secure_token)
                ->where('searched', true)
                ->where('package.internal_id', $package->internal_package_id)
                ->where('package.company.name', $company->name)
                ->where('package.company.brand_color', self::OURS)
                ->where('package.company.logo_data', self::LOGO)
                ->where('package.company.logo_path', 'https://cdn.example.com/goldfileds-logo.png')
                ->where('package.company.support_email', $company->support_email));
    }

    public function test_an_unbranded_company_sends_the_house_page_contract(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => null, 'logo_data' => null, 'logo_path' => null]);
        $package = $this->makePackage($company);

        $this->get($this->host().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('package.company.name', $company->name)
                ->where('package.company.brand_color', null)
                ->where('package.company.logo_data', null)
                ->where('package.company.logo_path', null));
    }

    public function test_the_search_page_sends_no_package_and_no_brand(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => self::OURS, 'logo_data' => self::LOGO]);

        $this->get($this->host().'/track')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('query', '')
                ->where('searched', false)
                ->where('package', null));
    }
}
