<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create(['role' => 'system_admin', 'company_id' => null]);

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
        $user = User::factory()->create();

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
