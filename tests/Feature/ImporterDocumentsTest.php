<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\CustomsClearance;
use App\Models\ImporterPayment;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Services\CustomsClearanceService;
use App\Services\ImporterLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 3, items 8 and 9, and the importer's customs timeline.
 *
 *   - item 8: the importer can download their bill, a receipt for a payment
 *     they made, and a running statement — and the statement's arithmetic has
 *     to agree with the outstanding figure the rest of the system reports,
 *     including part payments by hand and online refunds;
 *   - item 9: the ready-for-collection notice says where, when, what to bring
 *     and the code — in the portal and in the text message;
 *   - the customs timeline: what a person at the port recorded, in order.
 *
 * The isolation rule is the one to be most careful about: this portal knows
 * people by their phone number, not by a user account, so every one of these
 * routes must re-check that the record belongs to the importer who signed in.
 */
class ImporterDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->company = Company::firstOrFail();
        $this->customer = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-8801',
            'name' => 'Statement Importer',
            'location' => 'Accra',
            'phone' => '233244440001',
            'shipping_mark' => 'SI(8801)',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    private function asImporter(?Customer $customer = null): static
    {
        $customer ??= $this->customer;

        return $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', $customer->phone)]);
    }

    private function otherImporter(string $name = 'Other Importer'): Customer
    {
        return Customer::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-'.Str::random(5),
            'name' => $name,
            'location' => 'Tema',
            'phone' => '233244440002',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    /** A confirmed bill with a charge, for the given importer. */
    private function bill(Customer $customer, float $charge = 1000.0, string $currency = 'GHS'): Consolidation
    {
        return Consolidation::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'reference' => 'CON-'.Str::random(6),
            'status' => 'confirmed',
            'currency' => $currency,
            'charge_amount' => $charge,
            'amount_paid' => 0,
            'confirmed_at' => now()->subDays(5),
            'total_cbm' => 2.0,
            'rate_per_cbm' => $charge / 2,
        ]);
    }

    /** An online payment, settled, as Paystack would leave it. */
    private function paidOnline(Consolidation $bill, float $amount, array $overrides = []): ImporterPayment
    {
        return ImporterPayment::withoutGlobalScopes()->create(array_merge([
            'company_id' => $bill->company_id,
            'customer_id' => $bill->customer_id,
            'consolidation_id' => $bill->id,
            'gateway' => 'paystack',
            'reference' => 'PSK-'.Str::random(8),
            'provider_reference' => '9988'.random_int(1000, 9999),
            'amount' => $amount,
            'currency' => $bill->currency,
            'status' => 'success',
            'channel' => 'card',
            'paid_at' => now()->subDays(3),
        ], $overrides));
    }

    // --------------------------------------------------------------- the ledger

    public function test_the_statement_reconciles_with_what_the_system_says_is_owed(): void
    {
        // A bill part-paid by hand at the counter, and a second bill paid
        // online in full — then refunded in part. The statement must add up to
        // the same outstanding figure the company's own reports use.
        $first = $this->bill($this->customer, 1000.0);
        $first->update(['amount_paid' => 400.0, 'last_payment_at' => now()->subDay(), 'payment_note' => 'Cash at the counter']);

        $second = $this->bill($this->customer, 600.0);
        $payment = $this->paidOnline($second, 600.0);
        $second->update(['amount_paid' => 300.0, 'last_payment_at' => now()]);
        $payment->update(['status' => 'part_refunded', 'refunded_amount' => 300.0, 'refunded_at' => now()]);

        $statement = app(ImporterLedgerService::class)->forCustomer($this->customer);

        $expectedOutstanding = round(
            (float) $first->fresh()->outstandingAmount() + (float) $second->fresh()->outstandingAmount(),
            2,
        );

        $this->assertSame(
            $expectedOutstanding,
            round((float) $statement['totals']['GHS']['outstanding'], 2),
            'the statement balance must equal the outstanding amount the rest of the system reports',
        );
        $this->assertSame(1600.0, round((float) $statement['totals']['GHS']['billed'], 2));
        // Money in is counted gross, with refunds on their own line: a statement
        // that quietly nets them off cannot be checked line by line.
        $this->assertSame(1000.0, round((float) $statement['totals']['GHS']['paid'], 2));
        $this->assertSame(300.0, round((float) $statement['totals']['GHS']['refunded'], 2));

        $kinds = array_column($statement['rows'], 'kind');
        $this->assertContains('bill', $kinds);
        $this->assertContains('payment', $kinds);
        $this->assertContains('counter_payment', $kinds);
        $this->assertContains('refund', $kinds);

        // The reconciliation, stated both ways: the last line's running balance
        // is the total the company's own reports call outstanding.
        $last = end($statement['rows']);
        $this->assertSame($expectedOutstanding, round((float) $last['balance'], 2));
    }

    public function test_the_statement_only_holds_this_importers_money(): void
    {
        $mine = $this->bill($this->customer, 500.0);
        $theirs = $this->bill($this->otherImporter(), 900.0);

        $statement = app(ImporterLedgerService::class)->forCustomer($this->customer);

        $this->assertSame(500.0, round((float) $statement['totals']['GHS']['billed'], 2));
        $references = array_column($statement['rows'], 'reference');
        $this->assertContains($mine->reference, $references);
        $this->assertNotContains($theirs->reference, $references);
    }

    // ------------------------------------------------------------- the downloads

    public function test_the_importer_can_download_their_own_bill(): void
    {
        $bill = $this->bill($this->customer, 750.0);

        $this->asImporter()
            ->get(route('customer.documents.bill', $bill))
            ->assertOk()
            ->assertSee('Importer bill')
            ->assertSee($bill->reference)
            ->assertSee('Statement Importer');
    }

    public function test_another_importers_bill_is_not_reachable(): void
    {
        $theirs = $this->bill($this->otherImporter(), 900.0);

        $this->asImporter()
            ->get(route('customer.documents.bill', $theirs))
            ->assertNotFound();
    }

    public function test_the_importer_can_download_a_receipt_for_their_own_payment(): void
    {
        $bill = $this->bill($this->customer, 600.0);
        $payment = $this->paidOnline($bill, 600.0);

        $this->asImporter()
            ->get(route('customer.documents.receipt', $payment))
            ->assertOk()
            ->assertSee('Receipt')
            ->assertSee($payment->reference);
    }

    public function test_another_importers_receipt_is_not_reachable(): void
    {
        $theirs = $this->bill($this->otherImporter(), 600.0);
        $payment = $this->paidOnline($theirs, 600.0);

        $this->asImporter()
            ->get(route('customer.documents.receipt', $payment))
            ->assertNotFound();
    }

    public function test_the_statement_downloads_as_a_page_and_as_a_file(): void
    {
        $bill = $this->bill($this->customer, 1200.0);
        $this->paidOnline($bill, 200.0);

        $this->asImporter()
            ->get(route('customer.documents.statement', ['customer_id' => $this->customer->id]))
            ->assertOk()
            ->assertSee('Statement of account')
            ->assertSee($bill->reference)
            ->assertSee('Outstanding');

        $response = $this->asImporter()
            ->get(route('customer.documents.statement.csv', ['customer_id' => $this->customer->id]))
            ->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Date,Reference,Description,Charged,Paid,Balance,Currency', $csv);
        $this->assertStringContainsString($bill->reference, $csv);
        $this->assertStringContainsString('Outstanding', $csv);
        $this->assertStringContainsString('1200.00', $csv);
        $this->assertStringContainsString('1000.00', $csv, 'the balance after the part payment');
    }

    public function test_a_statement_cannot_be_opened_for_another_importers_account(): void
    {
        $stranger = $this->otherImporter('Stranger');

        $this->asImporter()
            ->get(route('customer.documents.statement', ['customer_id' => $stranger->id]))
            ->assertNotFound();

        $this->asImporter()
            ->get(route('customer.documents.statement.csv', ['customer_id' => $stranger->id]))
            ->assertNotFound();
    }

    // ------------------------------------------------- the portal screen itself

    public function test_the_portal_carries_the_statement_the_payments_and_the_clearances(): void
    {
        $bill = $this->bill($this->customer, 1000.0);
        $payment = $this->paidOnline($bill, 250.0);

        [$clearance, $batch] = $this->clearanceFor($this->customer);

        $this->asImporter()
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('charges.0.bill_url', route('customer.documents.bill', $bill->id))
                ->where('payments.0.receipt_url', route('customer.documents.receipt', $payment->id))
                ->where('statement.customer.id', $this->customer->id)
                ->where('statement.totals.GHS.billed', fn ($value) => (float) $value === 1000.0)
                ->has('statement.rows')
                ->where('clearances.0.boe_number', 'BOE-2026-555001')
                ->where('clearances.0.reference', $batch->reference)
                ->where('clearances.0.stage', 'lodged')
                ->has('clearances.0.events'));
    }

    public function test_the_timeline_shows_each_stage_in_order_with_who_recorded_it(): void
    {
        [$clearance] = $this->clearanceFor($this->customer);
        $staff = $this->staffUser();

        $service = app(CustomsClearanceService::class);
        $service->advance($clearance, 'valued', ['note' => 'Valuation under way'], $staff);
        $service->advance($clearance, 'duty_assessed', ['duty_assessed' => 1840.5], $staff);

        $this->asImporter()
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clearances.0.stage', 'duty_assessed')
                ->where('clearances.0.duty_assessed', fn ($value) => (float) $value === 1840.5)
                ->has('clearances.0.events', 3)
                ->where('clearances.0.events.1.stage', 'valued')
                ->where('clearances.0.events.1.note', 'Valuation under way')
                ->where('clearances.0.events.1.recorded_by', $staff->name));
    }

    public function test_the_collection_notice_carries_where_when_what_to_bring_and_the_code(): void
    {
        [$clearance] = $this->clearanceFor($this->customer);
        $staff = $this->staffUser();

        app(CustomsClearanceService::class)->advance($clearance, 'ready_for_collection', [
            'collection_code' => 'TEMA-4821',
            'collection_point' => 'Tema warehouse, gate 2',
            'collection_hours' => 'Mon–Sat, 8:00–17:00',
            'collection_instructions' => 'Photo ID and the collection code',
        ], $staff);

        // In the portal: the notice the importer acts on.
        $this->asImporter()
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clearances.0.collection.code', 'TEMA-4821')
                ->where('clearances.0.collection.point', 'Tema warehouse, gate 2')
                ->where('clearances.0.collection.hours', 'Mon–Sat, 8:00–17:00')
                ->where('clearances.0.collection.bring', 'Photo ID and the collection code'));

        // And in the words of the message that goes to the handset.
        $notice = Notification::where('customer_id', $this->customer->id)
            ->where('event_type', 'customs_ready_for_collection')
            ->where('channel', 'sms')
            ->firstOrFail();

        $this->assertStringContainsString('TEMA-4821', $notice->rendered_message);
        $this->assertStringContainsString('Tema warehouse, gate 2', $notice->rendered_message);
        $this->assertStringContainsString('Mon–Sat', $notice->rendered_message);
    }

    public function test_the_collection_notice_reads_sensibly_when_the_office_left_a_detail_blank(): void
    {
        [$clearance] = $this->clearanceFor($this->customer);

        app(CustomsClearanceService::class)->advance($clearance, 'ready_for_collection', [
            'collection_code' => 'TEMA-9000',
            'collection_point' => 'Tema warehouse',
        ], $this->staffUser());

        $notice = Notification::where('customer_id', $this->customer->id)
            ->where('event_type', 'customs_ready_for_collection')
            ->where('channel', 'app')
            ->firstOrFail();

        // No blank holes and no dangling punctuation: the sentence falls back
        // to plain English rather than leaving the importer to guess.
        $this->assertStringContainsString('during our opening hours', $notice->rendered_message);
        $this->assertStringContainsString('photo ID', $notice->rendered_message);
        $this->assertStringNotContainsString(':hours', $notice->rendered_message);
        $this->assertStringNotContainsString(':bring', $notice->rendered_message);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0: CustomsClearance, 1: ShipmentBatch} */
    private function clearanceFor(Customer $customer): array
    {
        $batch = ShipmentBatch::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'reference' => 'SEA-'.Str::random(6),
            'shipping_method' => 'sea',
            'origin' => 'Guangzhou',
            'destination' => 'Tema',
            'status' => 'arrived_ghana',
        ]);

        Package::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-'.Str::random(5),
            'courier_tracking_number' => '4'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'shipping_mark' => 'SI('.Str::random(5).')',
            'description' => 'Household goods',
            'expected_quantity' => 1,
            'received_quantity' => 1,
            'current_status' => 'arrived_ghana',
            'received_at' => now(),
        ]);

        // Through the service, because that is what production does — and the
        // first stage of a real timeline is the lodgement itself.
        $clearance = app(CustomsClearanceService::class)->open([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-555001',
            'clearing_agent_name' => 'Tema Clearing Services',
            'currency' => 'GHS',
        ]);

        return [$clearance, $batch];
    }

    private function staffUser(): User
    {
        return User::create([
            'company_id' => $this->company->id,
            'name' => 'Ghana Desk',
            'email' => Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => 'ghana_operations',
            'email_verified_at' => now(),
        ]);
    }
}
