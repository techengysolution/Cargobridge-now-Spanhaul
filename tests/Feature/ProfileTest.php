<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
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

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_last_active_company_administrator_cannot_delete_their_account(): void
    {
        $company = Company::create([
            'name' => 'Protected Tenant',
            'slug' => 'protected-tenant',
            'status' => 'active',
        ]);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'company_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canDeleteAccount', false));

        $this->actingAs($admin)->from('/profile')->delete('/profile', [
            'password' => 'password',
        ])->assertSessionHasErrors('password')->assertRedirect('/profile');

        $this->assertNotNull($admin->fresh());
    }

    public function test_platform_owner_cannot_delete_their_account(): void
    {
        /* Asked on the console's own address, because that is where the owner's
           profile screens are: since 29 September 2026 the freight address does
           not serve an owner at all — it answers with its own sign-in page
           (owner: *"It should open the freight portal. That alone."*; the rule is
           PortalStaysOnItsHostTest). Relative paths in this file resolve to the
           staff host, so this one names its host. */
        $console = 'http://'.config('portals.owner_domain');

        $owner = User::factory()->create([
            'company_id' => null,
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $this->actingAs($owner)->get($console.'/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canDeleteAccount', false));

        $this->actingAs($owner)->delete($console.'/profile', [
            'password' => 'password',
        ])->assertForbidden();

        $this->assertNotNull($owner->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
