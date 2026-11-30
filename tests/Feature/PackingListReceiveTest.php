<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\LoadingSchedule;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The packing-list workflow.
 *
 * An importer registers tracking numbers in advance. When the day's cargo
 * lands, warehouse staff paste the whole list at once; every registered
 * package flips to received and each importer gets one consolidated message.
 * Only tracking numbers are required at that moment — weight, dimensions and
 * condition are added to each package afterwards.
 */
class PackingListReceiveTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $china;

    protected User $ghana;

    protected Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $this->warehouse = Warehouse::where('code', 'CAN-01')->firstOrFail();

        $company = $this->admin->company;

        $this->china = User::create([
            'company_id' => $company->id, 'name' => 'China Desk', 'email' => 'china@techengysolutions.com',
            'phone' => '+86 20 0000 0000', 'role' => 'china_warehouse', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->ghana = User::create([
            'company_id' => $company->id, 'name' => 'Ghana Desk', 'email' => 'ghana@techengysolutions.com',
            'phone' => '+233 30 0000 0000', 'role' => 'ghana_operations', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    /** Register an expected package the way an importer would. */
    private function expectPackage(Customer $customer, string $tracking, string $method = 'air'): Package
    {
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);

        $this->withSession(['customer_phone_digits' => $phone])
            ->post(route('customer.packages.store'), [
                'customer_id' => $customer->id,
                'courier_tracking_number' => $tracking,
                'shipping_method' => $method,
                'description' => 'Goods for '.$customer->name,
                'expected_quantity' => 1,
            ])->assertRedirect();

        return Package::where('courier_tracking_number', $tracking)->firstOrFail();
    }

    private function pasteList(User $user, array $trackings, ?int $warehouseId = null)
    {
        return $this->actingAs($user)->post(route('receive.bulk'), [
            'warehouse_id' => $warehouseId ?? $this->warehouse->id,
            'tracking_numbers' => implode("\n", $trackings),
        ]);
    }

    /**
     * A photographed packing list, posted the way the desk's form posts it: the
     * list itself, plus what the page said about each line.
     */
    private function pasteFromPage(User $user, array $trackings, array $pageRows, ?int $warehouseId = null)
    {
        return $this->actingAs($user)->post(route('receive.bulk'), [
            'warehouse_id' => $warehouseId ?? $this->warehouse->id,
            'tracking_numbers' => implode("\n", $trackings),
            'page_rows' => json_encode($pageRows),
        ]);
    }

    /* ── The photographed page's own columns ────────────────────────── */

    /**
     * The owner, 29 September 2026: "take a photo of a packing list and then use
     * the ai to analyze … give me a proper rendering of the packing list."
     *
     * A rendering the desk must re-type is a picture, not a rendering. The goods,
     * the carton count and the weight the page states are carried into the
     * records — the count decides the package's volume and the weight decides its
     * air rate, so a page read and then dropped would quietly misprice the cargo.
     */
    public function test_a_photographed_pages_own_columns_land_on_the_package(): void
    {
        $this->pasteFromPage($this->china, ['PL-9001 JT-IMPORTER'], [
            ['tracking' => 'PL-9001', 'mark' => 'JT-IMPORTER', 'description' => 'Shoes, 2 cartons', 'cartons' => 2, 'weight_kg' => 18.5],
        ])->assertRedirect(route('receive.index'));

        $package = Package::where('courier_tracking_number', 'PL-9001')->firstOrFail();

        $this->assertSame('Shoes, 2 cartons', $package->description);
        $this->assertSame(2, (int) $package->received_quantity);
        $this->assertSame('cartons', $package->quantity_unit);
        $this->assertSame(18.5, (float) $package->actual_weight);
        $this->assertSame('received_verified_china', $package->current_status);
    }

    /** A pasted list sends nothing here, and must behave exactly as it did. */
    public function test_a_pasted_list_still_records_its_own_defaults(): void
    {
        $this->pasteList($this->china, ['PL-9100'])->assertRedirect(route('receive.index'));

        $package = Package::where('courier_tracking_number', 'PL-9100')->firstOrFail();

        $this->assertSame('Unregistered cargo', $package->description);
        /* Nothing claims a count it does not have: the carton count is recorded
           when the cargo is measured, not invented from a paste. */
        $this->assertNull($package->received_quantity);
        $this->assertNull($package->actual_weight);
    }

    /** A figure no page could hold is a mistake, not a reading. */
    public function test_a_nonsense_figure_from_a_page_is_dropped_not_filed(): void
    {
        $this->pasteFromPage($this->china, ['PL-9200'], [
            ['tracking' => 'PL-9200', 'mark' => null, 'description' => 'Gloves', 'cartons' => 99999, 'weight_kg' => 0],
        ])->assertRedirect(route('receive.index'));

        $package = Package::where('courier_tracking_number', 'PL-9200')->firstOrFail();

        $this->assertSame('Gloves', $package->description, 'the goods it could read are still worth keeping');
        $this->assertNull($package->received_quantity, '9,999 cartons is not a reading — it is dropped');
        $this->assertNull($package->actual_weight, 'a weight of zero is a blank, not a weight');
        $this->assertSame('received_verified_china', $package->current_status, 'the number is still received');
    }

    /** A description longer than the record holds is trimmed, never refused. */
    public function test_a_long_line_of_goods_is_trimmed_to_what_the_record_holds(): void
    {
        $this->pasteFromPage($this->china, ['PL-9201'], [
            ['tracking' => 'PL-9201', 'mark' => null, 'description' => str_repeat('Shoes ', 80), 'cartons' => 0, 'weight_kg' => 0],
        ])->assertRedirect(route('receive.index'));

        $package = Package::where('courier_tracking_number', 'PL-9201')->firstOrFail();

        $this->assertSame(255, mb_strlen($package->description));
        $this->assertStringStartsWith('Shoes Shoes', $package->description);
    }

    /** What a person recorded is never overwritten by a reading of the paper. */
    public function test_a_page_fills_only_what_the_record_is_missing(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-9300');

        /* The desk recorded the weight and the goods by hand earlier. */
        $package->update(['description' => 'Gloves — counted at the dock', 'actual_weight' => 42.5]);

        $this->pasteFromPage($this->china, ['PL-9300'], [
            ['tracking' => 'PL-9300', 'mark' => null, 'description' => 'Gloves (page)', 'cartons' => 3, 'weight_kg' => 12],
        ])->assertRedirect(route('receive.index'));

        $fresh = $package->fresh();

        $this->assertSame('Gloves — counted at the dock', $fresh->description, 'the desk\'s own words stay');
        $this->assertSame(42.5, (float) $fresh->actual_weight, 'the desk\'s own weight stays');
        $this->assertSame('received_verified_china', $fresh->current_status);
    }

    /** The other half of that rule: a record with nothing on it is filled. */
    public function test_a_page_fills_a_blank_description_and_weight(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-9400');
        $package->update(['description' => null, 'actual_weight' => null]);

        $this->pasteFromPage($this->china, ['PL-9400'], [
            ['tracking' => 'PL-9400', 'mark' => null, 'description' => 'Phone cases', 'cartons' => 0, 'weight_kg' => 3.2],
        ])->assertRedirect(route('receive.index'));

        $fresh = $package->fresh();

        $this->assertSame('Phone cases', $fresh->description);
        $this->assertSame(3.2, (float) $fresh->actual_weight);
    }

    /** The columns are keyed by the number, so a page for another number adds nothing. */
    public function test_a_pages_columns_never_leak_onto_another_number(): void
    {
        $this->pasteFromPage($this->china, ['PL-9500'], [
            ['tracking' => 'PL-9500', 'mark' => null, 'description' => null, 'cartons' => 0, 'weight_kg' => 0],
            ['tracking' => 'PL-9501', 'mark' => null, 'description' => 'Belongs to another line', 'cartons' => 5, 'weight_kg' => 20],
        ])->assertRedirect(route('receive.index'));

        $package = Package::where('courier_tracking_number', 'PL-9500')->firstOrFail();

        $this->assertSame('Unregistered cargo', $package->description, 'a line the page said nothing about keeps the house default');
        $this->assertNull($package->received_quantity);
        $this->assertNull($package->actual_weight);
        $this->assertSame(0, Package::where('courier_tracking_number', 'PL-9501')->count(),
            'a page column is not a package: only the list decides what is received');
    }

    /* ── The core flow ──────────────────────────────────────────────── */

    public function test_pasting_a_packing_list_marks_every_registered_package_received(): void
    {
        $customers = Customer::limit(2)->get();
        $this->expectPackage($customers[0], 'PL-0001');
        $this->expectPackage($customers[1], 'PL-0002');

        $this->pasteList($this->china, ['PL-0001', 'PL-0002'])->assertRedirect(route('receive.index'));

        foreach (['PL-0001', 'PL-0002'] as $tracking) {
            $package = Package::where('courier_tracking_number', $tracking)->firstOrFail();
            $this->assertSame('received_verified_china', $package->current_status, $tracking.' was not received');
            $this->assertNotNull($package->received_at);
            $this->assertSame($this->china->id, $package->received_by);
            $this->assertSame($this->warehouse->id, $package->warehouse_id);
        }
    }

    public function test_only_tracking_numbers_are_required(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-NO-DETAILS');

        $this->pasteList($this->china, ['PL-NO-DETAILS'])->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertNull($package->actual_weight, 'weight must stay empty until staff record it');
        $this->assertSame('unverified', $package->condition);
    }

    public function test_each_importer_gets_one_consolidated_message_listing_their_own_numbers(): void
    {
        $customers = Customer::limit(2)->get();
        // Three packages for the first importer, one for the second.
        $this->expectPackage($customers[0], 'PL-A1');
        $this->expectPackage($customers[0], 'PL-A2');
        $this->expectPackage($customers[0], 'PL-A3');
        $this->expectPackage($customers[1], 'PL-B1');

        Notification::query()->delete();
        $this->pasteList($this->china, ['PL-A1', 'PL-A2', 'PL-A3', 'PL-B1']);

        // Some seeded customers accept both WhatsApp and email, so count per
        // channel: the rule is one message per channel, not one per package.
        $first = Notification::where('customer_id', $customers[0]->id)
            ->where('event_type', 'warehouse_receipt')->where('channel', 'whatsapp')->get();
        $second = Notification::where('customer_id', $customers[1]->id)
            ->where('event_type', 'warehouse_receipt')->where('channel', 'whatsapp')->get();

        $this->assertCount(1, $first, 'an importer with three packages must get ONE message, not three');
        $this->assertCount(1, $second);

        $message = $first->first()->rendered_message;
        $this->assertStringContainsString('PL-A1', $message);
        $this->assertStringContainsString('PL-A2', $message);
        $this->assertStringContainsString('PL-A3', $message);
        $this->assertStringNotContainsString('PL-B1', $message, 'one importer must never see another importer\'s tracking numbers');
    }

    public function test_details_can_be_added_to_a_package_after_bulk_receipt(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-LATER');
        $this->pasteList($this->china, ['PL-LATER']);

        $this->actingAs($this->china)->put(route('packages.update', $package), [
            'actual_weight' => '12.5',
            'length_cm' => '40',
            'width_cm' => '30',
            'height_cm' => '25',
            'condition' => 'good',
            'warehouse_location' => 'A-07',
            'received_quantity' => 1,
        ])->assertRedirect(route('packages.show', $package));

        $package->refresh();
        $this->assertSame('12.50', $package->actual_weight);
        $this->assertSame('good', $package->condition);
        $this->assertSame('A-07', $package->warehouse_location);
        $this->assertSame('received_verified_china', $package->current_status, 'editing details must not change the status');

        $this->assertDatabaseHas('status_histories', [
            'package_id' => $package->id,
            'note' => 'Package details updated',
        ]);
    }

    /* ── Things that must not go wrong ──────────────────────────────── */

    public function test_unregistered_numbers_are_reported_back_not_silently_dropped(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'PL-KNOWN');

        $this->pasteList($this->china, ['PL-KNOWN', 'PL-MYSTERY-1', 'PL-MYSTERY-2'])
            ->assertSessionHas('bulk_result', function ($result) {
                // 1 pre-alert received + 2 unmatched (recorded received, awaiting
                // match) = 3 packages taken in this run. total_received (T-01)
                // must equal the rows actually persisted, not just the pre-alerts.
                return $result['received'] === 1
                    && $result['total_received'] === 3
                    && array_column($result['unmatched'], 'tracking') === ['PL-MYSTERY-1', 'PL-MYSTERY-2'];
            });

        // They are now recorded as received, unassigned, so staff can match them.
        $mystery = Package::where('courier_tracking_number', 'PL-MYSTERY-1')->first();
        $this->assertNotNull($mystery, 'an unregistered number must still be recorded');
        $this->assertNull($mystery->customer_id);
        $this->assertSame('received_verified_china', $mystery->current_status);
    }

    public function test_receiving_the_same_list_twice_does_not_duplicate_messages(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'PL-TWICE');

        $this->pasteList($this->china, ['PL-TWICE']);
        $afterFirst = Notification::where('event_type', 'warehouse_receipt')->count();

        $this->pasteList($this->china, ['PL-TWICE'])
            ->assertSessionHas('bulk_result', fn ($result) => $result['received'] === 0);

        $this->assertSame($afterFirst, Notification::where('event_type', 'warehouse_receipt')->count(),
            'a second paste of the same list must not send again');
    }

    public function test_bulk_receipt_never_touches_another_companys_packages(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-CROSS');

        $other = Company::create(['name' => 'Rival Cargo', 'slug' => 'rival-cargo', 'status' => 'active']);
        $otherWarehouse = Warehouse::create([
            'company_id' => $other->id, 'name' => 'Rival Warehouse', 'code' => 'RIV-01',
            'country_code' => 'CN', 'city' => 'Yiwu', 'timezone' => 'Asia/Shanghai',
        ]);
        $otherAdmin = User::create([
            'company_id' => $other->id, 'name' => 'Rival Admin', 'email' => 'rival@example.com',
            'phone' => '+233 20 111 1111', 'role' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        // A legitimate admin of another company, using their own warehouse.
        // Isolation means this simply does not match anything of theirs.
        $originalId = $package->id;

        $this->pasteList($otherAdmin, ['PL-CROSS'], $otherWarehouse->id)
            ->assertSessionHas('bulk_result', fn ($result) => $result['received'] === 0
                && array_column($result['unmatched'], 'tracking') === ['PL-CROSS']);

        $this->assertSame('package_expected', Package::withoutGlobalScopes()->find($originalId)->current_status,
            'another company must not be able to receive this package');
        $this->assertSame(0, Notification::where('event_type', 'warehouse_receipt')
            ->where('rendered_message', 'like', '%PL-CROSS%')->count(),
            'another company must not trigger a message to this importer');
    }

    public function test_ghana_operations_staff_cannot_use_the_china_receiving_desk(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'PL-GHANA');

        $this->pasteList($this->ghana, ['PL-GHANA'])->assertForbidden();

        $this->assertSame('package_expected', Package::where('courier_tracking_number', 'PL-GHANA')->firstOrFail()->current_status);
    }

    public function test_an_empty_or_garbage_paste_changes_nothing(): void
    {
        $before = Package::where('current_status', 'received_verified_china')->count();

        $this->pasteList($this->china, ['   ', "\n", ',,,'])
            ->assertSessionHasErrors('tracking_numbers')
            ->assertSessionMissing('bulk_result');

        $this->assertSame($before, Package::where('current_status', 'received_verified_china')->count(),
            'a garbage paste must not receive anything');
    }

    public function test_single_column_separators_still_work_without_marks(): void
    {
        $customers = Customer::limit(2)->get();
        $this->expectPackage($customers[0], 'PL-SEP-1');
        $this->expectPackage($customers[1], 'PL-SEP-2');

        // One tracking number per line — single column, no marks.
        $this->actingAs($this->china)->post(route('receive.bulk'), [
            'warehouse_id' => $this->warehouse->id,
            'tracking_numbers' => "PL-SEP-1\nPL-SEP-2",
        ])->assertSessionHas('bulk_result', fn ($result) => $result['received'] === 2);

        foreach (['PL-SEP-1', 'PL-SEP-2'] as $tracking) {
            $this->assertSame('received_verified_china', Package::where('courier_tracking_number', $tracking)->firstOrFail()->current_status);
        }
    }

    /* ── The preview reads by rule first, and says what it could not read ── */

    public function test_the_preview_reads_a_supplier_paste_by_rule_and_never_invents_a_row(): void
    {
        $paste = "SF1234567890123 GT(JOSHUA-TESHIE-005)\n"
            ."圆通 7390123456789012 张伟\n"
            ."2026-08-22 10:23 45×40×33 12.5kg\n"
            ."菜鸟 6212345678901234567 李娜\n";

        $response = $this->actingAs($this->china)
            ->post(route('receive.ai-parse'), ['tracking_numbers' => $paste])
            ->assertOk();

        $rows = $response->json('rows');

        // Two numbers are printed on the paste and two rows come back — no more.
        $this->assertSame(
            ['SF1234567890123', '7390123456789012'],
            array_values(array_filter(array_column($rows, 'tracking'))),
            'the preview must return the numbers it read and no others'
        );

        // The date/size line is not a package and must not become one.
        foreach ($rows as $row) {
            if (($row['tracking'] ?? '') !== '') {
                continue;
            }
            $this->assertTrue($row['needs_model'], 'a numberless row must be flagged for a look');
        }
        $this->assertSame('GT(JOSHUA-TESHIE-005)', $rows[0]['mark'], 'the mark keeps its brackets');

        // The nineteen-digit line could not be read. It is handed over by name
        // rather than dropped, and it is not in the rows as a blank tracking.
        $this->assertContains('菜鸟 6212345678901234567 李娜', $response->json('unread_lines'));
        $this->assertSame(0, $response->json('summary.needs_review'), 'nothing was read with low confidence');
    }

    public function test_the_preview_marks_a_row_it_is_unsure_of_instead_of_filling_it_in(): void
    {
        // A number whose shape nobody knows: the model may recover it, and if it
        // cannot, the row goes to the desk flagged rather than guessed at.
        $response = $this->actingAs($this->china)
            ->post(route('receive.ai-parse'), ['tracking_numbers' => "参考 998877665544332211 王芳\n"])
            ->assertOk();

        $this->assertContains('参考 998877665544332211 王芳', $response->json('unread_lines'));
        foreach ($response->json('rows') as $row) {
            $this->assertNotSame('', $row['tracking'], 'a row with nothing in it is not a row');
        }
    }

    /* ── Attaching cargo to a shipment ─────────────────────────────── */

    public function test_staff_attach_received_cargo_to_a_shipment_in_one_action(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'ATT-001');
        $this->expectPackage($customer, 'ATT-002');
        $this->pasteList($this->china, ['ATT-001', 'ATT-002']);

        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-ATT-01', 'shipping_method' => 'air',
            'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => 'open_for_assignment',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->post(route('batches.attach', $batch))->assertRedirect();

        foreach (['ATT-001', 'ATT-002'] as $tracking) {
            $this->assertSame($batch->id, Package::where('courier_tracking_number', $tracking)->firstOrFail()->shipment_batch_id,
                $tracking.' must land on the shipment');
        }
    }

    public function test_attach_only_takes_received_unassigned_packages_of_the_same_method(): void
    {
        // A fresh company has no seeded cargo, so the guarantees are tested
        // in isolation.
        $company = Company::create(['name' => 'Clean Cargo', 'slug' => 'clean-cargo', 'status' => 'active']);
        $cleanAdmin = User::create([
            'company_id' => $company->id, 'name' => 'Clean Admin', 'email' => 'clean@example.com',
            'phone' => '+233 20 222 2222', 'role' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
        $customer = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'CC-0001', 'name' => 'Test Importer',
            'phone' => '+233 24 111 2222', 'whatsapp_number' => '+233 24 111 2222',
            'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $cleanPhone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);
        $expect = fn (string $tracking, string $method) => $this->withSession(['customer_phone_digits' => $cleanPhone])
            ->post(route('customer.packages.store'), [
                'customer_id' => $customer->id, 'courier_tracking_number' => $tracking,
                'shipping_method' => $method, 'description' => 'Goods', 'expected_quantity' => 1,
            ]);
        $expect('CLEAN-SEA-1', 'sea');
        $expect('CLEAN-AIR-WAIT', 'air');

        $batch = ShipmentBatch::create([
            'company_id' => $company->id, 'reference' => 'AIR-CLEAN', 'shipping_method' => 'air',
            'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => 'open_for_assignment',
            'created_by' => $cleanAdmin->id,
        ]);

        // Nothing received yet in this company: attaching must refuse.
        $this->actingAs($cleanAdmin)->post(route('batches.attach', $batch))->assertStatus(422);

        // Receive both by packing list.
        $this->actingAs($cleanAdmin)->post(route('receive.bulk'), [
            'warehouse_id' => Warehouse::create(['company_id' => $company->id, 'name' => 'Clean WH', 'code' => 'CL-01', 'country_code' => 'CN', 'city' => 'Guangzhou', 'timezone' => 'Asia/Shanghai'])->id,
            'tracking_numbers' => "CLEAN-SEA-1\nCLEAN-AIR-WAIT",
        ]);

        $this->actingAs($cleanAdmin)->post(route('batches.attach', $batch))->assertRedirect();

        $this->assertSame($batch->id, Package::where('courier_tracking_number', 'CLEAN-AIR-WAIT')->firstOrFail()->shipment_batch_id,
            'the received air package must join the air shipment');
        $this->assertNull(Package::where('courier_tracking_number', 'CLEAN-SEA-1')->firstOrFail()->shipment_batch_id,
            'sea cargo must not be loaded onto an air shipment');
    }

    /* ── The Ghana handover ─────────────────────────────────────────── */

    public function test_releasing_a_shipment_marks_packages_ready_for_collection(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-READY');
        $this->pasteList($this->china, ['PL-READY']);

        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-TEST-01', 'shipping_method' => 'air',
            'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => 'open_for_assignment',
            'created_by' => $this->admin->id,
        ]);
        $package->update(['shipment_batch_id' => $batch->id]);

        // Walk the shipment to "released" the way Ghana operations would.
        foreach (['scheduled', 'loading', 'loaded', 'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'released'] as $ignored) {
            $this->actingAs($this->admin)->post(route('batches.advance', $batch))->assertRedirect();
            $batch->refresh();
        }

        $this->assertSame('released', $batch->status);
        $this->assertSame('ready_for_collection', $package->refresh()->current_status,
            'the importer must be able to reach a ready-for-collection state');
    }

    public function test_the_collection_message_tells_the_customer_their_goods_are_ready(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'PL-COLLECT');
        $this->pasteList($this->china, ['PL-COLLECT']);

        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-TEST-02', 'shipping_method' => 'air',
            'origin' => 'Guangzhou, China', 'destination' => 'Accra, Ghana', 'status' => 'customs_clearance',
            'created_by' => $this->admin->id,
        ]);
        $package->update(['shipment_batch_id' => $batch->id]);

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('batches.advance', $batch));

        $message = Notification::where('customer_id', $customer->id)->latest('id')->firstOrFail()->rendered_message;
        $this->assertStringContainsString('READY FOR COLLECTION', $message);
        $this->assertStringContainsString('PL-COLLECT', $message);
        $this->assertStringNotContainsString('is now released', $message, 'customers must not be sent raw internal stage names');
    }

    /* ── Unregistered cargo is still received, then matched ────────── */

    public function test_bulk_records_unregistered_cargo_as_received_but_unassigned(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'REG-0001');

        $this->pasteList($this->china, ['REG-0001', 'MYSTERY-999'])
            ->assertSessionHas('bulk_result', function ($result) {
                return $result['received'] === 1
                    && count($result['unmatched']) === 1
                    && $result['unmatched'][0]['tracking'] === 'MYSTERY-999';
            });

        $mystery = Package::where('courier_tracking_number', 'MYSTERY-999')->firstOrFail();
        $this->assertSame('received_verified_china', $mystery->current_status, 'unregistered cargo must still be recorded as received');
        $this->assertNull($mystery->customer_id, 'it has no importer until matched');
        $this->assertNotNull($mystery->received_at);
    }

    public function test_staff_match_an_unregistered_package_to_its_importer_and_the_importer_is_notified(): void
    {
        $customer = Customer::firstOrFail();

        // Received via bulk with no registration.
        $this->pasteList($this->china, ['MARK-555']);
        $package = Package::where('courier_tracking_number', 'MARK-555')->firstOrFail();
        $this->assertNull($package->customer_id);

        Notification::query()->delete();

        $this->actingAs($this->china)->post(route('packages.assign', $package), [
            'customer_id' => $customer->id,
            'shipping_mark' => $customer->customer_code,
        ])->assertRedirect(route('packages.show', $package));

        $package->refresh();
        $this->assertSame($customer->id, $package->customer_id);
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertSame($customer->customer_code, $package->shipping_mark);

        $this->assertSame(1, Notification::where('customer_id', $customer->id)
            ->where('event_type', 'warehouse_receipt')->where('channel', 'whatsapp')->count(),
            'the newly matched importer must be told their cargo was received');
    }

    public function test_a_company_cannot_match_a_package_to_another_companys_importer(): void
    {
        $other = Company::create(['name' => 'Rival Cargo', 'slug' => 'rival-3', 'status' => 'active']);
        $rivalCustomer = Customer::create([
            'company_id' => $other->id, 'customer_code' => 'R-0001', 'name' => 'Rival Importer',
            'phone' => '+233 24 333 4444', 'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);

        $this->pasteList($this->china, ['CROSS-777']);
        $package = Package::where('courier_tracking_number', 'CROSS-777')->firstOrFail();

        $this->actingAs($this->china)->post(route('packages.assign', $package), ['customer_id' => $rivalCustomer->id])
            ->assertSessionHasErrors('customer_id'); // the rival's customer is invisible to this company

        $this->assertNull($package->refresh()->customer_id);
    }

    public function test_two_column_paste_assigns_unregistered_cargo_by_shipping_mark(): void
    {
        $company = Company::create(['name' => 'Mark Cargo', 'slug' => 'mark-cargo', 'status' => 'active']);
        $admin = User::create([
            'company_id' => $company->id, 'name' => 'Mark Admin', 'email' => 'mark@example.com',
            'phone' => '+233 20 444 5555', 'role' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
        $known = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-0042', 'name' => 'Ama Boateng',
            'phone' => '+233 24 555 6666', 'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        Warehouse::create(['company_id' => $company->id, 'name' => 'Mark WH', 'code' => 'MK-01', 'country_code' => 'CN', 'city' => 'Guangzhou', 'timezone' => 'Asia/Shanghai']);
        $wh = $company->warehouses()->first();

        Notification::query()->delete();

        $this->actingAs($admin)->post(route('receive.bulk'), [
            'warehouse_id' => $wh->id,
            'tracking_numbers' => "TRK-1\tC-0042\nTRK-2\tC-9999\nTRK-3",
        ])->assertSessionHas('bulk_result', function ($r) {
            return count($r['assigned']) === 1
                && $r['assigned'][0]['tracking'] === 'TRK-1'
                && $r['assigned'][0]['customer'] === 'Ama Boateng'
                && count($r['unmatched']) === 2;
        });

        $one = Package::where('courier_tracking_number', 'TRK-1')->firstOrFail();
        $this->assertSame($known->id, $one->customer_id, 'a matching mark must assign the package to its importer');
        $this->assertSame('received_verified_china', $one->current_status);

        $two = Package::where('courier_tracking_number', 'TRK-2')->firstOrFail();
        $this->assertNull($two->customer_id, 'an unmatched mark stays unassigned');
        $this->assertSame('C-9999', $two->shipping_mark, 'the mark is kept for later manual matching');

        // One notification, on the channel the platform really uses for an
        // importer with no stated preference: the configured default (sms, per
        // the SMS-first policy of 4 Sep 2026 — this line used to expect
        // 'whatsapp', which the fallback had already replaced).
        $receipts = Notification::where('customer_id', $known->id)->where('event_type', 'warehouse_receipt')->get();
        $this->assertCount(1, $receipts, 'the matched importer is notified once');
        $this->assertSame(
            config('services.notifications.default_channels')[0],
            $receipts->first()->channel,
            'no channel preference means the configured default channel',
        );
    }

    public function test_registered_importer_wins_over_a_pasted_mark(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'REG-MARK');

        // Paste with a mark that does NOT belong to the registered importer.
        $this->pasteList($this->china, ["REG-MARK\tSOMEONE-ELSE"]);

        $package = Package::where('courier_tracking_number', 'REG-MARK')->firstOrFail();
        $this->assertSame($customer->id, $package->customer_id, 'the registered importer keeps the package');
        $this->assertNotSame('SOMEONE-ELSE', $package->customer?->customer_code);
        $this->assertSame('received_verified_china', $package->current_status);
    }

    /** Lost & Found: unmatched cartons, however they arrived. */
    private function lostAndFoundCount(): int
    {
        return Package::where('company_id', $this->admin->company_id)
            ->whereNull('customer_id')
            ->whereIn('current_status', ['received_verified_china', 'unidentified_package'])
            ->count();
    }

    public function test_unmatched_package_logged_with_wet_condition_lands_in_lost_and_found(): void
    {
        $warehouse = \App\Models\Warehouse::where('company_id', $this->admin->company_id)->firstOrFail();

        $this->actingAs($this->admin)->post(route('receive.unidentified'), [
            'courier_tracking_number' => 'LF-TEST-WET-1',
            'warehouse_id' => $warehouse->id,
            'actual_weight' => 1.2,
            'warehouse_location' => 'LF-SHELF-1',
            'shipping_mark' => 'LFTEST',
            'condition' => 'wet',
        ])->assertRedirect();

        $package = Package::where('courier_tracking_number', 'LF-TEST-WET-1')->firstOrFail();
        $this->assertSame('unidentified_package', $package->current_status);
        $this->assertNull($package->customer_id);
        $this->assertSame('wet', $package->condition);

        $this->actingAs($this->admin)->get(route('receive.index'))
            ->assertInertia(fn ($page) => $page->has('awaitingOwner', $this->lostAndFoundCount()));
    }

    public function test_unregistered_no_mark_package_is_received_and_flagged_for_staff(): void
    {
        $this->pasteList($this->china, ['NO-MARK-1']);

        $package = Package::where('courier_tracking_number', 'NO-MARK-1')->firstOrFail();
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertNull($package->customer_id);

        // Staff see it on the receiving desk and in the awaiting-owner filter.
        $this->actingAs($this->admin)->get(route('receive.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('awaitingOwner', $this->lostAndFoundCount()));

        $this->actingAs($this->admin)->get(route('packages.index', ['awaiting_owner' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('packages.data', $this->lostAndFoundCount())
                ->where('packages.data.0.courier_tracking_number', 'NO-MARK-1'));
    }

    public function test_space_separated_track_and_mark_also_assigns(): void
    {
        $company = Company::create(['name' => 'Space Cargo', 'slug' => 'space-cargo', 'status' => 'active']);
        $admin = User::create([
            'company_id' => $company->id, 'name' => 'Space Admin', 'email' => 'space@example.com',
            'phone' => '+233 20 777 8888', 'role' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);
        $known = Customer::create([
            'company_id' => $company->id, 'customer_code' => 'C-0007', 'name' => 'Kofi Mensah',
            'phone' => '+233 24 888 9999', 'communication_consent' => true, 'consent_recorded_at' => now(), 'is_active' => true,
        ]);
        $wh = Warehouse::create(['company_id' => $company->id, 'name' => 'Space WH', 'code' => 'SP-01', 'country_code' => 'CN', 'city' => 'Guangzhou', 'timezone' => 'Asia/Shanghai']);

        // Space between tracking and a matching mark (a copy that lost its tab).
        $this->actingAs($admin)->post(route('receive.bulk'), [
            'warehouse_id' => $wh->id,
            'tracking_numbers' => 'SPACE-1 C-0007',
        ]);

        $package = Package::where('courier_tracking_number', 'SPACE-1')->firstOrFail();
        $this->assertSame($known->id, $package->customer_id, 'a space-separated matching mark must assign the package');
    }

    public function test_two_token_line_records_an_unknown_mark_and_flags_it(): void
    {
        $this->pasteList($this->china, ['UNK-1 ZZ-42']);

        $package = Package::where('courier_tracking_number', 'UNK-1')->firstOrFail();
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertNull($package->customer_id, 'the mark is not a registered customer');
        $this->assertSame('ZZ-42', $package->shipping_mark, 'the unknown mark is kept to represent the person');
    }

    public function test_a_mark_with_spaces_is_kept_whole(): void
    {
        $this->pasteList($this->china, ['HFUTHVHFY ama accra']);

        $package = Package::where('courier_tracking_number', 'HFUTHVHFY')->firstOrFail();
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertNull($package->customer_id);
        $this->assertSame('ama accra', $package->shipping_mark, 'the full mark after the tracking number is kept');
    }

    public function test_repasting_backfills_the_mark_on_an_unowned_package(): void
    {
        // First paste has no usable mark column.
        $this->pasteList($this->china, ['BACKFILL-1']);
        $this->assertNull(Package::where('courier_tracking_number', 'BACKFILL-1')->firstOrFail()->shipping_mark);

        // Re-paste with the mark: it must be recorded on the existing package.
        $this->pasteList($this->china, ['BACKFILL-1 kwaku'])
            ->assertSessionHas('bulk_result', fn ($r) => count($r['marks_updated']) === 1
                && $r['marks_updated'][0]['mark'] === 'kwaku');

        $package = Package::where('courier_tracking_number', 'BACKFILL-1')->firstOrFail();
        $this->assertSame('kwaku', $package->shipping_mark);
        $this->assertNull($package->customer_id);
    }

    public function test_a_mark_matching_a_customer_name_assigns_them(): void
    {
        $customer = Customer::firstOrFail(); // e.g. "Adjoa Mensah"
        $name = $customer->name;

        $this->pasteList($this->china, ['NAME-MATCH-1 '.$name]);

        $package = Package::where('courier_tracking_number', 'NAME-MATCH-1')->firstOrFail();
        $this->assertSame($customer->id, $package->customer_id, 'a mark equal to a customer name must assign them');
    }

    public function test_a_batch_can_only_be_deleted_when_empty(): void
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-DEL-1', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'open_for_assignment', 'created_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)->delete(route('batches.destroy', $batch))->assertRedirect();
        $this->assertDatabaseMissing('shipment_batches', ['id' => $batch->id]);

        $full = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-DEL-2', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'open_for_assignment', 'created_by' => $this->admin->id,
        ]);
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'ONBATCH-1');
        Package::where('courier_tracking_number', 'ONBATCH-1')->update(['shipment_batch_id' => $full->id]);

        $this->actingAs($this->admin)->delete(route('batches.destroy', $full))->assertStatus(422);
        $this->assertDatabaseHas('shipment_batches', ['id' => $full->id]);
    }

    public function test_a_draft_schedule_can_be_deleted_but_not_a_loading_one(): void
    {
        $draft = LoadingSchedule::create([
            'company_id' => $this->admin->company_id, 'reference' => 'LOAD-DEL-1', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'draft',
            'cargo_cutoff_at' => now()->addDays(2), 'loading_at' => now()->addDays(3), 'created_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)->delete(route('schedules.destroy', $draft))->assertRedirect();
        $this->assertDatabaseMissing('loading_schedules', ['id' => $draft->id]);

        $loading = LoadingSchedule::create([
            'company_id' => $this->admin->company_id, 'reference' => 'LOAD-DEL-2', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'loading',
            'cargo_cutoff_at' => now()->addDays(2), 'loading_at' => now()->addDays(3), 'created_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)->delete(route('schedules.destroy', $loading))->assertStatus(422);
    }

    public function test_bulk_status_change_applies_only_to_selected_packages(): void
    {
        $customer = Customer::firstOrFail();
        $a = $this->expectPackage($customer, 'BULK-A');
        $b = $this->expectPackage($customer, 'BULK-B');
        $c = $this->expectPackage($customer, 'BULK-C');
        // receive them
        $this->pasteList($this->china, ['BULK-A', 'BULK-B', 'BULK-C']);

        Notification::query()->delete();

        // Move only A and B to loaded.
        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'ids' => [$a->id, $b->id], 'action' => 'status', 'status' => 'loaded_for_shipment',
        ])->assertRedirect();

        $this->assertSame('loaded_for_shipment', $a->refresh()->current_status);
        $this->assertSame('loaded_for_shipment', $b->refresh()->current_status);
        $this->assertSame('received_verified_china', $c->refresh()->current_status, 'unselected package untouched');

        $this->assertTrue(Notification::where('package_id', $a->id)->count() >= 1, 'selected packages queue a customer notification');
    }

    public function test_bulk_assign_adds_only_selected_to_a_batch(): void
    {
        $customer = Customer::firstOrFail();
        $a = $this->expectPackage($customer, 'BSEL-A');
        $b = $this->expectPackage($customer, 'BSEL-B');
        $this->pasteList($this->china, ['BSEL-A', 'BSEL-B']);

        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-BSEL', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'open_for_assignment', 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'ids' => [$a->id], 'action' => 'assign_batch', 'shipment_batch_id' => $batch->id,
        ])->assertRedirect();

        $this->assertSame($batch->id, $a->refresh()->shipment_batch_id);
        $this->assertNull($b->refresh()->shipment_batch_id);
    }

    public function test_a_shipment_can_be_created_directly_from_selected_received_packages(): void
    {
        $customer = Customer::firstOrFail();
        $a = $this->expectPackage($customer, 'FROMSEL-A');
        $b = $this->expectPackage($customer, 'FROMSEL-B');
        $this->pasteList($this->china, ['FROMSEL-A', 'FROMSEL-B']);

        $this->actingAs($this->admin)->post(route('batches.storeFrom'), [
            'ids' => [$a->id, $b->id],
            'reference' => 'AIR-FROMSEL', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra',
        ])->assertRedirect();

        $batch = ShipmentBatch::where('reference', 'AIR-FROMSEL')->firstOrFail();
        $this->assertSame($batch->id, $a->refresh()->shipment_batch_id);
        $this->assertSame($batch->id, $b->refresh()->shipment_batch_id);
        $this->assertSame(2, $batch->packages()->count());
    }

    public function test_new_shipment_from_selection_rejects_unreceived_or_method_mismatched_packages(): void
    {
        $customer = Customer::firstOrFail();
        $expected = $this->expectPackage($customer, 'FROMSEL-NOT-RECEIVED');

        $payload = [
            'ids' => [$expected->id],
            'reference' => 'AIR-FROMSEL-BAD',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
        ];

        $this->actingAs($this->admin)
            ->post(route('batches.storeFrom'), $payload)
            ->assertSessionHasErrors('ids');
        $this->assertDatabaseMissing('shipment_batches', ['reference' => 'AIR-FROMSEL-BAD']);

        $this->pasteList($this->china, ['FROMSEL-NOT-RECEIVED']);
        $payload['reference'] = 'SEA-FROMSEL-BAD';
        $payload['shipping_method'] = 'sea';

        $this->actingAs($this->admin)
            ->post(route('batches.storeFrom'), $payload)
            ->assertSessionHasErrors('shipping_method');
        $this->assertNull($expected->fresh()->shipment_batch_id);
    }

    public function test_bulk_batch_assignment_rejects_unreceived_reassigned_and_wrong_method_packages(): void
    {
        $customer = Customer::firstOrFail();
        $expected = $this->expectPackage($customer, 'BSEL-NOT-RECEIVED');
        $air = ShipmentBatch::create([
            'company_id' => $this->admin->company_id,
            'reference' => 'AIR-BSEL-GUARD',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
            'status' => 'open_for_assignment',
            'created_by' => $this->admin->id,
        ]);
        $sea = ShipmentBatch::create([
            'company_id' => $this->admin->company_id,
            'reference' => 'SEA-BSEL-GUARD',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen',
            'destination' => 'Tema',
            'status' => 'open_for_assignment',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'ids' => [$expected->id], 'action' => 'assign_batch', 'shipment_batch_id' => $air->id,
        ])->assertSessionHasErrors('ids');

        $this->pasteList($this->china, ['BSEL-NOT-RECEIVED']);
        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'ids' => [$expected->id], 'action' => 'assign_batch', 'shipment_batch_id' => $sea->id,
        ])->assertSessionHasErrors('shipment_batch_id');

        $expected->update(['shipment_batch_id' => $air->id]);
        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'ids' => [$expected->id], 'action' => 'assign_batch', 'shipment_batch_id' => $sea->id,
        ])->assertSessionHasErrors('ids');

        $this->assertSame($air->id, $expected->fresh()->shipment_batch_id);
    }

    public function test_china_staff_cannot_bulk_move_packages_into_ghana_stages(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'CHINA-GHANA-STAGE');
        $this->pasteList($this->china, ['CHINA-GHANA-STAGE']);

        $this->actingAs($this->china)->post(route('packages.bulk'), [
            'ids' => [$package->id], 'action' => 'status', 'status' => 'arrived_ghana',
        ])->assertForbidden();

        $this->assertSame('received_verified_china', $package->fresh()->current_status);
    }

    public function test_a_batch_can_be_set_to_an_exact_status(): void
    {
        $customer = Customer::firstOrFail();
        $pkg = $this->expectPackage($customer, 'EXACT-1');
        $this->pasteList($this->china, ['EXACT-1']);

        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-EXACT', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'open_for_assignment', 'created_by' => $this->admin->id,
        ]);
        $pkg->update(['shipment_batch_id' => $batch->id]);

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('batches.setStatus', $batch), ['status' => 'in_transit'])->assertRedirect();

        $this->assertSame('in_transit', $batch->refresh()->status);
        $this->assertSame('in_transit', $pkg->refresh()->current_status);
        $this->assertTrue(Notification::where('customer_id', $customer->id)->where('event_type', 'batch_status_update')->count() >= 1);
    }

    public function test_a_backward_shipment_correction_requires_and_records_a_reason(): void
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-CORRECT', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'arrived_ghana', 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->post(route('batches.setStatus', $batch), ['status' => 'in_transit'])
            ->assertSessionHasErrors('correction_reason');
        $this->assertSame('arrived_ghana', $batch->fresh()->status);

        $reason = 'Arrival was entered against the wrong flight manifest.';
        $this->actingAs($this->admin)
            ->post(route('batches.setStatus', $batch), ['status' => 'in_transit', 'correction_reason' => $reason])
            ->assertSessionHasNoErrors();

        $history = $batch->histories()->latest('created_at')->firstOrFail();
        $this->assertSame('in_transit', $batch->fresh()->status);
        $this->assertSame('backward_correction', $history->source);
        $this->assertSame($reason, $history->note);
        $this->assertSame($this->admin->id, $history->changed_by);
    }

    public function test_a_batch_rejects_duplicate_status_history_and_cannot_advance_past_closed(): void
    {
        $batch = ShipmentBatch::create([
            'company_id' => $this->admin->company_id, 'reference' => 'AIR-CLOSED', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra', 'status' => 'closed', 'created_by' => $this->admin->id,
        ]);

        $historyCount = $batch->histories()->count();
        $this->actingAs($this->admin)
            ->post(route('batches.setStatus', $batch), ['status' => 'closed'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->admin)
            ->post(route('batches.advance', $batch))
            ->assertStatus(422);

        $this->assertSame('closed', $batch->fresh()->status);
        $this->assertSame($historyCount, $batch->histories()->count());
    }

    public function test_bulk_all_matching_applies_to_every_package_in_the_filter(): void
    {
        // Unregistered cargo, so it is received with no owner.
        $this->pasteList($this->china, ['ALLM-1', 'ALLM-2']);

        $preCount = Package::where('company_id', $this->admin->company_id)->whereNull('customer_id')->where('current_status', 'received_verified_china')->count();
        $this->assertSame(2, $preCount, 'pre-condition: two received unassigned packages exist');

        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'all_matching' => true, 'f_awaiting' => 1, 'action' => 'status', 'status' => 'loaded_for_shipment',
        ])->assertRedirect();

        $this->assertSame('loaded_for_shipment', Package::where('courier_tracking_number', 'ALLM-1')->firstOrFail()->current_status);
        $this->assertSame('loaded_for_shipment', Package::where('courier_tracking_number', 'ALLM-2')->firstOrFail()->current_status);
    }

    public function test_bulk_assign_attaches_selected_unowned_packages_to_one_importer(): void
    {
        $customer = Customer::firstOrFail();
        $this->pasteList($this->china, ['MASS-1 kwaku', 'MASS-2 kwaku']);

        $ids = Package::whereIn('courier_tracking_number', ['MASS-1', 'MASS-2'])->pluck('id')->all();
        $this->assertSame(2, count($ids));

        Notification::query()->delete();
        $this->actingAs($this->admin)->post(route('packages.bulk'), [
            'ids' => $ids, 'action' => 'assign_customer', 'customer_id' => $customer->id,
        ])->assertRedirect();

        foreach (['MASS-1', 'MASS-2'] as $t) {
            $this->assertSame($customer->id, Package::where('courier_tracking_number', $t)->firstOrFail()->customer_id);
        }
        $this->assertTrue(Notification::where('customer_id', $customer->id)->where('event_type', 'warehouse_receipt')->count() >= 1);
    }

    public function test_packages_tabs_filter_by_status_and_awaiting_owner(): void
    {
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'TAB-1');           // package_expected
        $this->pasteList($this->china, ['TAB-2 kwaku']);    // received, unowned
        $companyId = $this->admin->company_id;

        // The "Awaiting owner" tab query.
        $awaiting = Package::where('company_id', $companyId)
            ->whereNull('customer_id')->where('current_status', 'received_verified_china')
            ->pluck('courier_tracking_number');
        $this->assertTrue($awaiting->contains('TAB-2'));
        $this->assertFalse($awaiting->contains('TAB-1'));

        // The "Package expected" tab query.
        $expected = Package::where('company_id', $companyId)
            ->where('current_status', 'package_expected')->pluck('courier_tracking_number');
        $this->assertTrue($expected->contains('TAB-1'));
        $this->assertFalse($expected->contains('TAB-2'));
    }

    /* ── A list written name-first (29 September 2026) ──────────────────────

       The owner's own list, pasted at the receiving desk: the importer first,
       the waybill second, because that is how the China warehouse writes a list
       down. Read first-token-first, every line filed a person's name as the
       tracking number and the real waybill as its mark — and the batch died
       halfway through on the duplicate, with the earlier rows already filed.

       These four tests are that day: the reading, the assignment, the two ways
       the same number can arrive twice, and one row the records refuse. */

    public function test_a_list_written_name_first_files_the_waybill_not_the_name(): void
    {
        $this->pasteList($this->china, ["Adams\tJT0017898832423", "joshua\tJT0017898738989"])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('bulk_result', fn ($r) => count($r['unmatched']) === 2);

        $companyId = $this->admin->company_id;

        $this->assertDatabaseHas('packages', [
            'company_id' => $companyId,
            'courier_tracking_number' => 'JT0017898832423',
            'shipping_mark' => 'Adams',
        ]);
        $this->assertDatabaseHas('packages', [
            'company_id' => $companyId,
            'courier_tracking_number' => 'JT0017898738989',
            'shipping_mark' => 'joshua',
        ]);
        $this->assertDatabaseMissing('packages', ['company_id' => $companyId, 'courier_tracking_number' => 'Adams']);
        $this->assertDatabaseMissing('packages', ['company_id' => $companyId, 'courier_tracking_number' => 'joshua']);
    }

    public function test_the_name_beside_the_waybill_still_assigns_the_package_to_that_importer(): void
    {
        $customer = Customer::firstOrFail();

        $this->pasteList($this->china, [$customer->name."\tJT0017899999999"]);

        $package = Package::where('courier_tracking_number', 'JT0017899999999')->firstOrFail();
        $this->assertSame($customer->id, $package->customer_id,
            'reordering the line must not cost the desk the assignment it was written to make');
        $this->assertSame($customer->name, $package->shipping_mark);
    }

    public function test_a_line_with_no_courier_number_is_still_read_first_token_first(): void
    {
        // The desk's own house numbers carry no courier shape and must keep
        // working exactly as they did before the reordering.
        $customer = Customer::firstOrFail();
        $this->expectPackage($customer, 'PL-0001');

        $this->pasteList($this->china, ['PL-0001', 'PL-NO-DETAILS'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('bulk_result', fn ($r) => $r['received'] === 1);

        $this->assertSame('received_verified_china',
            Package::where('courier_tracking_number', 'PL-0001')->firstOrFail()->current_status);
        $this->assertDatabaseHas('packages', [
            'company_id' => $this->admin->company_id,
            'courier_tracking_number' => 'PL-NO-DETAILS',
        ]);
    }

    public function test_the_same_number_twice_in_different_spellings_is_one_row_not_a_server_error(): void
    {
        /* The database's unique index is not case-sensitive; the paste's own
           dedupe was. So "joshua" and "Joshua" both survived the reading, and
           the second insert came back as a 500 — taking the rest of the batch
           with it. The reading now dedupes the way the database does. */
        $response = $this->pasteList($this->china, ['JT0017891111111', 'jt0017891111111']);

        $response->assertSessionHasNoErrors()
            ->assertSessionHas('bulk_result', fn ($r) => array_key_exists('duplicates', $r) && count($r['unmatched']) === 1);

        $this->assertSame(1, Package::whereRaw('UPPER(courier_tracking_number) = ?', ['JT0017891111111'])->count(),
            'one waybill number, however it is spelled, is one package');
    }

    public function test_a_number_already_on_file_in_another_spelling_is_already_received(): void
    {
        $customer = Customer::firstOrFail();
        $package = $this->expectPackage($customer, 'JT0017892222222');

        $this->pasteList($this->china, ['jt0017892222222'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('bulk_result', fn ($r) => $r['received'] === 1);

        $this->assertSame('received_verified_china', $package->fresh()->current_status);
        $this->assertSame(1, Package::whereRaw('UPPER(courier_tracking_number) = ?', ['JT0017892222222'])->count());
    }
}

