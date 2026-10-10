<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Slice 8 — the embeddable "Track My Cargo" widget.
 *
 * The widget is the tracking page with the site chrome off: the same
 * resolution, the same confidentiality baseline, an `embed` flag the page
 * uses to drop the house header, sales surfaces and footer — and to keep
 * the company masthead and the Spanhaul attribution, which is the whole
 * point of a widget living on somebody else's website.
 */
class WidgetTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const OURS = '#1F5C3D';

    private const LOGO = 'data:image/png;base64,SLICE8WIDGETLOGO';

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
                'name' => 'Widget Importer',
                'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
                'location' => 'Accra',
                'is_active' => true,
            ]);
        }

        return Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-WIDG-'.random_int(1000, 9999),
            'courier_tracking_number' => 'YT'.random_int(1000000000000, 9999999999999),
            'shipping_method' => 'air',
            'current_status' => 'received_verified_china',
        ]);
    }

    /** The data-page payload the browser hydrates the page from. */
    private function payload(TestResponse $response): array
    {
        $this->assertMatchesRegularExpression('/data-page="[^"]*"/', $response->getContent());
        preg_match('/data-page="([^"]*)"/', $response->getContent(), $m);

        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    }

    public function test_the_widget_renders_the_tracker_without_site_chrome(): void
    {
        $this->get($this->host().'/widget')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embed', true)
                ->where('query', '')
                ->where('searched', false)
                ->where('package', null));
    }

    public function test_the_widget_deep_link_resolves_and_sends_the_brand(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => self::OURS, 'logo_data' => self::LOGO]);
        $package = $this->makePackage($company);

        $this->get($this->host().'/widget/'.$package->secure_token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embed', true)
                ->where('searched', true)
                ->where('package.internal_id', $package->internal_package_id)
                ->where('package.company.name', $company->name)
                ->where('package.company.brand_color', self::OURS)
                ->where('package.company.logo_data', self::LOGO));
    }

    public function test_the_widget_sends_the_same_package_contract_as_the_tracking_page(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => self::OURS, 'logo_data' => self::LOGO]);
        $package = $this->makePackage($company);

        $tracking = $this->payload($this->get($this->host().'/track/'.$package->secure_token));
        $widget = $this->payload($this->get($this->host().'/widget/'.$package->secure_token));

        // The widget may show what the tracking page shows — nothing more.
        $this->assertSame($tracking['props']['package'], $widget['props']['package']);
        $this->assertTrue($widget['props']['embed']);
        $this->assertFalse($tracking['props']['embed']);
    }

    public function test_the_tracking_page_stays_the_house_page(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => self::OURS, 'logo_data' => self::LOGO]);
        $package = $this->makePackage($company);

        $this->get($this->host().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embed', false)
                ->where('package.company.brand_color', self::OURS));
    }
}
