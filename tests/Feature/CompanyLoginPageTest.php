<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * A freight company's own sign-in page: /{slug}/login on the staff address.
 *
 * The staff address is shared by every freight company, so the page is the only
 * place a company can be seen before sign-in. These tests hold the rule that the
 * page carries that company's name, logo and colour, and that an unknown or
 * suspended company gets a 404 rather than someone else's branding.
 */
class CompanyLoginPageTest extends TestCase
{
    use RefreshDatabase;

    private function company(array $overrides): Company
    {
        $slug = $overrides['slug'];

        return Company::create(array_merge([
            'name' => 'Test Co', 'slug' => $slug,
            'contact_name' => 'C', 'contact_email' => $slug.'@carrier.test', 'contact_phone' => '+233 20 000 0001',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ], $overrides));
    }

    private function staffHost(): string
    {
        return (string) config('portals.staff_domain');
    }

    public function test_company_page_shows_that_companys_name_and_colour(): void
    {
        $company = $this->company([
            'name' => 'Acme Translog',
            'slug' => 'acme-translog-k2f9',
            'brand_color' => '#7A1F3D',
            'status' => 'active',
        ]);

        $this->get('https://'.$this->staffHost().'/'.$company->slug.'/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('company.name', 'Acme Translog')
                ->where('company.slug', 'acme-translog-k2f9')
                ->where('company.brand_color', '#7A1F3D'));
    }

    public function test_company_without_a_colour_falls_back_to_the_house_colour(): void
    {
        $company = $this->company([
            'slug' => 'plain-co-a1b2',
            'brand_color' => null,
            'status' => 'active',
        ]);

        $this->get('https://'.$this->staffHost().'/'.$company->slug.'/login')
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.brand_color', '#16324F'));
    }

    public function test_unknown_company_is_not_found(): void
    {
        $this->get('https://'.$this->staffHost().'/no-such-company-zz99/login')
            ->assertNotFound();
    }

    public function test_suspended_company_is_not_found(): void
    {
        $company = $this->company([
            'slug' => 'paused-co-c3d4',
            'status' => 'suspended',
        ]);

        $this->get('https://'.$this->staffHost().'/'.$company->slug.'/login')
            ->assertNotFound();
    }

    public function test_generic_staff_login_has_no_company(): void
    {
        $this->get('https://'.$this->staffHost().'/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('company', null));
    }
}
