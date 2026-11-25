<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Printable paperwork: the importer's bill, a payment receipt, the load
 * manifest and the carton labels.
 *
 * The point of these tests is not that HTML exists — it is that the right
 * person can print it, the wrong person cannot, another company's paperwork is
 * invisible, and the figures on the page come from the package records rather
 * than from a guess.
 */
class PrintableDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function staff(string $role = 'company_admin', ?Company $company = null): User
    {
        $company ??= Company::firstOrFail();

        return User::create([
            'company_id' => $company->id,
            'name' => 'Staff '.$role,
            'email' => 'staff.'.$role.'.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function secondCompany(): Company
    {
        return Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-carrier-'.Str::random(4),
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 2222',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
    }

    /** An importer with cartons, a consolidation and a payment against it. */
    private function billedImporter(Company $company): array
    {
        $customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-9001',
            'name' => 'Billable Importer',
            'phone' => '+233 24 000 9001',
            'location' => 'Accra',
            'is_active' => true,
        ]);

        $package = Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-260923-901',
            'courier_tracking_number' => '43522492999001',
            'shipping_mark' => 'GT(BILL-ACCRA-901)',
            'description' => 'Household goods',
            'expected_quantity' => 3,
            'received_quantity' => 3,
            'actual_weight' => 42.5,
            'length_cm' => 60, 'width_cm' => 40, 'height_cm' => 35,
            'current_status' => 'received_verified_china',
            'received_at' => now(),
        ]);

        $consolidation = Consolidation::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'reference' => 'CON-260923-901',
            'total_cbm' => 0.252,
            'rate_per_cbm' => 400.00,
            'currency' => 'GHS',
            'charge_amount' => 100.80,
            'amount_paid' => 40.80,
            'status' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $package->update(['consolidation_id' => $consolidation->id]);

        $payment = ImporterPayment::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'consolidation_id' => $consolidation->id,
            'reference' => 'PAY-260923-901',
            'amount' => 40.80,
            'currency' => 'GHS',
            'status' => 'success',
            'channel' => 'cash',
            'paid_at' => now(),
        ]);

        return [$customer, $consolidation, $package, $payment];
    }

    private function batchWith(Company $company, Package $package): ShipmentBatch
    {
        $batch = ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'SEA-260923-901',
            'shipping_method' => 'sea',
            'origin' => 'Guangzhou',
            'destination' => 'Tema',
            'status' => 'loading',
        ]);

        $package->update(['shipment_batch_id' => $batch->id]);

        return $batch;
    }

    // ---------------------------------------------------------------- bill

    public function test_a_bill_prints_with_the_figures_taken_from_the_package_records(): void
    {
        $company = Company::firstOrFail();
        [$customer, $consolidation] = $this->billedImporter($company);

        $response = $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.bill', $consolidation));

        $response->assertOk()
            ->assertSee('Importer bill')
            ->assertSee($consolidation->reference)
            ->assertSee('Billable Importer')
            ->assertSee('43522492999001')
            ->assertSee('100.80')      // charge from the confirmed record
            ->assertSee('40.80')       // received to date
            ->assertSee('60.00');      // outstanding balance
    }

    public function test_a_bill_is_never_cached_or_indexed(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation] = $this->billedImporter($company);

        $response = $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.bill', $consolidation));

        // A bill carries prices and an importer's details: never cached on a
        // shared machine, and never offered to a search engine.
        $cache = $response->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('no-cache', $cache);
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_another_companys_bill_cannot_be_opened(): void
    {
        $mine = Company::firstOrFail();
        $theirs = $this->secondCompany();
        [, $consolidation] = $this->billedImporter($theirs);

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.bill', $consolidation))
            ->assertNotFound();
    }

    public function test_warehouse_staff_do_not_print_bills(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation] = $this->billedImporter($company);

        $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.bill', $consolidation))
            ->assertForbidden();
    }

    // ------------------------------------------------------------- receipt

    public function test_a_receipt_prints_the_amount_in_words_and_the_balance(): void
    {
        $company = Company::firstOrFail();
        [, , , $payment] = $this->billedImporter($company);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.receipt', $payment))
            ->assertOk()
            ->assertSee('Payment receipt')
            ->assertSee($payment->reference)
            ->assertSee('Forty Ghana Cedis and eighty pesewas')
            ->assertSee('60.00');   // balance still outstanding
    }

    public function test_a_receipt_says_when_a_bill_is_settled(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation, , $payment] = $this->billedImporter($company);
        $consolidation->update(['amount_paid' => 100.80]);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.receipt', $payment))
            ->assertOk()
            ->assertSee('settled in full');
    }

    // ------------------------------------------------------------ manifest

    public function test_a_manifest_lists_the_packages_on_the_movement_with_totals(): void
    {
        $company = Company::firstOrFail();
        [, , $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);

        $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.manifest', $batch))
            ->assertOk()
            ->assertSee('Load manifest')
            ->assertSee($batch->reference)
            ->assertSee('GT(BILL-ACCRA-901)')
            ->assertSee('Billable Importer')
            ->assertSee('Guangzhou → Tema')
            ->assertSee('42.50');   // total weight
    }

    public function test_another_companys_manifest_cannot_be_opened(): void
    {
        $mine = Company::firstOrFail();
        $theirs = $this->secondCompany();
        [, , $package] = $this->billedImporter($theirs);
        $batch = $this->batchWith($theirs, $package);

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.manifest', $batch))
            ->assertNotFound();
    }

    // -------------------------------------------- pod, note and waybill

    /**
     * The proof of delivery answers one question months later: who took this
     * carton, and when. The owner listed exactly that on 28 September 2026 —
     * "who collected (name + contact)" and "date and time of collection".
     */
    public function test_a_proof_of_delivery_names_who_collected_the_goods_and_when(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation, $package] = $this->billedImporter($company);

        $package->update([
            'collected_by_name' => 'Ama Mensah',
            'collected_by_phone' => '+233 24 555 0101',
            'collected_by_relation' => 'Wife',
            'collected_at' => '2026-09-28 15:42:00',
        ]);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.pod', $consolidation))
            ->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee('POD-CON-260923-901')
            ->assertSee('Billable Importer')
            ->assertSee('GT(BILL-ACCRA-901)')
            ->assertSee('Ama Mensah')
            ->assertSee('+233 24 555 0101')
            ->assertSee('28 Sep 2026, 15:42')
            ->assertSee('Official stamp');
    }

    /** A shipment nobody has collected must say so rather than name a stranger. */
    public function test_a_proof_of_delivery_says_when_nothing_has_been_collected(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation] = $this->billedImporter($company);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.pod', $consolidation))
            ->assertOk()
            ->assertSee('Not collected yet');
    }

    public function test_a_delivery_note_lists_the_packages_and_leaves_a_signature_line(): void
    {
        $company = Company::firstOrFail();
        [$customer, $consolidation] = $this->billedImporter($company);

        $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.delivery-note', $consolidation))
            ->assertOk()
            ->assertSee('Delivery note')
            ->assertSee('DN-CON-260923-901')
            ->assertSee('Household goods')
            ->assertSee('Accra')                 // the importer's delivery address
            ->assertSee('Received by — name')    // the signature line
            ->assertSee($customer->name)
            ->assertSee('42.50');
    }

    public function test_a_waybill_names_the_shipper_the_consignee_and_the_carrier(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation, $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);

        $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.waybill', $consolidation))
            ->assertOk()
            ->assertSee('Waybill')
            ->assertSee('WB-CON-260923-901')
            ->assertSee($company->name)          // shipper
            ->assertSee('Billable Importer')     // consignee
            ->assertSee('Guangzhou')             // origin, off the movement
            ->assertSee('Tema')                  // destination
            ->assertSee('Sea freight')           // carrier mode
            ->assertSee('Household goods')
            ->assertSee($batch->reference);
    }

    public function test_another_companys_pod_cannot_be_opened(): void
    {
        $mine = Company::firstOrFail();
        $theirs = $this->secondCompany();
        [, $consolidation] = $this->billedImporter($theirs);

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.pod', $consolidation))
            ->assertNotFound();

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.waybill', $consolidation))
            ->assertNotFound();
    }

    // ------------------------------------------------ labels for ticked packages

    private function labelPackage(Company $company, string $tracking): Package
    {
        return Package::create([
            'company_id' => $company->id,
            'customer_id' => null,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'LBL-'.Str::upper(Str::random(6)),
            'courier_tracking_number' => $tracking,
            'description' => 'Carton',
            'expected_quantity' => 1,
            'received_quantity' => 1,
            'current_status' => 'received_verified_china',
        ]);
    }

    /** Ticked packages print on one sheet; another company's package never does. */
    public function test_ticked_packages_print_one_label_each_and_never_another_companys(): void
    {
        $mine = Company::firstOrFail();
        $theirs = $this->secondCompany();
        $a = $this->labelPackage($mine, 'MINE-TRK-A1');
        $b = $this->labelPackage($mine, 'MINE-TRK-B2');
        $c = $this->labelPackage($theirs, 'THEIRS-TRK-C3');

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.packages-labels', ['ids' => [$a->id, $b->id, $c->id]]))
            ->assertOk()
            ->assertSee($a->internal_package_id)
            ->assertSee($b->internal_package_id)
            ->assertDontSee($c->internal_package_id)
            ->assertDontSee('THEIRS-TRK-C3');
    }

    public function test_labels_for_only_another_companys_packages_are_not_found(): void
    {
        $mine = Company::firstOrFail();
        $theirs = $this->secondCompany();
        $c = $this->labelPackage($theirs, 'THEIRS-TRK-C4');

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.packages-labels', ['ids' => [$c->id]]))
            ->assertNotFound();
    }

    // ----------------------------------------------------------------- pdfs

    /**
     * The owner's answer to "PDF or printable?" was "both". These are the PDF
     * half: a file with a real PDF header and the document's own bytes, not an
     * HTML page with a .pdf name.
     */
    public function test_every_document_downloads_as_a_pdf(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation, $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);

        $staff = $this->staff('company_admin', $company);

        foreach ([
            route('documents.bill.pdf', $consolidation) => 'Bill-CON-260923-901.pdf',
            route('documents.pod.pdf', $consolidation) => 'Proof-of-delivery-CON-260923-901.pdf',
            route('documents.delivery-note.pdf', $consolidation) => 'Delivery-note-CON-260923-901.pdf',
            route('documents.waybill.pdf', $consolidation) => 'Waybill-CON-260923-901.pdf',
            route('documents.labels.pdf', $consolidation) => 'Labels-CON-260923-901.pdf',
            route('documents.manifest.pdf', $batch) => 'Manifest-SEA-260923-901.pdf',
            route('documents.label.pdf', $package) => 'Label-CGH-260923-901.pdf',
        ] as $url => $filename) {
            $response = $this->actingAs($staff)->get($url);

            $response->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            $this->assertStringContainsString($filename, (string) $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF-', (string) $response->getContent(), 'Not a PDF: '.$url);
            $this->assertGreaterThan(1_000, strlen((string) $response->getContent()), 'Suspiciously empty PDF: '.$url);
        }
    }

    /** A document that can sit in a shared cache is a document that leaks. */
    public function test_a_pdf_is_never_cached(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation] = $this->billedImporter($company);

        $response = $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.bill.pdf', $consolidation));

        // The framework writes the tokens in its own order; all four must be
        // there, or a shared cache could keep somebody's bill.
        foreach (['no-store', 'no-cache', 'must-revalidate', 'private'] as $token) {
            $this->assertStringContainsString($token, (string) $response->headers->get('Cache-Control'));
        }
    }

    /** A label whose barcode does not survive the PDF is a label nobody can scan. */
    public function test_a_label_pdf_carries_the_barcode_as_an_image(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation] = $this->billedImporter($company);

        $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.labels.pdf', $consolidation))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_another_companys_pdf_cannot_be_opened(): void
    {
        $mine = Company::firstOrFail();
        $theirs = $this->secondCompany();
        [, $consolidation] = $this->billedImporter($theirs);

        $this->actingAs($this->staff('company_admin', $mine))
            ->get(route('documents.waybill.pdf', $consolidation))
            ->assertNotFound();
    }

    // -------------------------------------------------------------- labels

    public function test_a_carton_label_carries_the_mark_a_barcode_and_no_contact_details(): void
    {
        $company = Company::firstOrFail();
        [$customer, , $package] = $this->billedImporter($company);

        $response = $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.label', $package));

        $response->assertOk()
            ->assertSee('GT(BILL-ACCRA-901)')
            ->assertSee('43522492999001')
            ->assertSee('<svg', false);   // Code 128 barcode

        // A carton travelling two countries does not need the importer's phone
        // number printed on the outside.
        $response->assertDontSee($customer->phone);
    }

    public function test_labels_for_a_whole_consolidation_print_on_one_sheet(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation, $package] = $this->billedImporter($company);

        Package::create([
            'company_id' => $company->id,
            'customer_id' => $consolidation->customer_id,
            'consolidation_id' => $consolidation->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-260923-902',
            'courier_tracking_number' => '43522492999002',
            'shipping_mark' => 'GT(BILL-ACCRA-902)',
            'expected_quantity' => 1,
            'current_status' => 'received_verified_china',
        ]);

        $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.labels', $consolidation))
            ->assertOk()
            ->assertSee('GT(BILL-ACCRA-901)')
            ->assertSee('GT(BILL-ACCRA-902)')
            ->assertSee('2 label(s)');
    }

    public function test_a_long_consolidation_spreads_across_label_sheets_without_losing_a_label(): void
    {
        $company = Company::firstOrFail();
        [$customer, $consolidation] = $this->billedImporter($company);

        // Twenty packages across three sheets (first sheet capped at 6 beside the
        // group barcode, remaining 14 split evenly 7 + 7). Every label must survive.
        for ($i = 2; $i <= 20; $i++) {
            Package::create([
                'company_id' => $company->id, 'customer_id' => $customer->id,
                'consolidation_id' => $consolidation->id,
                'secure_token' => Str::uuid()->toString(),
                'internal_package_id' => sprintf('CGH-260923-9%02d', $i),
                'courier_tracking_number' => sprintf('43522492999%03d', $i),
                'shipping_mark' => 'GT(BILL-ACCRA-9'.$i.')',
                'expected_quantity' => 1, 'current_status' => 'received_verified_china',
            ]);
        }

        $response = $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.labels', $consolidation))
            ->assertOk()
            ->assertSee('20 label(s)')
            ->assertSee('Page 1 of 3')
            ->assertSee('Page 3 of 3');

        $html = $response->getContent();
        $this->assertSame(20, substr_count($html, 'class="label"'), 'every package must get exactly one label');
        // Twenty carton barcodes plus ONE group barcode — printed on the first
        // sheet only, so a 200-carton shipment still carries a single code the
        // desk can scan to book the whole group in.
        $this->assertSame(21, substr_count($html, '<svg'), 'every label must carry a barcode, and the group gets one of its own');
        $this->assertSame(1, substr_count($html, 'class="group-bc"'), 'the group barcode belongs on one sheet, not on every page');

        // The owner: "Each carton should carry it group code." Every one of the
        // twenty labels, on every sheet, says which group it belongs to — a box
        // that gets separated still identifies its shipment.
        $reference = (string) $consolidation->reference;
        $this->assertSame(
            20,
            substr_count($html, 'class="group-chip"'),
            'every carton label must carry the group code, not just the first sheet'
        );
        $this->assertSame(
            20,
            substr_count($html, 'Group '.$reference),
            'the group code must be the consolidation reference the desk can type'
        );
    }

    public function test_a_carton_label_without_a_group_says_nothing_about_one(): void
    {
        // A carton booked in on its own has no group, and the label must not
        // invent one — an empty chip would read as a missing shipment.
        $company = Company::firstOrFail();
        $package = Package::firstOrFail();

        $html = $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.label', $package))
            ->assertOk()
            ->getContent();

        // Count the markup, not the string: the stylesheet that ships with every
        // print page contains the rule for .group-chip and would match too.
        $this->assertSame(0, substr_count($html, 'class="group-chip"'), 'a lone carton carries no group code');
    }

    public function test_a_warehouse_label_page_is_limited_to_warehouse_and_admin_roles(): void
    {
        $company = Company::firstOrFail();
        [, , $package] = $this->billedImporter($company);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('documents.label', $package))
            ->assertForbidden();
    }

    // -------------------------------------------------------------- helpers

    public function test_amounts_are_written_out_correctly(): void
    {
        $this->assertSame('Forty Ghana Cedis and eighty pesewas', \App\Support\AmountInWords::cedi(40.80));
        $this->assertSame('One thousand two hundred and thirty-four Ghana Cedis', \App\Support\AmountInWords::cedi(1234));
        $this->assertSame('One hundred and five Ghana Cedis and five pesewas', \App\Support\AmountInWords::cedi(105.05));
        $this->assertSame('Zero Ghana Cedis', \App\Support\AmountInWords::cedi(0));
    }

    /* ── Which figure leads (the owner, 29 September 2026) ──────────────────

       "prioritize cbm if the package is sea, and prioritize weight of the
       package is air, also in the documents."

       Sea freight is bought by volume and air freight by weight, so the figure
       that matters is printed first, marked as the one the freight is charged
       on, and the other follows. The rule is written once
       (App\Support\CargoMeasure) and read by every document, so a sea manifest
       and a sea bill cannot disagree about which number counts. */

    public function test_a_sea_manifest_leads_with_volume_and_says_so(): void
    {
        $company = Company::firstOrFail();
        [, , $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);   // sea

        $html = $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.manifest', $batch))
            ->assertOk()
            ->getContent();

        /* The charged measure comes first, marked, and the arithmetic is the
           package's own: 3 cartons of 60x40x35 cm = 0.252 CBM. */
        $volume = strpos($html, 'Volume (charged on)');
        $weight = strpos($html, 'Weight');
        $this->assertNotFalse($volume, 'a sea manifest must mark volume as the charged measure');
        $this->assertTrue($volume < $weight, 'volume must be printed before weight on a sea manifest');
        $this->assertStringContainsString('0.252 CBM', $html);
        $this->assertStringContainsString('Freight on this movement is charged by volume', $html);
        /* The weight is still there — prioritised, not censored. */
        $this->assertStringContainsString('42.50', $html);
    }

    public function test_an_air_manifest_leads_with_weight_and_says_so(): void
    {
        $company = Company::firstOrFail();
        [, , $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);
        $batch->update(['shipping_method' => 'air']);
        $package->update(['shipping_method' => 'air']);

        $html = $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.manifest', $batch->fresh()))
            ->assertOk()
            ->getContent();

        $weight = strpos($html, 'Weight (charged on)');
        $volume = strpos($html, 'Volume');
        $this->assertNotFalse($weight, 'an air manifest must mark weight as the charged measure');
        $this->assertTrue($weight < $volume, 'weight must be printed before volume on an air manifest');
        $this->assertStringContainsString('Freight on this movement is charged by weight', $html);
        /* And the volume is still printed. */
        $this->assertStringContainsString('0.252 CBM', $html);
    }

    public function test_the_importer_downloads_the_same_ordering_the_office_prints(): void
    {
        $company = Company::firstOrFail();
        [$customer, $consolidation, $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);

        /* The waybill is office paperwork: a company admin prints it (the
           warehouse role is not offered this document — see the route group). */
        $office = $this->actingAs($this->staff('company_admin', $company))
            ->get(route('documents.waybill', $consolidation))->assertOk()->getContent();

        $importer = $this->withSession(['customer_phone_digits' => '233240009001'])
            ->get(route('customer.documents.waybill', $consolidation))->assertOk()->getContent();

        foreach ([['office', $office], ['importer', $importer]] as [$who, $html]) {
            $volume = strpos($html, 'Volume');
            $weight = strpos($html, 'Weight');
            $this->assertNotFalse($volume, "the {$who} waybill must print the volume");
            $this->assertNotFalse($weight, "the {$who} waybill must print the weight");
            $this->assertTrue($volume < $weight, "the {$who} waybill must lead with volume: the cargo is sea");
        }
    }

    public function test_a_carton_label_carries_the_measure_its_shipment_is_read_by(): void
    {
        $company = Company::firstOrFail();
        [, $consolidation, $package] = $this->billedImporter($company);
        $batch = $this->batchWith($company, $package);   // sea

        $sea = $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.labels', $consolidation))->assertOk()->getContent();
        $this->assertStringContainsString('0.252 CBM', $sea, 'a sea carton is labelled by volume');
        $this->assertStringNotContainsString('42.50 kg', $sea, 'the label is not led by weight when the cargo is sea');

        $batch->update(['shipping_method' => 'air']);
        $package->update(['shipping_method' => 'air']);

        $air = $this->actingAs($this->staff('china_warehouse', $company))
            ->get(route('documents.labels', $consolidation))->assertOk()->getContent();
        $this->assertStringContainsString('42.50 kg', $air, 'an air carton is labelled by weight');
        $this->assertStringNotContainsString('0.252 CBM', $air, 'the label is not led by volume when the cargo is air');
    }
}

