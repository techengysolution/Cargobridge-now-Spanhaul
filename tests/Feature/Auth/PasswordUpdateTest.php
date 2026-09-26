<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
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

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    /**
     * Eight characters is the floor for every account, this one included: seven
     * is refused, eight is accepted.
     */
    public function test_new_password_must_have_at_least_eight_characters(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'short12',
            'password_confirmation' => 'short12',
        ])->assertSessionHasErrors('password')->assertRedirect('/profile');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'cargo888',
            'password_confirmation' => 'cargo888',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('cargo888', $user->fresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');
    }
}
