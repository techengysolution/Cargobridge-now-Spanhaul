<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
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

    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/confirm-password');

        $response->assertStatus(200);
    }

    public function test_password_can_be_confirmed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors();
    }
}
