<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\CustomerInvite;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * A shipping company's own branding — the colour and logo it chooses.
 *
 * Spanhaul has a house style of its own, but an importer does not buy from
 * Spanhaul: they buy from the shipping company. So the colour and logo that
 * reach the importer's screen and the paperwork have to be that company's, and
 * a company that has chosen nothing has to fall back to the house colour
 * rather than to whatever default the interface happened to be written with.
 *
 * These tests exist because a house-style pass is exactly the kind of change
 * that quietly overwrites both — the platform's colours win, and nobody
 * notices until an importer is looking at another company's brand.
 */
class CompanyBrandingTest extends TestCase
{
    use RefreshDatabase;

    /** A colour no house token uses, so finding it proves where it came from. */
    private const OURS = '#7A1F3D';

    /** A second company's colour, used to prove brands do not leak sideways. */
    private const THEIRS = '#0B5C4A';

    private const HOUSE_NAVY = '#16324F';

    /**
     * Defaults a generated interface reaches for. None of these is a Spanhaul
     * colour, so none of them belongs anywhere in the interface source.
     */
    // Blue 3b82f6, red ef4444 and green 10b981 are the Bento design spec's status and
    // action colours. The owner approved them (5 Nov 2026), so they are no longer retired.
    private const RETIRED = ['2563eb', '16a34a', '6366f1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function staff(string $role = 'company_admin', ?Company $company = null): User
    {
        $company ??= Company::firstOrFail();

        return User::create([
            'company_id' => $company->id,
            'name' => 'Staff '.$role,
            'email' => 'staff.'.$role.'.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function companyNamed(string $name, string $suffix): Company
    {
        return Company::create([
            'name' => $name, 'slug' => Str::slug($name).'-'.$suffix,
            'contact_name' => 'C', 'contact_email' => $suffix.'@carrier.test', 'contact_phone' => '+233 20 000 0'.$suffix[0],
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    private function importer(Company $company, string $name = 'Brand Importer'): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(5),
            'name' => $name,
            'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'location' => 'Accra',
            'is_active' => true,
        ]);
    }

    /** A consolidation with one carton on it, enough to print a bill. */
    private function consolidationFor(Company $company, Customer $customer): Consolidation
    {
        $package = Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-'.Str::random(4),
            'courier_tracking_number' => '4'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'shipping_mark' => 'GT('.Str::random(6).')',
            'description' => 'Household goods',
            'expected_quantity' => 2,
            'received_quantity' => 2,
            'actual_weight' => 30.0,
            'length_cm' => 60, 'width_cm' => 40, 'height_cm' => 35,
            'current_status' => 'received_verified_china',
            'received_at' => now(),
        ]);

        $consolidation = Consolidation::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'reference' => 'CON-'.Str::random(6),
            'total_cbm' => 0.168,
            'rate_per_cbm' => 400.00,
            'currency' => 'GHS',
            'charge_amount' => 67.20,
            'amount_paid' => 0,
            'status' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $package->update(['consolidation_id' => $consolidation->id]);

        return $consolidation;
    }

    /** Act as an importer the way the portal recognises one: by phone digits. */
    private function asImporter(Customer $customer): static
    {
        return $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', $customer->phone)]);
    }

    // --------------------------------------------------- the importer's screen

    public function test_the_colour_and_logo_a_company_chooses_reach_their_importer(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => self::OURS, 'logo_data' => 'data:image/png;base64,BRANDLOGO']);

        $customer = $this->importer($company);

        $this->asImporter($customer)
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('companies.0.brand_color', self::OURS)
                ->where('companies.0.logo_data', 'data:image/png;base64,BRANDLOGO'));
    }

    public function test_a_company_colour_reaches_the_paperwork_its_importer_is_given(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => self::OURS]);

        $customer = $this->importer($company);
        $consolidation = $this->consolidationFor($company, $customer);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.bill', $consolidation))
            ->assertOk()
            ->assertSee('--brand:'.self::OURS, false);
    }

    public function test_branding_saved_in_settings_is_the_branding_the_importer_then_sees(): void
    {
        $company = Company::firstOrFail();
        $customer = $this->importer($company);

        $this->actingAs($this->staff('company_admin', $company))
            ->put(route('company.settings.update'), [
                'brand_color' => self::OURS,
                'logo_data' => 'data:image/png;base64,SAVEDBRAND',
            ])
            ->assertRedirect();

        $this->assertSame(self::OURS, $company->fresh()->brand_color);

        $this->asImporter($customer)
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('companies.0.brand_color', self::OURS)
                ->where('companies.0.logo_data', 'data:image/png;base64,SAVEDBRAND'));
    }

    public function test_one_companys_colour_never_reaches_another_companys_importer(): void
    {
        $ours = Company::firstOrFail();
        $ours->update(['brand_color' => self::OURS]);

        $theirs = $this->companyNamed('Other Carrier', 'other');
        $theirs->update(['brand_color' => self::THEIRS]);

        $customer = $this->importer($ours);

        $this->asImporter($customer)
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('companies.0.brand_color', self::OURS))
            ->assertDontSee(self::THEIRS);
    }

    // ------------------------------------------- a company that has chosen nothing

    public function test_a_company_that_has_chosen_nothing_shows_the_house_colour(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => null, 'logo_data' => null]);

        $customer = $this->importer($company);
        $consolidation = $this->consolidationFor($company, $customer);

        // The importer's screen, and the paperwork they are handed, both fall
        // back to the house colour — never to a colour we retired.
        $this->asImporter($customer)
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('companies.0.brand_color', self::HOUSE_NAVY));

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.bill', $consolidation))
            ->assertOk()
            ->assertSee('--brand:'.self::HOUSE_NAVY, false)
            ->assertDontSee('#2563eb');
    }

    public function test_the_join_screen_falls_back_to_the_house_colour_too(): void
    {
        $company = Company::firstOrFail();
        $company->update(['brand_color' => null, 'logo_data' => null]);

        $invite = CustomerInvite::create([
            'company_id' => $company->id,
            'token' => Str::random(40),
            'expires_at' => now()->addHours(CustomerInvite::LIFETIME_HOURS),
        ]);

        $this->get('http://'.config('portals.customer_domain').'/join/'.$invite->token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('company.brand_color', self::HOUSE_NAVY));
    }

    // ------------------------------------------------------------------ the source

    public function test_the_interface_carries_no_off_brand_default_colours(): void
    {
        $offenders = [];

        foreach (['resources/js', 'resources/css', 'app/Http'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                $contents = File::get($file);
                $path = str_replace(base_path().'/', '', $file->getPathname());

                // The rebuilt bundle is output, not source, and is checked by
                // the palette sweep instead.
                if (str_contains($path, 'public/build')) {
                    continue;
                }

                foreach (self::RETIRED as $colour) {
                    if (stripos($contents, $colour) !== false) {
                        $offenders[] = $path.' → #'.$colour;
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Off-brand defaults found:\n  ".implode("\n  ", $offenders));
    }
}
