<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * A company's own dollar rate.
 *
 * Freight is quoted per cubic metre, and plenty of companies quote in dollars
 * and collect in cedis at a rate they set themselves. What matters here is that
 * the arithmetic is the office's, not ours: the rate they typed this morning is
 * the rate this bill keeps, so an old bill never moves when the cedi does.
 */
class CompanyDollarRateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function company(): Company
    {
        return Company::firstOrFail();
    }

    private function admin(Company $company): User
    {
        return User::create([
            'company_id' => $company->id, 'name' => 'Pricing Admin',
            'email' => 'pricing.'.Str::random(6).'@carrier.test', 'password' => bcrypt('password'),
            'role' => 'company_admin', 'email_verified_at' => now(),
        ]);
    }

    private function bill(Company $company, array $overrides = []): Consolidation
    {
        $customer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'IMP-'.Str::random(4),
            'name' => 'Priced Importer', 'phone' => '+233 24 000 8001', 'location' => 'Accra', 'is_active' => true,
        ]);

        return Consolidation::create(array_merge([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'reference' => 'CONS-'.Str::random(6),
            'total_cbm' => 2.5, 'rate_per_cbm' => 180.00,
            'rate_currency' => 'USD', 'fx_rate' => 12.5000,
            'currency' => 'GHS', 'status' => 'draft',
        ], $overrides));
    }

    public function test_a_dollar_quote_is_charged_in_cedis_at_the_companys_rate(): void
    {
        $bill = $this->bill($this->company());

        // 2.5 CBM × $180 = $450, converted at 12.50 → GHS 5,625.00
        $this->assertSame(5625.00, $bill->finalCharge());
        $this->assertTrue($bill->quotedInDollars());

        $breakdown = $bill->chargeBreakdown();
        $this->assertSame(2.5, $breakdown['cbm']);
        $this->assertSame(180.00, $breakdown['rate']);
        $this->assertSame(450.00, $breakdown['quoted_total']);
        $this->assertSame(12.5, $breakdown['fx_rate']);
        $this->assertSame(5625.00, $breakdown['charged']);
        $this->assertTrue($breakdown['converted']);
    }

    public function test_a_cedi_bill_is_untouched_by_any_of_this(): void
    {
        $bill = $this->bill($this->company(), ['rate_currency' => 'GHS', 'rate_per_cbm' => 400.00, 'fx_rate' => null]);

        $this->assertFalse($bill->quotedInDollars());
        $this->assertSame(1000.00, $bill->finalCharge(), '2.5 CBM at 400.00');
    }

    public function test_the_rate_used_is_frozen_on_the_bill(): void
    {
        $company = $this->company();
        $bill = $this->bill($company);

        // The cedi moves a month later; the bill does not.
        $company->update(['ghs_per_usd' => 15.0000]);

        $this->assertSame(5625.00, $bill->fresh()->finalCharge());
        $this->assertSame(12.5, $bill->fresh()->chargeBreakdown()['fx_rate']);
    }

    public function test_a_dollar_rate_without_an_exchange_rate_is_refused(): void
    {
        $company = $this->company();
        $bill = $this->bill($company);

        $this->actingAs($this->admin($company))
            ->put(route('consolidations.update', $bill), ['rate_currency' => 'USD', 'rate_per_cbm' => 200])
            ->assertSessionHasErrors('fx_rate');
    }

    public function test_the_office_can_use_its_own_rate_for_one_bill(): void
    {
        $company = $this->company();
        $bill = $this->bill($company);

        $this->actingAs($this->admin($company))
            ->put(route('consolidations.update', $bill), [
                'rate_currency' => 'USD', 'rate_per_cbm' => 180, 'fx_rate' => 13.25,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(5962.50, $bill->fresh()->finalCharge(), '2.5 × 180 = 450 dollars at 13.25');
    }

    public function test_a_new_bill_starts_from_the_companys_saved_rate(): void
    {
        $company = $this->company();
        $company->update(['billing_style' => 'usd', 'usd_rate_per_cbm' => 180.00, 'ghs_per_usd' => 12.5000]);

        $this->assertTrue($company->fresh()->billsInDollars());

        // The settings screen keeps both figures, and the company can change them.
        $this->actingAs($this->admin($company))
            ->put(route('company.settings.update'), [
                'billing_style' => 'usd', 'usd_rate_per_cbm' => 195.00, 'ghs_per_usd' => 12.7500,
            ])
            ->assertSessionHasNoErrors();

        $updated = $company->fresh();
        $this->assertSame('195.00', (string) $updated->usd_rate_per_cbm);
        $this->assertSame('12.7500', (string) $updated->ghs_per_usd);
        $this->assertSame('usd', $updated->billing_style);
    }

    public function test_a_nonsense_billing_style_is_refused(): void
    {
        $company = $this->company();

        $this->actingAs($this->admin($company))
            ->put(route('company.settings.update'), ['billing_style' => 'cowrie'])
            ->assertSessionHasErrors('billing_style');

        $this->assertSame('cedis', $company->fresh()->billing_style);
    }

    public function test_the_printed_bill_shows_the_dollars_the_rate_and_the_cedis(): void
    {
        $company = $this->company();
        $bill = $this->bill($company);

        $html = $this->actingAs($this->admin($company))
            ->get(route('documents.bill', $bill))
            ->assertOk()
            ->getContent();

        // The paperwork has to survive an argument at the counter: the volume,
        // the dollar rate, what that comes to, the rate used, the cedi total.
        $this->assertStringContainsString('USD 180.00', $html);
        $this->assertStringContainsString('per USD 1.00', $html);
        $this->assertStringContainsString('12.50', $html);
        $this->assertStringContainsString('5,625.00', $html);
    }

    public function test_the_importer_sees_the_same_calculation_on_their_bill(): void
    {
        $company = $this->company();
        $bill = $this->bill($company, ['status' => 'confirmed', 'confirmed_at' => now()->subDay()]);

        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $bill->customer_id));

        $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Dashboard')
            ->has('charges', 1)
            ->where('charges.0.breakdown.cbm', 2.5)
            ->where('charges.0.breakdown.rate', 180)
            ->where('charges.0.breakdown.quoted_total', 450)
            ->where('charges.0.breakdown.fx_rate', 12.5)
            ->where('charges.0.breakdown.charged', 5625)
            ->missing('charges.0.rate_per_cbm'));
    }

    /**
     * The rate is the company's own setting, and the owner asked for a place to
     * put it. Pricing in dollars without one produces bills that cannot be
     * totalled in the currency every importer is charged in — so it is refused,
     * with the reason, rather than silently producing a dollar bill.
     */
    public function test_pricing_in_dollars_requires_the_companys_rate(): void
    {
        $company = $this->company();
        $admin = $this->admin($company);

        $company->update(['billing_style' => 'cedis', 'ghs_per_usd' => null]);

        $this->actingAs($admin)
            ->put(route('company.settings.update'), [
                'billing_style' => 'usd',
                'usd_rate_per_cbm' => 180,
                'ghs_per_usd' => null,
            ])
            ->assertSessionHasErrors('ghs_per_usd');

        $this->assertSame('cedis', $company->fresh()->billing_style);
    }

    /** With a rate, the same request is accepted and saved. */
    public function test_the_rate_is_saved_with_the_dollar_pricing_style(): void
    {
        $company = $this->company();
        $admin = $this->admin($company);

        $this->actingAs($admin)
            ->put(route('company.settings.update'), [
                'billing_style' => 'usd',
                'usd_rate_per_cbm' => 180,
                'ghs_per_usd' => 12.75,
            ])
            ->assertSessionHasNoErrors();

        $company->refresh();

        $this->assertSame('usd', $company->billing_style);
        $this->assertSame('12.7500', (string) $company->ghs_per_usd);
        $this->assertTrue($company->billsInDollars());
    }
}
