<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The sign-in form asks for its token as it is submitted.
 *
 * Why that endpoint exists: the form is a plain POST, so its token is printed
 * into the page when the page is rendered. All four Spanhaul addresses share one
 * secure session cookie, so signing in or out anywhere in the same browser
 * rotates that token — and a phone hands back tabs it put to sleep hours earlier.
 * The stale token is refused, correctly, and the person signing in sees "your
 * session expired" on their first attempt having done nothing wrong.
 *
 * The endpoint hands the form the current token instead, from the same session
 * and still subject to the same check. Laravel skips CSRF in tests, so these
 * tests assert the contract — the value returned is the value the middleware
 * compares — rather than pretending to replay the browser.
 */
class LoginFreshTokenTest extends TestCase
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

    public function test_the_login_page_prints_a_token_it_can_post(): void
    {
        $page = $this->get('/login')->assertOk();

        $this->assertMatchesRegularExpression(
            '/name="csrf-token" content="[^"]+"/',
            $page->getContent(),
            'the page carries a token for the no-JavaScript path'
        );
    }

    public function test_the_endpoint_returns_the_token_the_server_will_accept(): void
    {
        $response = $this->get('/csrf-token')->assertOk();

        $response->assertHeader('content-type', 'application/json');

        $this->assertSame(
            session()->token(),
            $response->json('token'),
            'what the form is handed is what the session is actually holding'
        );
    }

    public function test_a_token_printed_before_the_session_moved_on_is_no_longer_current(): void
    {
        $this->get('/login')->assertOk();
        $printed = session()->token();

        // Somebody signs in, or out, on another Spanhaul address in the same
        // browser. One session cookie is shared by all four, so this is the token
        // rotation that strands an open sign-in page.
        session()->regenerateToken();

        $fresh = $this->get('/csrf-token')->assertOk()->json('token');

        $this->assertNotSame($printed, $fresh, 'the token the page was rendered with is stale');
        $this->assertSame(session()->token(), $fresh, 'and asking for one gives the current value');
    }

    public function test_the_endpoint_answers_even_when_somebody_is_already_signed_in(): void
    {
        // A sign-in page can be open in one tab while another tab is signed in;
        // the guest-only guard would redirect this request to a dashboard and
        // leave the form with the token it already had.
        $user = User::factory()->create(['role' => 'system_admin', 'company_id' => null]);

        $this->actingAs($user)
            ->get('/csrf-token')
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_the_token_is_never_cached(): void
    {
        $this->get('/csrf-token')
            ->assertOk()
            ->assertHeader('cache-control', 'no-store, private');
    }
}
