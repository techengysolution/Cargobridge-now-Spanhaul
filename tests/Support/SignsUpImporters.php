<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\CustomerInvite;
use Illuminate\Testing\TestResponse;

/**
 * Signing up the way an importer actually does it: the details form sends a code
 * to the number, and only that code creates the account.
 *
 * The stored code is hashed on purpose, so a test cannot read it back out of the
 * database. These tests therefore get it the way a person on a server without
 * SMS does — on screen — by switching on the preview that the join page shows.
 * Tests that are *about* the code step (wrong code, expiry, resend) should drive
 * the two requests themselves instead of using this helper.
 */
trait SignsUpImporters
{
    /** The details, then the code that comes back. Returns the code response. */
    protected function signUpThroughInvite(CustomerInvite $invite, array $details): TestResponse
    {
        config(['services.customer_portal.preview_code' => true]);

        $this->post(route('customer.join.store', $invite), $details)->assertSessionHasNoErrors();

        $code = session('otp_preview');
        $this->assertNotNull($code, 'the details step must issue a code for the number');

        return $this->post(route('customer.join.verify.store', $invite), ['code' => (string) $code]);
    }
}
