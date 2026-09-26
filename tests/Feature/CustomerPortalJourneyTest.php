<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Package;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * What happens to an importer's session when a package row sends them to the
 * public tracking page and they come back.
 *
 * The owner, 26 September 2026: *"when you hit the right arrow tab on each
 * package on the portal it takes you to the public tracking page and returning
 * to the actual portal behaves strangely."*
 *
 * The portal and the public tracking page live on the same host, so the trip is
 * a normal Inertia visit — but the portal is a session an importer is *inside*,
 * and the fine print of that trip is exactly the kind of thing that rots
 * silently. This keeps the two ends honest: the tracking page answers for a
 * signed-in importer, and the portal still knows who they are when they return.
 */
class CustomerPortalJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Customer::firstOrFail();
    }

    private function portal(): array
    {
        return ['customer_phone_digits' => preg_replace('/\D+/', '', (string) $this->customer->phone)];
    }

    private function host(): string
    {
        return 'http://'.config('portals.customer_domain');
    }

    private function makePackage(): Package
    {
        return Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'secure_token' => (string) \Illuminate\Support\Str::uuid(),
            'internal_package_id' => 'CGH-JOUR-'.random_int(1000, 9999),
            'courier_tracking_number' => 'YT'.random_int(1000000000000, 9999999999999),
            'shipping_method' => 'air',
            'current_status' => 'package_expected',
        ]);
    }

    /** The trip out: a signed-in importer following a package row. */
    public function test_a_signed_in_importer_can_open_the_public_tracking_page(): void
    {
        $package = $this->makePackage();

        $this->withSession($this->portal())
            ->get($this->host().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tracking/Show')
                ->where('package.internal_id', $package->internal_package_id));
    }

    /** …and the trip back: the portal is still theirs. */
    public function test_the_portal_still_knows_who_they_are_after_the_trip(): void
    {
        $package = $this->makePackage();

        $this->withSession($this->portal());

        $this->get($this->host().'/track/'.$package->secure_token)->assertOk();

        $this->get($this->host().'/packages')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Customer/Packages'));

        $this->get($this->host().'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Customer/Dashboard'));
    }

    /** The tracking number the importer copies is theirs to look up, publicly. */
    public function test_the_tracking_number_itself_is_a_valid_lookup(): void
    {
        $package = $this->makePackage();

        $this->get($this->host().'/track/'.$package->courier_tracking_number)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tracking/Show')
                ->where('package.internal_id', $package->internal_package_id));
    }

    /** Signing out ends the portal, and the public page keeps working. */
    public function test_signing_out_does_not_break_public_tracking(): void
    {
        $package = $this->makePackage();

        $this->withSession($this->portal())->post($this->host().'/logout')->assertRedirect();

        $this->get($this->host().'/track/'.$package->secure_token)->assertOk();
    }
}
