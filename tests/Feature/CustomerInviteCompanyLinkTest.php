<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CustomerInvite;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Invite links carry the company's slug: /join/{company-slug}/{token}.
 *
 * Old /join/{token} links keep working. A slug that is not the issuing company's
 * slug is refused, so one company's slug never opens another company's invite.
 * Owner decision, 11 Oct 2026 (docs/login-redesign-brief-20261011.md, section 13).
 */
class CustomerInviteCompanyLinkTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $this->company = $this->admin->company;
        $this->company->update(['status' => 'active']);
    }

    private function joinUrl(string $slug, string $token): string
    {
        return 'http://'.config('portals.customer_domain')."/join/{$slug}/{$token}";
    }

    public function test_settings_issue_invite_links_with_the_company_slug(): void
    {
        $this->actingAs($this->admin)->post(route('company.invites.store'))->assertRedirect();

        $invite = CustomerInvite::where('company_id', $this->company->id)->latest('id')->firstOrFail();
        $expected = 'http://'.config('portals.customer_domain')."/join/{$this->company->slug}/{$invite->token}";

        $this->actingAs($this->admin)
            ->get(route('company.settings.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('inviteUrl', $expected));
    }

    public function test_company_path_invite_opens_the_join_page(): void
    {
        $invite = CustomerInvite::issue($this->company, $this->admin);

        $this->get($this->joinUrl($this->company->slug, $invite->token))->assertOk();
    }

    public function test_old_token_only_invite_link_still_opens(): void
    {
        $invite = CustomerInvite::issue($this->company, $this->admin);

        $this->get('http://'.config('portals.customer_domain')."/join/{$invite->token}")->assertOk();
    }

    public function test_another_companys_slug_is_refused(): void
    {
        $other = Company::create(['name' => 'Other Freight Ltd', 'slug' => 'other-freight-zz11', 'status' => 'active']);
        $invite = CustomerInvite::issue($this->company, $this->admin);

        $this->get($this->joinUrl($other->slug, $invite->token))->assertNotFound();
    }

    public function test_unknown_slug_is_refused(): void
    {
        $invite = CustomerInvite::issue($this->company, $this->admin);

        $this->get($this->joinUrl('no-such-company-zz99', $invite->token))->assertNotFound();
    }
}
