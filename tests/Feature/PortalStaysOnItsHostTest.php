<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The freight app opens the freight portal. That alone.
 *
 * Owner, 29 September 2026: *"When ever a new update happens and I try opening
 * the freight portal, now, it rather open the control portal. It shouldn't open
 * either the public page or the track portal nor the control. It should open the
 * freight portal. That alone. Fix this once and for all."*
 *
 * He had reported the public/track half on 26 September, and that half was the
 * service worker storing a redirect's destination under this app's own URL — a
 * poisoned cache, purged by spanhaul-v7 and held by preview/app-launch. THIS
 * half is different, and it is ours: the staff address has no owner sign-in of
 * its own, so a platform owner (or his "remember me" cookie, or a leftover
 * preview) arrived on the staff host as an *authenticated owner*, and the staff
 * screens then did the only sensible thing they could with an owner in the staff
 * portal — they sent him to his console:
 *
 *     DashboardController::__invoke()  → redirect()->route('owner.dashboard')
 *     EnsureCompanyStaff::handle()     → redirect()->route('owner.dashboard')
 *
 * So every update, every new sign-in, every remembered browser turned the
 * freight app into a door to control. The rule this file holds, in his words:
 *
 *   1. no portal address ever hands the browser to another portal's address
 *      on its own (the one intended crossing is the owner's own preview, which
 *      he starts deliberately from the control panel);
 *   2. an account that belongs to another portal is told so, ON THIS ADDRESS,
 *      rather than being signed in here and then thrown across;
 *   3. the console keeps working: a browser that is the owner's on control is
 *      still the owner's on control after the staff address steps aside.
 */
class PortalStaysOnItsHostTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'ChangeMe!2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function host(string $key): string
    {
        return 'http://'.config('portals.'.$key);
    }

    private function owner(): User
    {
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $owner->update(['password' => Hash::make(self::PASSWORD), 'is_active' => true]);

        return $owner;
    }

    private function admin(): User
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $admin->update(['password' => Hash::make(self::PASSWORD), 'is_active' => true]);

        return $admin;
    }

    private function signIn(string $hostKey, string $email, bool $remember = false): void
    {
        $this->post($this->host($hostKey).'/login', [
            'email' => $email,
            'password' => self::PASSWORD,
            'remember' => $remember,
        ])->assertRedirect();
    }

    /** Every real request is a fresh process with a fresh guard — see MultiPortalSessionTest. */
    private function nextRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** The sign-in page on THIS address, however the redirect is written. */
    private function assertSignsInHere(string $host, $response, string $context): void
    {
        $location = (string) $response->headers->get('Location');
        $this->assertAnsweredOnItsOwnAddress($host, $response, $context);
        $this->assertSame('/login', (string) parse_url($location, PHP_URL_PATH), "{$context} did not offer this address's sign-in: {$location}");
    }

    /**
     * The assertion this whole file exists for: whatever the answer is, it is an
     * answer from THIS address. A relative Location is this address by
     * definition; an absolute one has to name it.
     */
    private function assertAnsweredOnItsOwnAddress(string $host, $response, string $context): void
    {
        $location = (string) $response->headers->get('Location');

        if ($location === '' || str_starts_with($location, '/')) {
            return;
        }

        $this->assertSame(
            $host,
            (string) parse_url($location, PHP_URL_HOST),
            "{$context} handed the browser to another portal: {$location}"
        );
    }

    // ── 1. he opens the freight app, the browser is signed in to control ──

    public function test_the_staff_address_never_hands_the_browser_to_the_control_panel(): void
    {
        $owner = $this->owner();

        // He lives in the console, remembered: this is the state his phone is in
        // when he taps the freight icon.
        $this->signIn('owner_domain', $owner->email, remember: true);
        $this->nextRequest();

        foreach (['/', '/login', '/dashboard', '/packages', '/customers', '/team', '/guide'] as $path) {
            $this->nextRequest();
            $response = $this->get($this->host('staff_domain').$path);
            $this->assertAnsweredOnItsOwnAddress(
                (string) config('portals.staff_domain'),
                $response,
                "the staff address {$path}"
            );
        }

        // And the two doors the app actually opens — its start_url, and the
        // dashboard a signed-in member would land on — offer the staff sign-in,
        // on the staff address, saying why this account cannot be used here.
        $this->nextRequest();
        $this->assertSignsInHere(
            (string) config('portals.staff_domain'),
            $this->get($this->host('staff_domain').'/dashboard'),
            "the staff address /dashboard"
        );

        $this->nextRequest();
        $this->followingRedirects()
            ->get($this->host('staff_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_an_owner_account_is_told_where_it_belongs_instead_of_being_thrown_there(): void
    {
        $owner = $this->owner();

        // He types his own console account on the freight sign-in. The honest
        // answer is a sentence on that form — never a jump to control.
        $response = $this->post($this->host('staff_domain').'/login', [
            'email' => $owner->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $message = (string) session('errors')->first('email');
        $this->assertStringContainsString('platform console', $message, 'the refusal must name the console');

        // …and it is answered on the freight address.
        $this->assertAnsweredOnItsOwnAddress(
            (string) config('portals.staff_domain'),
            $response,
            'the freight sign-in form'
        );

        // Nothing was signed in, so the staff screens are still the staff sign-in.
        $this->nextRequest();
        $this->assertSignsInHere(
            (string) config('portals.staff_domain'),
            $this->get($this->host('staff_domain').'/dashboard'),
            "the staff address /dashboard"
        );
    }

    // ── 2. the mirror: a staff account on the console's sign-in ──

    public function test_a_staff_account_is_told_where_it_belongs_rather_than_signed_in_as_an_owner(): void
    {
        $admin = $this->admin();

        $response = $this->post($this->host('owner_domain').'/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $message = (string) session('errors')->first('email');
        $this->assertStringContainsString('shipping-company', $message, 'the refusal must name the portal it belongs to');

        $this->assertAnsweredOnItsOwnAddress(
            (string) config('portals.owner_domain'),
            $response,
            "the console's sign-in form"
        );
    }

    // ── 3. stepping aside must not rob the console ──

    public function test_stepping_aside_on_the_staff_address_leaves_the_console_signed_in(): void
    {
        $owner = $this->owner();

        $this->signIn('owner_domain', $owner->email, remember: true);
        $this->nextRequest();

        // The freight app is opened and refuses the owner — the whole point.
        $this->assertSignsInHere(
            (string) config('portals.staff_domain'),
            $this->get($this->host('staff_domain').'/dashboard'),
            'opening the freight app as the owner'
        );
        $this->nextRequest();

        // The console is exactly where he left it: same browser, same cookie.
        $this->get($this->host('owner_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $owner->id));
    }

    // ── 4. the one crossing that is meant to happen ──

    public function test_the_only_crossing_left_is_the_owners_own_preview(): void
    {
        $owner = $this->owner();
        $admin = $this->admin();

        $this->signIn('owner_domain', $owner->email);

        // He asks for the staff portal from the control panel, deliberately.
        $this->post($this->host('owner_domain')."/staff/{$admin->id}/preview")
            ->assertRedirect(route('dashboard'));

        $this->nextRequest();
        $this->get($this->host('staff_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $admin->id));

        // …and the way back is his tap, on the staff address.
        $this->nextRequest();
        $this->post($this->host('staff_domain').'/support/return-owner')->assertRedirect();

        $this->nextRequest();
        $this->get($this->host('owner_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $owner->id));
    }

    // ── 5. the other two addresses he named ──

    public function test_the_tracking_and_public_addresses_keep_their_own_front_doors(): void
    {
        $owner = $this->owner();
        $this->signIn('owner_domain', $owner->email);
        $this->nextRequest();

        // A browser that is signed in to the console, opening the importer
        // portal: its root stays on this host and offers importer sign-in. The
        // public tracking search is a separate page at /track.
        $this->get($this->host('customer_domain').'/')->assertRedirect('/login');
        $this->get($this->host('customer_domain').'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Auth/Login'));
        $this->get($this->host('customer_domain').'/track')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tracking/Show'));

        // …and the website is the website.
        $this->get($this->host('legacy_domain').'/')->assertOk();
    }

    public function test_the_staff_app_opens_the_staff_sign_in_and_nothing_else(): void
    {
        $host = (string) config('portals.staff_domain');
        $manifest = $this->get('https://'.$host.'/manifest.webmanifest')->assertOk()->json();

        // The installed app's own address, inside its own scope.
        $this->assertSame('/login', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);

        $page = $this->get('https://'.$host.$manifest['start_url'])->assertOk();
        $page->assertInertia(fn ($inertia) => $inertia->component('Auth/Login'));

        // It names its own app and its own manifest, and it carries no
        // meta-refresh or scripted hand-off to another address.
        $html = (string) $page->getContent();
        $this->assertStringContainsString('https://'.$host.'/manifest.webmanifest', $html);
        $this->assertStringContainsString('Spanhaul Staff', $html);
        $this->assertStringNotContainsString('http-equiv="refresh"', $html);
    }
}
