<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * One browser, three portals.
 *
 * The owner asked to be signed in to all three portals on the same device at
 * the same time without a 403. The three hosts share one session cookie (that
 * is what makes the owner's own previews work), so before this each sign-in
 * replaced the last: owner and staff cancelled each other out, and the portal
 * that lost was answered with a 403 that looked like a permission problem.
 *
 * These are the properties that must hold:
 *
 *   1. Signing in on a second portal leaves the first signed in.
 *   2. Each portal serves the person signed in on THAT portal.
 *   3. Signing out of one leaves the others signed in.
 *   4. A host with nobody signed in for it shows its own sign-in page — never a
 *      403, and never somebody else's account.
 *   5. The confinement rules still hold: a company user is still not the owner.
 */
class MultiPortalSessionTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF_PASSWORD = 'ChangeMe!2026';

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
        $owner->update(['password' => Hash::make(self::STAFF_PASSWORD), 'is_active' => true]);

        return $owner;
    }

    private function admin(): User
    {
        $admin = User::where('role', 'company_admin')->firstOrFail();
        $admin->update(['password' => Hash::make(self::STAFF_PASSWORD), 'is_active' => true]);

        return $admin;
    }

    private function signIn(string $hostKey, string $email): void
    {
        $this->post($this->host($hostKey).'/login', [
            'email' => $email,
            'password' => self::STAFF_PASSWORD,
        ])->assertRedirect();
    }

    /**
     * Start the next test request the way a real one starts.
     *
     * Every real request is a fresh process, so every real request gets a fresh
     * guard reading the session afresh. Laravel's test client keeps one
     * application — and therefore one session guard — for the whole test, and a
     * guard that has signed out stays signed out in memory. Without this, the
     * requests after a sign-out would all look like guests no matter what the
     * session says, and the test would fail a correct application.
     */
    private function nextRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    // ------------------------------------------------ 1. both stay signed in

    public function test_signing_in_to_the_owner_portal_does_not_end_the_staff_session(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();

        $this->signIn('staff_domain', $admin->email);
        $this->get($this->host('staff_domain').'/dashboard')->assertOk();

        // The owner signs in on the control host, in the same browser.
        $this->signIn('owner_domain', $owner->email);
        $this->get($this->host('owner_domain').'/dashboard')->assertOk();

        // And the staff portal is still the staff member's, not a 403.
        $this->get($this->host('staff_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Dashboard'));

        $this->get($this->host('owner_domain').'/dashboard')->assertOk();
    }

    public function test_each_portal_serves_the_person_signed_in_on_it(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();

        $this->signIn('staff_domain', $admin->email);
        $this->signIn('owner_domain', $owner->email);

        // Same browser, same cookie, two different people — decided by host.
        $this->get($this->host('owner_domain').'/dashboard')
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $owner->id));

        $this->get($this->host('staff_domain').'/dashboard')
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $admin->id));
    }

    public function test_all_three_portals_at_once_including_the_importer(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $customer = Customer::query()->firstOrFail();
        $phone = preg_replace('/\D+/', '', $customer->phone);

        $this->signIn('staff_domain', $admin->email);
        $this->signIn('owner_domain', $owner->email);

        // The importer's own portal recognises them by their phone in the
        // session, so it has always been able to coexist — this pins it.
        $this->withSession(['customer_phone_digits' => $phone])
            ->get($this->host('customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Dashboard'));

        $this->get($this->host('staff_domain').'/dashboard')->assertOk();
        $this->get($this->host('owner_domain').'/dashboard')->assertOk();
    }

    // ------------------------------------------------------ 3. signing out

    public function test_signing_out_of_one_portal_leaves_the_others_signed_in(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();

        $this->signIn('staff_domain', $admin->email);
        $this->signIn('owner_domain', $owner->email);

        // Sign out of the control portal only.
        $this->post($this->host('owner_domain').'/logout')->assertRedirect('/');
        $this->nextRequest();

        // The owner portal is signed out…
        $this->get($this->host('owner_domain').'/dashboard')
            ->assertRedirect('https://'.config('portals.owner_domain').'/login');

        // …and the staff portal is untouched.
        $this->get($this->host('staff_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $admin->id));
    }

    // ------------------------------------- 4. a host with nobody signed in

    public function test_a_staff_browser_gets_the_owner_sign_in_rather_than_a_403(): void
    {
        $admin = $this->admin();
        $this->signIn('staff_domain', $admin->email);

        // No owner has ever signed in on this browser: the control portal is
        // simply not signed in, so it offers its own form rather than a 403.
        $this->followingRedirects()
            ->get($this->host('owner_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));

        $this->get($this->host('owner_domain').'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));

        // And the staff session is still intact afterwards.
        $this->get($this->host('staff_domain').'/dashboard')->assertOk();
    }

    public function test_an_owner_browser_can_reach_the_staff_sign_in(): void
    {
        $owner = $this->owner();
        $this->signIn('owner_domain', $owner->email);

        // The staff portal is not signed in for this browser. The sign-in form
        // must be reachable — otherwise the second portal could never be
        // entered, which is the dead end that was reported.
        $this->get($this->host('staff_domain').'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));

        $this->get($this->host('owner_domain').'/dashboard')->assertOk();
    }

    // ------------------------------------------------ 5. confinement holds

    public function test_a_company_user_never_gets_into_the_owner_portal(): void
    {
        $admin = $this->admin();

        $this->signIn('staff_domain', $admin->email);

        // Signing in as staff cannot create an owner identity, and the owner
        // host never restores a company user: the owner pages stay out of reach,
        // and the company list is never rendered.
        $this->get($this->host('owner_domain').'/companies')
            ->assertRedirect('https://'.config('portals.owner_domain').'/login')
            ->assertSessionMissing('portal_identities.owner');

        $this->get($this->host('owner_domain').'/login')
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_the_staff_portal_never_serves_the_owner_account(): void
    {
        $owner = $this->owner();
        $this->signIn('owner_domain', $owner->email);

        // An owner has no company, so the staff host must not treat them as
        // staff: it is signed out there and says so.
        $this->get($this->host('staff_domain').'/dashboard')
            ->assertRedirect('https://'.config('portals.staff_domain').'/login');
    }

    public function test_a_deactivated_staff_account_is_not_restored_on_return(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();

        $this->signIn('staff_domain', $admin->email);
        $this->signIn('owner_domain', $owner->email);

        $admin->update(['is_active' => false]);

        $this->get($this->host('staff_domain').'/dashboard')
            ->assertRedirect('https://'.config('portals.staff_domain').'/login');

        // The owner portal is unaffected by that.
        $this->get($this->host('owner_domain').'/dashboard')->assertOk();
    }

    // ------------------------------------------------- the previews still work

    public function test_the_owners_staff_preview_still_works_and_still_returns(): void
    {
        $owner = $this->owner();
        $admin = $this->admin();

        $this->signIn('owner_domain', $owner->email);

        $this->post($this->host('owner_domain')."/staff/{$admin->id}/preview")
            ->assertRedirect(route('dashboard'));

        // Inside the preview, the staff host serves the previewed staff member.
        $this->get($this->host('staff_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $admin->id));

        // Returning to the control portal gives the owner back. The button lives
        // on the staff host, because that is where the preview is being read.
        $this->post($this->host('staff_domain').'/support/return-owner')->assertRedirect();
        $this->get($this->host('owner_domain').'/dashboard')
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $owner->id));
    }

    public function test_a_company_with_no_company_id_cannot_be_restored_as_staff(): void
    {
        // Belt and braces: a user row with no company is not staff, whatever
        // the session map says.
        $orphan = User::factory()->create(['company_id' => null, 'role' => 'company_admin', 'is_active' => true]);

        $this->withSession(['portal_identities' => ['staff' => $orphan->id]])
            ->get($this->host('staff_domain').'/dashboard')
            ->assertRedirect('https://'.config('portals.staff_domain').'/login');
    }

    public function test_an_unknown_host_gains_no_identity(): void
    {
        $admin = $this->admin();
        $this->signIn('staff_domain', $admin->email);

        // The apex domain is not a portal; it must not inherit the staff view.
        $this->get('http://techengysolutions.com/dashboard')->assertNotFound();
    }
}
