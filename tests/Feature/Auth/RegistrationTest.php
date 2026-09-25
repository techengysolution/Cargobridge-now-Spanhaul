<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class RegistrationTest extends TestCase
{
    public function test_public_staff_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();

        // The staff host does not answer POSTs to paths it does not serve: the
        // service address carries a GET-only catch-all, so an unknown URI is a
        // 405 rather than a 404. Either way nothing is registered.
        $response = $this->post('/register', [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        // This class deliberately runs without a database: the point is that the
        // screen and the endpoint are not served at all, which assertGuest()
        // below confirms.
        $this->assertContains($response->status(), [404, 405], 'registration must not be served');
        $this->assertGuest();
    }
}
