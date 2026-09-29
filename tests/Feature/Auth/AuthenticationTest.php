<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * These screens — the sign-in, email verification, password reset and the
     * profile page — answer on a portal host and nowhere else. Until 26 September
     * 2026 the default host WAS a portal (the staff portal lived on the service
     * address for one day), so relative paths happened to work; now they do not,
     * and a test that wants one of these screens has to ask for the host it
     * really lives on. See tests/Feature/StaffAddressMoveTest.php.
     */
    protected function setUp(): void
    {
        parent::setUp();

        URL::forceRootUrl('http://'.config('portals.staff_domain'));
    }

    /**
     * A staff account: somebody who belongs on the staff portal.
     *
     * These tests used to sign in with `User::factory()->create(['role' =>
     * 'system_admin'])` — the platform owner — because the sign-in screen itself
     * did not care who the account was. That is exactly what the owner reported
     * on 29 September 2026: his console account typed into the freight app's
     * sign-in was accepted, and the freight app then handed him to the control
     * panel, on that request and on every later opening. The form now refuses an
     * account that belongs to another portal (LoginRequest; the refusal itself is
     * asserted in PortalStaysOnItsHostTest), so here — the test that proves the
     * screen signs people in — the account is a staff account.
     */
    private function staffUser(): User
    {
        $company = Company::create([
            'name' => 'Ayalolo Cargo',
            'slug' => 'ayalolo-cargo',
            'status' => 'active',
        ]);

        return User::factory()->create([
            'role' => 'company_admin',
            'company_id' => $company->id,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = $this->staffUser();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = $this->staffUser();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_stale_login_form_redirects_to_a_fresh_form_instead_of_419(): void
    {
        // CSRF is bypassed while unit-testing, so exercise the renderer that
        // turns a TokenMismatchException on a login POST into a soft redirect.
        $request = \Illuminate\Http\Request::create('/login', 'POST');

        $response = new \Illuminate\Testing\TestResponse(
            app(\Illuminate\Contracts\Debug\ExceptionHandler::class)
                ->render($request, new \Illuminate\Session\TokenMismatchException)
        );

        $response->assertRedirect('/login');
        $response->assertSessionHas('status');
    }

    public function test_authenticated_user_with_stale_login_form_goes_to_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $request = \Illuminate\Http\Request::create('/login', 'POST');

        $response = new \Illuminate\Testing\TestResponse(
            app(\Illuminate\Contracts\Debug\ExceptionHandler::class)
                ->render($request, new \Illuminate\Session\TokenMismatchException)
        );

        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
