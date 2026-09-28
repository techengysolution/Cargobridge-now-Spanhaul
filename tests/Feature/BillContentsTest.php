<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The importer's bill, line by line against the owner's list.
 *
 * On 28 September 2026 he wrote out what a bill must carry: company logo and
 * name, bill number and date, importer name / phone / shipping mark, shipment
 * reference, line items (CBM or kg × rate), the total due, a due date, payment
 * instructions (Mobile Money or cash until Paystack is on) and the outstanding
 * balance. And one standing rule that came with the answers: **everything going
 * to a customer is in GHS.**
 *
 * His printer is a browser and his phone is the acceptance test, so this reads
 * the rendered page rather than trusting the template.
 */
class BillContentsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->company = Company::firstOrFail();
        $this->admin = User::create([
            'company_id' => $this->company->id, 'name' => 'Bill Admin',
            'email' => 'bill.admin.'.Str::random(6).'@carrier.test',
            'phone' => '+233 20 000 0000', 'role' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
        $this->customer = Customer::where('company_id', $this->company->id)->firstOrFail();
    }

    /** A confirmed, billed consolidation of one package. */
    private function bill(array $overrides = []): Consolidation
    {
        $warehouse = Warehouse::where('company_id', $this->company->id)->firstOrFail();

        $package = Package::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $warehouse->id,
            'courier_tracking_number' => 'BILL-'.Str::upper(Str::random(6)),
            'internal_package_id' => 'GT-BILL-'.Str::upper(Str::random(4)),
            'secure_token' => Str::random(32),
            'shipping_mark' => 'GT(BILL-ACCRA-01)',
            'shipping_method' => 'sea',
            'description' => 'Household goods',
            'expected_quantity' => 3,
            'received_quantity' => 3,
            'actual_weight' => 42.5,
            'length_cm' => 60, 'width_cm' => 50, 'height_cm' => 40,
            'current_status' => 'ready_for_collection',
            'received_at' => now(),
        ]);

        $consolidation = Consolidation::create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-BILL-01',
            'status' => 'confirmed',
            'currency' => 'GHS',
            'rate_per_cbm' => 900,
            'rate_currency' => 'GHS',
            'total_cbm' => 1.2,
            'charge_amount' => 1080,
            'amount_paid' => 300,
            'bill_due_at' => now()->addDays(7),
            'created_by' => $this->admin->id,
            'confirmed_at' => now(),
        ], $overrides));

        $package->update(['consolidation_id' => $consolidation->id]);

        return $consolidation;
    }

    private function page(Consolidation $consolidation): string
    {
        return $this->actingAs($this->admin)
            ->get(route('documents.bill', $consolidation))
            ->assertOk()
            ->getContent();
    }

    public function test_the_bill_carries_every_line_the_owner_listed(): void
    {
        $this->company->update([
            'name' => 'Tech Engy Freight',
            'support_phone' => '+233 30 000 0000',
            'ghana_office_address' => '12 Harbour Road, Tema',
            'momo_number' => '024 111 2222',
            'momo_account_name' => 'Tech Engy Freight',
        ]);

        $consolidation = $this->bill();
        $mark = $this->customer->currentShippingMark($this->company->fresh());
        $html = $this->page($consolidation);

        // Company name + where to reach them.
        $this->assertStringContainsString('Tech Engy Freight', $html, 'the company name must be on the bill');
        $this->assertStringContainsString('+233 30 000 0000', $html);

        // Bill number and a bill DATE (not just the moment it was printed).
        $this->assertStringContainsString('CONS-BILL-01', $html);
        $this->assertStringContainsString('Bill number', $html);
        $this->assertStringContainsString('Bill date', $html);
        $this->assertStringContainsString($consolidation->created_at->format('d M Y'), $html);

        // Importer name, phone and shipping mark.
        $this->assertStringContainsString($this->customer->name, $html);
        $this->assertStringContainsString((string) $this->customer->phone, $html);
        $this->assertStringContainsString($mark, $html, 'the importer\'s shipping mark must be on the bill');

        // The charge line: volume × rate, and the weight carried.
        $this->assertStringContainsString('1.200 CBM', $html);
        $this->assertStringContainsString('900.00 per CBM', $html);
        $this->assertStringContainsString('42.50 kg', $html);

        // Total due, amount received, outstanding balance, due date.
        $this->assertStringContainsString('1,080.00', $html, 'the total due must be printed');
        $this->assertStringContainsString('300.00', $html, 'what has been paid must be printed');
        $this->assertStringContainsString('Outstanding balance', $html);
        $this->assertStringContainsString('780.00', $html, 'the outstanding balance must be the arithmetic, not a copy');
        $this->assertStringContainsString('Due date', $html);
        $this->assertStringContainsString($consolidation->bill_due_at->format('d M Y'), $html);

        // Payment instructions: MoMo and cash, as he asked ("just momo or cash").
        $this->assertStringContainsString('024 111 2222', $html, 'the MoMo number must be printed');
        $this->assertStringContainsString('Tech Engy Freight', $html);
        $this->assertStringContainsString('Cash is accepted at', $html);
        $this->assertStringContainsString('12 Harbour Road, Tema', $html);
    }

    public function test_a_bill_is_in_cedis_even_when_the_company_priced_in_dollars(): void
    {
        // Pricing in dollars is allowed; the CUSTOMER's document is in cedis.
        $consolidation = $this->bill([
            'rate_currency' => 'USD',
            'rate_per_cbm' => 100,
            'fx_rate' => 12.75,
            'total_cbm' => 1.0,
            'charge_amount' => 1275,
            'currency' => 'GHS',
        ]);

        $html = $this->page($consolidation);

        $this->assertStringContainsString('GHS 1,275.00 per CBM', $html, 'the rate is shown in cedis: 100 USD × 12.75');
        $this->assertStringContainsString('GHS 1,275.00', $html);
        $this->assertStringNotContainsString('USD 1,275', $html, 'no dollar figure may be presented as what the importer owes');
    }

    public function test_the_bill_names_the_shipment_the_cargo_is_on(): void
    {
        $consolidation = $this->bill();
        $package = $consolidation->packages()->firstOrFail();

        $batch = \App\Models\ShipmentBatch::create([
            'company_id' => $this->company->id, 'reference' => 'SEA-BILL-04', 'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China', 'destination' => 'Tema, Ghana', 'status' => 'in_transit',
            'created_by' => $this->admin->id,
        ]);
        $package->update(['shipment_batch_id' => $batch->id]);

        $html = $this->page($consolidation->fresh());

        $this->assertStringContainsString('Shipment', $html);
        $this->assertStringContainsString('SEA-BILL-04', $html, 'a bill and a waybill must describe the same consignment');
    }

    public function test_a_bill_with_no_shipment_yet_prints_a_dash_not_a_blank(): void
    {
        $html = $this->page($this->bill());

        $this->assertMatchesRegularExpression('/Shipment<\/span><span class="v mono">—/', $html);
    }

    public function test_the_payment_block_names_the_portal_only_when_online_payment_is_really_on(): void
    {
        $consolidation = $this->bill();

        // Paystack is off (the standing rule): no online-payment promise at all.
        $this->company->update(['paystack_connection_status' => 'disconnected']);
        $this->assertStringNotContainsString('Pay online at', $this->page($consolidation));

        // A company that has connected Paystack gets the honest sentence — the
        // link itself is issued per payment, so the bill points at the portal.
        $this->company->update(['paystack_connection_status' => 'connected']);
        $html = $this->page($consolidation);
        if (app(\App\Services\PaystackService::class)->configured()) {
            $this->assertStringContainsString('Pay online at', $html);
            $this->assertStringContainsString('pay by card', $html);
        } else {
            $this->assertStringNotContainsString('Pay online at', $html, 'without a configured Paystack key the bill must not promise it');
        }
    }

    public function test_the_momo_details_are_saved_once_and_print_on_every_bill(): void
    {
        $this->actingAs($this->admin)
            ->put(route('company.settings.update'), [
                'momo_number' => '020 999 8888',
                'momo_account_name' => 'Tech Engy Ltd',
            ])
            ->assertRedirect();

        $this->assertSame('020 999 8888', $this->company->fresh()->momo_number);
        $this->assertSame('Tech Engy Ltd', $this->company->fresh()->momo_account_name);

        $this->assertStringContainsString('020 999 8888', $this->page($this->bill()));
    }

    public function test_a_momo_account_name_without_a_number_is_refused(): void
    {
        // A name with no number is a payment instruction nobody can follow.
        $this->actingAs($this->admin)
            ->put(route('company.settings.update'), ['momo_account_name' => 'Tech Engy Ltd'])
            ->assertSessionHasErrors('momo_number');

        $this->assertNull($this->company->fresh()->momo_account_name);

        // A number on its own is fine: it prints, and MoMo shows the name.
        $this->actingAs($this->admin)
            ->put(route('company.settings.update'), ['momo_number' => '024 000 1111'])
            ->assertSessionHasNoErrors();

        $this->assertSame('024 000 1111', $this->company->fresh()->momo_number);
    }
}
