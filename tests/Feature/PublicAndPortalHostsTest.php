<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * One host per job, and the two public ones forward to each other.
 *
 * Owner, 26 September 2026: *"Customer portal on track and public on
 * spanhaul."*
 *
 *   spanhaul…  the website: home, pricing, faq, contact, legal, sitemap.
 *   track…     the importer portal: tracking, sign-in, dashboard, packages,
 *              documents — and the public "how to track" guide.
 *   freight…   the staff portal (see StaffAddressMoveTest).
 *   control…   the owner console.
 *
 * The property that matters most is the one a visitor notices: the address on
 * the business card meets them with the website, and the address an importer
 * was texted meets them with the portal — neither one renders the other's
 * screens, and a link written before the move still arrives somewhere real, one
 * permanent redirect later.
 */
class PublicAndPortalHostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function publicHost(): string
    {
        return (string) config('portals.legacy_domain');
    }

    private function portalHost(): string
    {
        return (string) config('portals.customer_domain');
    }

    /** @return list<array{0: string, 1: string}> */
    private function websitePages(): array
    {
        return [
            ['/', 'Welcome'],
            ['/about', 'Welcome'],
            ['/pricing', 'Sales/Pricing'],
            ['/for-shipping-companies', 'Sales/Companies'],
            ['/contact', 'Sales/Contact'],
            ['/faq', 'Sales/Faq'],
            ['/how-it-works', 'Sales/HowItWorks'],
            ['/calculator', 'Sales/CostEstimator'],
            ['/schedule', 'Sales/Schedule'],
            ['/privacy', 'Legal/Privacy'],
            ['/terms', 'Legal/Terms'],
        ];
    }

    public function test_the_website_is_served_on_the_public_address(): void
    {
        foreach ($this->websitePages() as [$path, $component]) {
            $this->get('https://'.$this->publicHost().$path)
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component($component));
        }
    }

    public function test_the_sitemap_lists_the_website_and_the_tracking_pages(): void
    {
        $body = (string) $this->get('https://'.$this->publicHost().'/sitemap.xml')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('https://'.$this->publicHost().'/pricing', $body);
        $this->assertStringContainsString('https://'.$this->publicHost().'/faq', $body);
        // The sitemap lists the website only. A sitemap on this host cannot list
        // URLs on the importer host (SEO audit F9, approved 13 Oct 2026).
        $this->assertStringNotContainsString('https://'.$this->portalHost().'/guide', $body);
        // Nothing internal.
        $this->assertStringNotContainsString('/companies', $body);
        $this->assertStringNotContainsString('/dashboard', $body);
    }

    public function test_the_importer_portal_is_served_on_the_tracking_host(): void
    {
        $host = $this->portalHost();

        $this->get('https://'.$host.'/')->assertOk();
        $this->get('https://'.$host.'/guide')->assertOk();
        $this->get('https://'.$host.'/login')->assertOk();
        $this->get('https://'.$host.'/track/ABC123')->assertOk();
    }

    public function test_the_website_host_forwards_a_portal_path_to_the_portal(): void
    {
        $service = $this->publicHost();
        $portal = $this->portalHost();

        // Only paths that belong to the importer portal ALONE. Where a path
        // exists on both portals (/login, /dashboard, /packages, /problems,
        // /guide) the staff host wins, because the person typing a bare portal
        // path on the company's own address is staff — importers arrive by link.
        // The owner was asked on 26 September and answered on the 27th:
        // "Staff-first for shared sign-in paths." So this is his rule now, not
        // ours; the live hosts were measured afterwards and agree (all five
        // 301 from spanhaul… to freight…).
        // StaffAddressMoveTest asserts that half of the rule; this asserts the
        // other half, where there is nothing to be ambiguous about.
        // GET pages only: /login-pin is a POST endpoint, and a GET to it is a
        // 404 wherever you ask, which is the honest answer.
        $importerPaths = ['documents', 'documents/statement', 'documents/bill/9', 'estimates',
            'set-pin', 'verify', 'join/example-token'];

        foreach ($importerPaths as $path) {
            $this->get('https://'.$service.'/'.$path)
                ->assertStatus(301, "/{$path} should be one hop to the portal")
                ->assertRedirect('https://'.$portal.'/'.$path);
        }
    }

    public function test_the_tracking_host_forwards_a_website_path_to_the_website(): void
    {
        $portal = $this->portalHost();
        $service = $this->publicHost();

        foreach (['pricing', 'faq', 'about', 'how-it-works', 'calculator', 'schedule', 'contact', 'privacy', 'terms', 'sitemap.xml'] as $path) {
            $this->get('https://'.$portal.'/'.$path)
                ->assertStatus(301, "/{$path} moved to the website and must forward")
                ->assertRedirect('https://'.$service.'/'.$path);
        }

        // A query string survives, because campaign links carry one.
        $this->get('https://'.$portal.'/pricing?utm_source=whatsapp')
            ->assertStatus(301)
            ->assertRedirect('https://'.$service.'/pricing?utm_source=whatsapp');
    }

    public function test_neither_public_host_invents_a_page_nobody_serves(): void
    {
        $this->get('https://'.$this->publicHost().'/a-path-that-never-existed')->assertNotFound();
        $this->get('https://'.$this->portalHost().'/a-path-that-never-existed')->assertNotFound();
    }

    public function test_the_tracking_host_never_renders_the_website(): void
    {
        // The reverse of the rule the owner gave for spanhaul: the portal host
        // serves the portal, and the website is one hop away.
        $response = $this->get('https://'.$this->portalHost().'/pricing');

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertStringContainsString($this->publicHost(), (string) $response->headers->get('location'));
    }

    public function test_the_shared_link_map_points_each_name_at_its_own_host(): void
    {
        // The public chrome links across hosts, and one of those links (the staff
        // sign-in) is pruned out of the public route table on purpose — so the
        // server sends the URLs. This is what keeps those links clickable.
        foreach ([$this->publicHost(), $this->portalHost()] as $host) {
            $links = $this->get('https://'.$host.'/')->assertOk()->viewData('page')['props']['site']['links'];

            $this->assertSame('https://'.$this->publicHost().'/pricing', $links['pricing']);
            // (Laravel's route() gives a host root without a trailing slash.)
            $this->assertSame('https://'.$this->portalHost(), $links['track']);
            $this->assertSame('https://'.$this->portalHost().'/login', $links['importerSignIn']);
            $this->assertSame('https://'.config('portals.staff_domain').'/login', $links['staffSignIn']);

            // No Ziggy route name in the map: a public page's HTML must not
            // carry the internal route table's vocabulary (LocalizationTest).
            foreach (array_keys($links) as $key) {
                $this->assertStringNotContainsString('.', $key, 'the link map must not be keyed by route name');
            }
        }
    }

    public function test_a_forward_is_not_remembered_by_the_browser(): void
    {
        // A 301 is permanent for a search engine and must not be permanent for
        // the browser that is looking at it: the host map has changed three
        // times in two days, and a remembered redirect hides the newest one.
        // The owner met exactly that on 26 September 2026.
        $forwards = [
            'https://'.$this->publicHost().'/login',
            'https://'.$this->publicHost().'/documents',
            'https://'.$this->portalHost().'/pricing',
            'https://'.$this->publicHost().'/owner/companies',
        ];

        foreach ($forwards as $url) {
            $response = $this->get($url);

            $this->assertSame(301, $response->getStatusCode(), "{$url} should still be a permanent move");
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), "{$url} would be cached by a browser");
        }
    }

    public function test_the_public_address_no_longer_answers_a_staff_path(): void
    {
        // The staff portal is the one thing that must never be served here again
        // (the owner said so on 26 September: "that and it alone is supposed to
        // be on the freight.techengysolutions.com").
        $staff = (string) config('portals.staff_domain');

        $this->get('https://'.$this->publicHost().'/login')
            ->assertStatus(301)
            ->assertRedirect('https://'.$staff.'/login');
    }
}
