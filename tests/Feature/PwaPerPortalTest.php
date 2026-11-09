<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One address, one job — for good.
 *
 * Owner, 26 September 2026: *"Can the track always remain the tracking portal
 * and the spanhaul always remain the public and the freight always remain the
 * staff portal and the control always remain the control portal? I say that
 * because when you download any of the apps, the domain changes to the spanhaul
 * or track domain."*
 *
 * Two promises are in that question, and this file holds both:
 *
 *   1. each address serves its own portal and nothing else (the lane);
 *   2. the app you install from an address opens THAT address — which it did
 *      not, visibly: every host served one manifest, one name ("Spanhaul") and
 *      one icon, so the apps were indistinguishable and the only difference was
 *      the address they were installed from. The website served an installable
 *      app at all, which is how a home-screen icon ends up opening a marketing
 *      page.
 */
class PwaPerPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function host(string $lane): string
    {
        return (string) config('portals.'.match ($lane) {
            'public' => 'legacy_domain',
            'tracking' => 'customer_domain',
            'staff' => 'staff_domain',
            'control' => 'owner_domain',
        });
    }

    /**
     * Where each address's front door leads, with nobody signed in.
     *
     * @return list<array{0: string, 1: int, 2: string|null}>
     */
    private function lanes(): array
    {
        return [
            // lane,        status, expected location fragment (null = serves a page)
            ['public', 200, null],                 // the website
            ['tracking', 200, null],               // "Track your package"
            ['staff', 302, '/login'],              // the staff sign-in
            ['control', 302, '/login'],            // the owner sign-in
        ];
    }

    public function test_each_address_serves_its_own_front_door(): void
    {
        foreach ($this->lanes() as [$lane, $status, $location]) {
            $response = $this->get('https://'.$this->host($lane).'/');

            $this->assertSame($status, $response->getStatusCode(), "{$lane} / answered {$response->getStatusCode()}");

            if ($location !== null) {
                $this->assertStringContainsString($location, (string) $response->headers->get('location'), "{$lane} / went somewhere unexpected");
            }
        }
    }

    public function test_each_portal_offers_its_own_app_under_its_own_name(): void
    {
        $names = [];

        foreach (['tracking', 'staff', 'control'] as $lane) {
            $manifest = $this->get('https://'.$this->host($lane).'/manifest.webmanifest')
                ->assertOk()
                ->json();

            $names[$lane] = $manifest['name'];

            /* An app opens on its own address, always. `/` is that address for
               the tracking and control apps; the STAFF app opens its own sign-in
               instead, because on 26 September 2026 the owner's installed staff
               app opened onto a page that was not the staff portal: `/` on that
               host had redirected in the past, a phone remembered it, and the
               app was handing the person the wrong address. Opening the sign-in
               costs a signed-in staff member nothing (they are sent straight to
               the dashboard) and removes the hop entirely. Either way it must be
               an address on this lane's own host and inside its own scope. */
            $expected = in_array($lane, ['staff', 'tracking'], true) ? '/login' : '/';
            $this->assertSame($expected, $manifest['start_url'], "{$lane}'s app must start on its own address");
            $this->assertSame('/', $manifest['scope'], "{$lane}'s app must stay on its own address");
            $this->assertStringStartsWith('/', $manifest['start_url'], 'a start_url must be inside the scope');
        }

        // …and two apps on one home screen must not be called the same thing.
        $this->assertSame(3, count(array_unique($names)), 'the three apps need three names: '.implode(' / ', $names));
        $this->assertSame('Spanhaul Tracking', $names['tracking']);
        $this->assertSame('Spanhaul Staff', $names['staff']);
        $this->assertSame('Spanhaul Control', $names['control']);
    }

    public function test_each_app_carries_its_own_icon(): void
    {
        $icons = [];

        foreach (['tracking', 'staff', 'control'] as $lane) {
            $manifest = $this->get('https://'.$this->host($lane).'/manifest.webmanifest')->assertOk()->json();
            $icons[$lane] = $manifest['icons'][0]['src'];

            $this->assertStringStartsWith('/images/', $icons[$lane], "{$lane}'s icon must be served from its own webroot");
        }

        $this->assertSame('/images/pwa-192.png', $icons['tracking']);
        $this->assertSame('/images/staff-pwa-192.png', $icons['staff']);
        $this->assertSame('/images/control-pwa-192.png', $icons['control']);
    }

    public function test_the_two_apps_do_not_share_a_picture(): void
    {
        // What the owner actually met, 26 September 2026: two icons on his home
        // screen, two rows apart, both arrows — one navy-on-amber, one
        // amber-on-navy — and he read them as the same app twice, which is the
        // right reading: a palette swap is not a difference on a phone. The
        // staff mark is now a carton, and this is the assertion that keeps the
        // two pictures apart.
        $tracking = file_get_contents(public_path('images/pwa-192.png'));
        $staff = file_get_contents(public_path('images/staff-pwa-192.png'));
        $control = file_get_contents(public_path('images/control-pwa-192.png'));

        $this->assertNotSame(
            md5($tracking), md5($staff),
            'the staff app and the tracking app are showing the same picture'
        );
        $this->assertNotSame(md5($staff), md5($control));
        $this->assertNotSame(md5($tracking), md5($control));

        // …and each one is a real 192px PNG, not a placeholder or an empty file.
        foreach (['pwa-192.png', 'staff-pwa-192.png', 'control-pwa-192.png'] as $file) {
            $size = getimagesize(public_path('images/'.$file));

            $this->assertNotFalse($size, "{$file} is not a readable image");
            $this->assertSame(192, $size[0], "{$file} is not 192 wide");
            $this->assertSame(192, $size[1], "{$file} is not 192 high");
        }
    }

    public function test_the_website_is_not_an_app(): void
    {
        // No manifest: a browser offers "Install app" only for something
        // installable, so a visitor gets the website in the browser (or their
        // own home-screen shortcut) and never an app that opens a landing page.
        $this->get('https://'.$this->host('public').'/manifest.webmanifest')->assertNotFound();

        $html = (string) $this->get('https://'.$this->host('public').'/')->assertOk()->getContent();
        $this->assertStringNotContainsString('rel="manifest"', $html);
    }

    public function test_each_portal_page_points_at_its_own_manifest(): void
    {
        foreach (['tracking', 'staff', 'control'] as $lane) {
            $host = $this->host($lane);
            $html = (string) $this->get('https://'.$host.'/login')->getContent();

            $this->assertStringContainsString('https://'.$host.'/manifest.webmanifest', $html, "{$lane}'s pages must name their own manifest");
        }
    }

    public function test_the_page_names_the_app_the_reader_installed(): void
    {
        // The browser tab, the iOS title and the Android install prompt all come
        // from the page, so they use the lane's own name too.
        $expected = [
            'tracking' => 'Spanhaul Tracking',
            'staff' => 'Spanhaul Staff',
            'control' => 'Spanhaul Control',
        ];

        foreach ($expected as $lane => $name) {
            $html = (string) $this->get('https://'.$this->host($lane).'/login')->getContent();

            $this->assertStringContainsString('<meta name="application-name" content="'.$name.'">', $html);
            $this->assertStringContainsString('<meta name="apple-mobile-web-app-title" content="'.$name.'">', $html);
        }
    }

    public function test_every_portal_page_carries_its_own_app_name(): void
    {
        // The staff and owner apps open on their own sign-in; that is the page
        // somebody installing the app will meet, so it must name the right app.
        $staff = $this->get('https://'.$this->host('staff').'/login')->assertOk();
        $this->assertStringContainsString('Spanhaul Staff', (string) $staff->getContent());

        $control = $this->get('https://'.$this->host('control').'/login')->assertOk();
        $this->assertStringContainsString('Spanhaul Control', (string) $control->getContent());

        $tracking = $this->get('https://'.$this->host('tracking').'/')->assertOk();
        $this->assertStringContainsString('Spanhaul Tracking', (string) $tracking->getContent());
    }

    public function test_an_installed_app_can_never_keep_an_old_identity(): void
    {
        // Two ways an installed app could have gone on showing the old, shared
        // name after this change: the browser holding the manifest it first
        // read, and the service worker caching one. Both are closed, and the
        // service-worker version is bumped so every device throws away the
        // cache that held the old identity.
        foreach (['tracking', 'staff', 'control'] as $lane) {
            $response = $this->get('https://'.$this->host($lane).'/manifest.webmanifest')->assertOk();

            $this->assertStringContainsString('no-cache', (string) $response->headers->get('cache-control'));
        }

        $sw = (string) $this->get('https://'.$this->host('tracking').'/sw.js')->assertOk()->getContent();

        $this->assertStringContainsString("url.pathname === '/manifest.webmanifest'", $sw, 'the worker must hand the manifest straight to the network');
        $this->assertStringNotContainsString('spanhaul-v4', $sw, 'the cache that held the old shared app name must be purged');
    }

    /**
     * An installed app must open ITS OWN portal — not another address's page.
     *
     * The owner, 26 September 2026: *"I go back to open the freight portal, it
     * reloads and then lands me on the … public page … let this kind of thing
     * stop."* He was describing the service worker: `cache.put(request,
     * response)` keys a body by the URL that was ASKED FOR, while `fetch()`
     * follows redirects and returns the page that ANSWERED — so a navigation
     * through a redirect stored another address's page under this app's own
     * URL, and the installed app served it out of its own cache, surviving
     * every deploy. Measured live before the fix (preview/app-launch/ reports
     * `redirected: true` for `/` on two hosts, v6), and this holds the two
     * rules that close it.
     */
    public function test_the_worker_never_stores_another_address_page_under_its_own(): void
    {
        foreach (['tracking', 'staff', 'control'] as $lane) {
            $sw = (string) $this->get('https://'.$this->host($lane).'/sw.js')->assertOk()->getContent();

            // 1. A body is only remembered when it is not the destination of a
            //    redirect, and then only under the URL that actually served it.
            $this->assertStringContainsString('if (response.redirected) return;', $sw,
                'the worker must refuse to cache a redirected response');
            $this->assertStringContainsString('const key = response.url || request.url;', $sw,
                'a page must be cached under the address that served it');
            $this->assertStringContainsString("new URL(key).origin !== self.location.origin", $sw,
                'and never for another origin');

            // The failing shape must be gone: no put() keyed by the request with
            // a response that could have come from somewhere else.
            $this->assertStringNotContainsString('c.put(event.request, copy)', $sw,
                'the old cache.put(keyed by request) is how the wrong page got in');
            $this->assertStringNotContainsString('cache.put(event.request, copy)', $sw);

            // 2. Nothing is precached except our own offline page — never a URL
            //    that can redirect.
            $this->assertMatchesRegularExpression("/PRECACHE = \[ '\/offline' \];/", $sw,
                'the worker must not precache a URL that can redirect');
            $this->assertStringNotContainsString("PRECACHE = [ '/', '/offline' ]", $sw);

            // 3. And every installed app throws the poisoned caches away: this
            //    version bump is what heals a phone without a reinstall.
            $this->assertStringContainsString("SW_VERSION = 'spanhaul-v7'", $sw);
            $this->assertStringContainsString('k !== CACHE', $sw, 'older caches must be deleted on activate');
        }
    }

    public function test_a_signed_in_owner_can_still_reach_the_console_from_its_own_address(): void
    {
        // The lane rule must not cost the owner his console: '/' on control is
        // the dashboard once he is signed in, as it always was.
        $owner = User::withoutGlobalScopes()->where('role', 'system_admin')->firstOrFail();

        $this->actingAs($owner)
            ->get('https://'.$this->host('control').'/')
            ->assertRedirect(route('owner.dashboard'));
    }
}
