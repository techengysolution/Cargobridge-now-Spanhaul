<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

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
        $owner = User::factory()->create([
            'company_id' => null,
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $this->actingAs($owner)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canDeleteAccount', false));

        $this->actingAs($owner)->delete('/profile', [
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
