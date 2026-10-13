<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Each freight company has its own sign-in page (/{slug}/login) on the staff address
 * and on the importer address, and its own app manifest. A suspended or unknown
 * company has neither. Owner decisions, 11 Oct 2026
 * (docs/login-redesign-brief-20261011.md, sections 12-19).
 */
class CompanyAppAndLoginTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->company = User::where('email', 'admin@techengysolutions.com')->firstOrFail()->company;
        $this->company->update(['status' => 'active', 'name' => 'Goldfields Translog', 'brand_color' => '#C08A22']);
    }

    private function staff(string $path): string
    {
        return 'http://'.config('portals.staff_domain').$path;
    }

    private function importer(string $path): string
    {
        return 'http://'.config('portals.customer_domain').$path;
    }

    public function test_staff_company_manifest_is_the_companys_own_app(): void
    {
        $this->getJson($this->staff("/{$this->company->slug}/manifest.webmanifest"))
            ->assertOk()
            ->assertJsonPath('id', "/{$this->company->slug}/login")
            ->assertJsonPath('name', 'Goldfields Translog')
            ->assertJsonPath('start_url', "/{$this->company->slug}/login")
            ->assertJsonPath('theme_color', '#C08A22')
            ->assertJsonPath('icons.0.src', '/images/staff-pwa-192.png');
    }

    public function test_generic_staff_manifest_is_unchanged(): void
    {
        $this->getJson($this->staff('/manifest.webmanifest'))
            ->assertOk()
            ->assertJsonPath('id', '/')
            ->assertJsonPath('start_url', '/login');
    }

    public function test_importer_company_manifest_is_the_companys_own_app(): void
    {
        $this->getJson($this->importer("/{$this->company->slug}/manifest.webmanifest"))
            ->assertOk()
            ->assertJsonPath('id', "/{$this->company->slug}/login")
            ->assertJsonPath('name', 'Goldfields Translog')
            ->assertJsonPath('icons.0.src', '/images/pwa-192.png');
    }

    public function test_suspended_or_unknown_company_has_no_manifest(): void
    {
        $this->company->update(['status' => 'suspended']);

        $this->getJson($this->staff("/{$this->company->slug}/manifest.webmanifest"))->assertNotFound();
        $this->getJson($this->importer("/{$this->company->slug}/manifest.webmanifest"))->assertNotFound();
        $this->getJson($this->staff('/no-such-company-zz99/manifest.webmanifest'))->assertNotFound();
    }

    public function test_staff_company_login_page_points_at_its_manifest(): void
    {
        $this->get($this->staff("/{$this->company->slug}/login"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('manifestUrl', "/{$this->company->slug}/manifest.webmanifest")
                ->where('company.name', 'Goldfields Translog'));
    }

    public function test_importer_company_login_page_shows_the_companys_branding(): void
    {
        $this->get($this->importer("/{$this->company->slug}/login"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Auth/Login')
                ->where('manifestUrl', "/{$this->company->slug}/manifest.webmanifest")
                ->where('company.name', 'Goldfields Translog')
                ->where('company.brand_color', '#C08A22'));
    }

    public function test_generic_importer_login_has_no_company(): void
    {
        $this->get($this->importer('/login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Auth/Login')
                ->where('company', null));
    }

    public function test_suspended_company_has_no_login_page(): void
    {
        $this->company->update(['status' => 'suspended']);

        $this->get($this->staff("/{$this->company->slug}/login"))->assertNotFound();
        $this->get($this->importer("/{$this->company->slug}/login"))->assertNotFound();
    }
}
