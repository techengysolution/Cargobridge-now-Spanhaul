<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contract tests for /api/v1/invoices (slice 2).
 *
 * The promise: the API reports the importer's running account — bills,
 * payments, refunds, outstanding — using the exact arithmetic of
 * ImporterLedgerService, the same figure both desks already see. Cedi and
 * dollar are never added together; a foreign importer's code is a plain
 * 404; and the payload carries no internal receipt URLs.
 */
class ApiV1InvoicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function companyNamed(string $suffix): Company
    {
        $name = 'Money Test Co '.$suffix;

        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$suffix,
            'contact_name' => 'C',
            'contact_email' => $suffix.'-money@carrier.test',
            'contact_phone' => '+233 20 000 0'.$suffix[0],
            'status' => 'active',
            'plan' => 'pilot',
            'staff_limit' => 5,
            'activated_at' => now(),
        ]);
    }

    private function importer(Company $company, string $code, string $name): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => $code,
            'name' => $name,
            'phone' => '+233 24 000 '.substr(hash('crc32', 'money-'.$code), -4),
            'location' => 'Accra',
            'is_active' => true,
        ]);
    }

    /** A confirmed bill: the charge is finalCharge() = charge_amount here. */
    private function bill(Company $company, Customer $customer, string $reference, float $charge, ?Carbon $confirmedAt = null, float $amountPaid = 0.0): Consolidation
    {
        return Consolidation::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'reference' => $reference,
            'total_cbm' => 1.0,
            'rate_per_cbm' => $charge,
            'charge_amount' => $charge,
            'amount_paid' => $amountPaid,
            'status' => 'confirmed',
            'confirmed_at' => $confirmedAt ?? now()->subDays(30),
            'last_payment_at' => $amountPaid > 0 ? ($confirmedAt ?? now()->subDays(30)) : null,
        ]);
    }

    private function onlinePayment(Company $company, Customer $customer, Consolidation $bill, float $amount, string $currency, string $reference, ?Carbon $paidAt = null): ImporterPayment
    {
        return ImporterPayment::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'consolidation_id' => $bill->id,
            'gateway' => 'paystack',
            'channel' => 'momo',
            'reference' => $reference,
            'provider_reference' => 'psk_'.$reference,
            'amount' => $amount,
            'currency' => $currency,
            'status' => 'success',
            'paid_at' => $paidAt ?? now()->subDays(20),
        ]);
    }

    private function presentToken(string $plain): array
    {
        return ['Authorization' => 'Bearer '.$plain];
    }

    /**
     * JSON has no float type: the API sends 1000.0, it comes back as 1000.
     * Money assertions must compare numerically, not by type.
     */
    private function money(mixed $value): float
    {
        return (float) $value;
    }

    /** @param  list<string>  $scopes */
    private function issue(Company $company, array $scopes): array
    {
        return ApiCredential::issue($company, 'Money client', $scopes);
    }

    public function test_the_summary_lists_only_its_own_importers_with_the_true_outstanding(): void
    {
        $mine = $this->companyNamed('own');
        $theirs = $this->companyNamed('other');

        $adjoa = $this->importer($mine, 'C-1001', 'Adjoa Mensah');
        $bill = $this->bill($mine, $adjoa, 'CL-1001', 1000.0);
        $this->onlinePayment($mine, $adjoa, $bill, 400.0, 'GHS', 'P-1001');

        $this->importer($mine, 'C-1002', 'Kwame Nkrumah Jnr.'); // no activity yet

        $foreign = $this->importer($theirs, 'C-2001', 'Foreign Importer');
        $foreignBill = $this->bill($theirs, $foreign, 'CL-2001', 9999.0);

        [, $plain] = $this->issue($mine, ['read:invoices']);
        $response = $this->getJson('/api/v1/invoices?per_page=100', $this->presentToken($plain))->assertOk()->json();

        $codes = array_column($response['data'], 'customer_code');
        $this->assertSame(['C-1001', 'C-1002'], $codes);
        $this->assertNotContains('C-2001', $codes);

        $adjoaRow = collect($response['data'])->firstWhere('customer_code', 'C-1001');
        $this->assertSame('GHS', $adjoaRow['currency']);
        $this->assertSame(1000.0, $this->money($adjoaRow['totals']['GHS']['billed']));
        $this->assertSame(400.0, $this->money($adjoaRow['totals']['GHS']['paid']));
        $this->assertSame(600.0, $this->money($adjoaRow['totals']['GHS']['outstanding']));

        $kwameRow = collect($response['data'])->firstWhere('customer_code', 'C-1002');
        $this->assertNull($kwameRow['currency']);
        $this->assertSame([], $kwameRow['totals']);
    }

    public function test_cedi_and_dollar_are_never_added_together(): void
    {
        $company = $this->companyNamed('multi');
        $importer = $this->importer($company, 'C-1101', 'Richmond Boateng');
        $bill = $this->bill($company, $importer, 'CL-1101', 500.0);
        $this->onlinePayment($company, $importer, $bill, 100.0, 'USD', 'P-1101');

        [, $plain] = $this->issue($company, ['read:invoices']);
        $row = collect($this->getJson('/api/v1/invoices', $this->presentToken($plain))->json('data'))
            ->firstWhere('customer_code', 'C-1101');

        $this->assertNull($row['currency'], 'a mixed-currency account must not report one currency');
        $this->assertSame(['GHS', 'USD'], array_keys($row['totals']));
        $this->assertSame(500.0, $this->money($row['totals']['GHS']['billed']));
        $this->assertSame(500.0, $this->money($row['totals']['GHS']['outstanding']));
        $this->assertSame(100.0, $this->money($row['totals']['USD']['paid']));
        $this->assertSame(-100.0, $this->money($row['totals']['USD']['outstanding']));
    }

    public function test_the_statement_carries_rows_running_balance_and_totals(): void
    {
        $company = $this->companyNamed('statement');
        $importer = $this->importer($company, 'C-1201', 'Nana Yaa Appiah');
        $bill = $this->bill($company, $importer, 'CL-1201', 1000.0, Carbon::parse('2026-09-01 09:00:00'));
        $this->onlinePayment($company, $importer, $bill, 400.0, 'GHS', 'P-1201', Carbon::parse('2026-09-10 15:30:00'));

        [, $plain] = $this->issue($company, ['read:invoices']);
        $data = $this->getJson('/api/v1/invoices/C-1201', $this->presentToken($plain))
            ->assertOk()
            ->json('data');

        $this->assertSame('C-1201', $data['customer']['customer_code']);
        $this->assertSame('Nana Yaa Appiah', $data['customer']['name']);
        $this->assertSame(2, $data['row_count']);
        $this->assertSame(['bill', 'payment'], array_column($data['rows'], 'kind'));

        $this->assertSame(1000.0, $this->money($data['rows'][0]['debit']));
        $this->assertSame(1000.0, $this->money($data['rows'][0]['balance']));
        $this->assertSame(400.0, $this->money($data['rows'][1]['credit']));
        $this->assertSame(600.0, $this->money($data['rows'][1]['balance']));

        $this->assertSame(1000.0, $this->money($data['totals']['GHS']['billed']));
        $this->assertSame(400.0, $this->money($data['totals']['GHS']['paid']));
        $this->assertSame(600.0, $this->money($data['totals']['GHS']['outstanding']));

        // No internal portal URLs, no company branding block, no raw ids.
        foreach ($data['rows'] as $row) {
            $this->assertArrayNotHasKey('link', $row);
        }
        $this->assertArrayNotHasKey('company', $data);
        $this->assertArrayNotHasKey('id', $data['customer']);
        $this->assertStringNotContainsString('receipt', json_encode($data));
    }

    public function test_a_ranged_statement_reports_the_opening_balance(): void
    {
        $company = $this->companyNamed('ranged');
        $importer = $this->importer($company, 'C-1301', 'Kofi Addo');
        $bill = $this->bill($company, $importer, 'CL-1301', 1000.0, Carbon::parse('2026-09-01 09:00:00'));
        $this->onlinePayment($company, $importer, $bill, 400.0, 'GHS', 'P-1301', Carbon::parse('2026-09-10 15:30:00'));

        [, $plain] = $this->issue($company, ['read:invoices']);
        $data = $this->getJson('/api/v1/invoices/C-1301?from=2026-09-05&to=2026-09-20', $this->presentToken($plain))
            ->assertOk()
            ->json('data');

        $this->assertSame(['payment'], array_column($data['rows'], 'kind'));
        $this->assertNotNull($data['period']);
        $this->assertSame(1000.0, $this->money($data['period']['opening']['GHS']), 'money moved before the range is the opening balance');
        $this->assertSame(400.0, $this->money($data['totals']['GHS']['paid']));
        // The range's outstanding is the range's own movement (billed in
        // range, less paid in range) — the account balance at the end of the
        // range is opening + outstanding = closing.
        $this->assertSame(-400.0, $this->money($data['totals']['GHS']['outstanding']));
        $this->assertSame(600.0, $this->money($data['totals']['GHS']['closing']), 'opening plus the range\'s movement');
    }

    public function test_counter_payments_recorded_by_hand_are_part_of_the_account(): void
    {
        $company = $this->companyNamed('byhand');
        $importer = $this->importer($company, 'C-1401', 'Akosua Frempong');
        // No online payment: the office recorded 300 of the 1000 bill by hand.
        $this->bill($company, $importer, 'CL-1401', 1000.0, Carbon::parse('2026-09-01 09:00:00'), 300.0);

        [, $plain] = $this->issue($company, ['read:invoices']);
        $data = $this->getJson('/api/v1/invoices/C-1401', $this->presentToken($plain))->assertOk()->json('data');

        $kinds = array_column($data['rows'], 'kind');
        $this->assertContains('counter_payment', $kinds);
        $this->assertSame(300.0, $this->money($data['totals']['GHS']['paid']));
        $this->assertSame(700.0, $this->money($data['totals']['GHS']['outstanding']));
    }

    public function test_another_companies_importer_is_a_plain_404(): void
    {
        $mine = $this->companyNamed('iso1');
        $theirs = $this->companyNamed('iso2');
        $foreign = $this->importer($theirs, 'C-1501', 'Secret Importer');
        $this->bill($theirs, $foreign, 'CL-1501', 4242.0);

        [, $plain] = $this->issue($mine, ['read:invoices']);

        $this->getJson('/api/v1/invoices/C-1501', $this->presentToken($plain))->assertNotFound();
        $this->getJson('/api/v1/invoices/C-NOPE', $this->presentToken($plain))->assertNotFound();
    }

    public function test_it_rejects_invoice_calls_without_the_scope(): void
    {
        $company = $this->companyNamed('noscope');
        [, $plain] = $this->issue($company, ['read:packages']);

        $this->getJson('/api/v1/invoices', $this->presentToken($plain))
            ->assertStatus(403)
            ->assertJson(['error' => 'insufficient_scope', 'required_scope' => 'read:invoices']);
    }

    public function test_an_invalid_date_is_a_422(): void
    {
        $company = $this->companyNamed('dates');
        $importer = $this->importer($company, 'C-1601', 'Yaw Danso');
        $this->bill($company, $importer, 'CL-1601', 100.0);

        [, $plain] = $this->issue($company, ['read:invoices']);

        $this->getJson('/api/v1/invoices/C-1601?from=2026-02-30', $this->presentToken($plain))
            ->assertStatus(422)
            ->assertJson(['error' => 'invalid_date']);
    }
}
