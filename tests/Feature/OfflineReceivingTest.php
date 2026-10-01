<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\OfflineReceive;
use App\Models\Package;
use App\Models\PackageAttachment;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Cartons a warehouse phone captured with no signal.
 *
 * The owner asked for this on 27 September and confirmed it in the Phase 4
 * plan: *"Capture cartons with no signal — mark read on the device, weight,
 * dimensions, condition, photo — and sync when the network returns, with a
 * visible queue on the screen and a per-carton state."* Two rules from the same
 * conversation carry into the server side and are what most of these tests are
 * about:
 *
 *   1. **A re-sent capture is never applied twice.** The phone gives every
 *      capture its own identifier before it ever reaches a network; a dropped
 *      connection that re-sends the batch must not receive a carton twice or
 *      text the importer twice.
 *   2. **Nothing is merged silently.** If a colleague has already verified the
 *      carton, the clerk is shown both records and chooses — "Use mine" or
 *      "Keep the record on file". The software never picks for them.
 */
class OfflineReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $china;

    protected Warehouse $warehouse;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('role', 'company_admin')->firstOrFail();
        $this->warehouse = Warehouse::where('code', 'CAN-01')->firstOrFail();
        $this->customer = Customer::where('company_id', $this->admin->company_id)->firstOrFail();

        // The seeder holds no China desk account; the receiving tests build one.
        $this->china = User::create([
            'company_id' => $this->admin->company_id,
            'name' => 'China Desk',
            'email' => 'china-offline@techengysolutions.com',
            'phone' => '+86 20 0000 0001',
            'role' => 'china_warehouse',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);
    }

    /** A carton an importer registered and the warehouse has not received yet. */
    private function expected(string $tracking = 'OFFLINE-1', array $overrides = []): Package
    {
        return Package::create(array_merge([
            'company_id' => $this->admin->company_id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'courier_tracking_number' => $tracking,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-OFF-'.Str::random(4),
            'shipping_mark' => $this->customer->customer_code,
            'shipping_method' => 'air',
            'expected_quantity' => 1,
            'current_status' => 'package_expected',
        ], $overrides));
    }

    private function capture(array $overrides = []): array
    {
        return array_merge([
            'client_id' => 'cap-'.Str::random(10),
            'kind' => 'receive',
            'package_id' => null,
            'captured_at' => now()->subMinutes(30)->toIso8601String(),
            'override' => false,
            'payload' => [
                'warehouse_id' => $this->warehouse->id,
                'actual_weight' => 4.5,
                'received_quantity' => 1,
                'length_cm' => 60,
                'width_cm' => 40,
                'height_cm' => 30,
                'condition' => 'good',
                'warehouse_location' => 'A-01',
            ],
        ], $overrides);
    }

    private function send(array $captures)
    {
        return $this->actingAs($this->china)
            ->postJson(route('receive.offline'), ['captures' => $captures]);
    }

    private function warehouseReceipts(Package $package): int
    {
        return Notification::where('package_id', $package->id)->where('event_type', 'warehouse_receipt')->count();
    }

    public function test_a_capture_applies_exactly_as_the_online_desk_would(): void
    {
        $package = $this->expected();
        $captured = now()->subMinutes(30);

        $response = $this->send([$this->capture([
            'package_id' => $package->id,
            'captured_at' => $captured->toIso8601String(),
        ])]);

        $response->assertOk();
        $results = $response->json('results');
        $this->assertSame('applied', $results[0]['result']);
        $this->assertSame($package->id, $results[0]['package']['id']);

        $package->refresh();
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertSame('4.50', $package->actual_weight);
        $this->assertSame('A-01', $package->warehouse_location);
        $this->assertSame($this->china->id, $package->received_by);

        // The history says when it was captured and that it came off the network.
        $history = StatusHistory::where('package_id', $package->id)->where('new_status', 'received_verified_china')->firstOrFail();
        $this->assertStringContainsString('offline capture', $history->note);
        $this->assertStringContainsString($captured->format('j M, H:i'), $history->note);

        $this->assertSame(1, $this->warehouseReceipts($package));

        // And the server remembers the decision under the phone's identifier.
        $this->assertDatabaseHas('offline_receives', [
            'company_id' => $this->admin->company_id,
            'client_id' => $results[0]['client_id'],
            'result' => 'applied',
            'package_id' => $package->id,
        ]);
    }

    public function test_the_same_identifier_never_applies_twice(): void
    {
        $package = $this->expected();
        $capture = $this->capture(['package_id' => $package->id]);

        $this->send([$capture])->assertOk();
        $again = $this->send([$capture]);
        $again->assertOk();

        $this->assertTrue($again->json('results.0.replayed'));
        $this->assertSame('applied', $again->json('results.0.result'));

        $this->assertSame(1, StatusHistory::where('package_id', $package->id)->where('new_status', 'received_verified_china')->count());
        $this->assertSame(1, $this->warehouseReceipts($package));
        $this->assertSame(1, OfflineReceive::where('client_id', $capture['client_id'])->count());
    }

    public function test_a_carton_a_colleague_already_verified_comes_back_as_a_conflict(): void
    {
        $package = $this->expected('OFFLINE-CONFLICT');
        $package->update([
            'current_status' => 'received_verified_china',
            'received_at' => now()->subMinutes(5),
            'received_by' => $this->admin->id,
            'actual_weight' => 5.25,
            'received_quantity' => 1,
            'condition' => 'good',
        ]);

        $response = $this->send([$this->capture(['package_id' => $package->id])]);

        $response->assertOk();
        $this->assertSame('conflict', $response->json('results.0.result'));
        $this->assertStringContainsString($this->admin->name, $response->json('results.0.reason'));
        $this->assertFalse($response->json('results.0.same_as_file'));

        // Nothing was written over the record on file.
        $package->refresh();
        $this->assertSame('5.25', $package->actual_weight);
        $this->assertSame($this->admin->id, $package->received_by);
        $this->assertSame(0, $this->warehouseReceipts($package));
        $this->assertDatabaseHas('offline_receives', ['client_id' => $response->json('results.0.client_id'), 'result' => 'conflict']);
    }

    public function test_the_clerk_may_choose_their_own_record_and_the_history_says_so(): void
    {
        $package = $this->expected('OFFLINE-MINE');
        $package->update([
            'current_status' => 'received_verified_china',
            'received_at' => now()->subMinutes(5),
            'received_by' => $this->admin->id,
            'actual_weight' => 5.25,
            'received_quantity' => 1,
            'condition' => 'good',
        ]);

        $response = $this->send([$this->capture([
            'package_id' => $package->id,
            'client_id' => 'mine-'.Str::random(6),
            'override' => true,
        ])]);

        $response->assertOk();
        $this->assertSame('applied', $response->json('results.0.result'));
        $this->assertTrue($response->json('results.0.overrode'));

        $package->refresh();
        $this->assertSame('4.50', $package->actual_weight);

        $note = StatusHistory::where('package_id', $package->id)->orderByDesc('id')->value('note');
        $this->assertStringContainsString('Corrected from an offline capture', $note);

        // The colleague's verification is not re-announced; the importer is not
        // told their carton arrived twice.
        $this->assertSame(0, $this->warehouseReceipts($package));
    }

    public function test_a_carton_that_is_gone_is_answered_honestly(): void
    {
        $package = $this->expected('OFFLINE-GONE');
        $packageId = $package->id;
        $package->delete();

        $response = $this->send([$this->capture(['package_id' => $packageId])]);

        $response->assertOk();
        $this->assertSame('unknown', $response->json('results.0.result'));
        $this->assertStringContainsString('no longer on the books', $response->json('results.0.reason'));
    }

    public function test_an_unregistered_carton_becomes_an_unidentified_carton(): void
    {
        $response = $this->send([$this->capture([
            'kind' => 'unidentified',
            'package_id' => null,
            'payload' => [
                'courier_tracking_number' => 'SF-OFFLINE-77',
                'warehouse_id' => $this->warehouse->id,
                'actual_weight' => 3,
                'received_quantity' => 1,
                'shipping_mark' => 'UNK-77',
                'warehouse_location' => 'UNK-01',
            ],
        ])]);

        $response->assertOk();
        $this->assertSame('applied', $response->json('results.0.result'));

        $package = Package::where('courier_tracking_number', 'SF-OFFLINE-77')->firstOrFail();
        $this->assertSame('unidentified_package', $package->current_status);
        $this->assertSame('unverified', $package->condition);
    }

    public function test_a_number_already_on_the_books_is_never_absorbed_silently(): void
    {
        $existing = $this->expected('OFFLINE-DUPLICATE');

        $payload = [
            'courier_tracking_number' => 'OFFLINE-DUPLICATE',
            'warehouse_id' => $this->warehouse->id,
            'actual_weight' => 2,
            'received_quantity' => 1,
            'warehouse_location' => 'B-02',
        ];

        $conflict = $this->send([$this->capture(['kind' => 'unidentified', 'package_id' => null, 'payload' => $payload])]);
        $conflict->assertOk();
        $this->assertSame('conflict', $conflict->json('results.0.result'));
        $this->assertSame($existing->id, $conflict->json('results.0.package.id'));
        $this->assertSame(1, Package::where('courier_tracking_number', 'OFFLINE-DUPLICATE')->count());

        // "Use mine" with a fresh identifier: the carton on the books is the one
        // in the clerk's hands and is received with these numbers.
        $resolved = $this->send([$this->capture([
            'kind' => 'unidentified',
            'package_id' => null,
            'client_id' => 'used-mine-'.Str::random(6),
            'override' => true,
            'payload' => $payload,
        ])]);
        $resolved->assertOk();
        $this->assertSame('applied', $resolved->json('results.0.result'));

        $existing->refresh();
        $this->assertSame('received_verified_china', $existing->current_status);
        $this->assertSame('2.00', $existing->actual_weight);
        $this->assertSame(1, $this->warehouseReceipts($existing));
    }

    public function test_a_named_importer_turns_the_carton_into_their_cargo(): void
    {
        $response = $this->send([$this->capture([
            'kind' => 'unidentified',
            'package_id' => null,
            'payload' => [
                'courier_tracking_number' => 'SF-OFFLINE-88',
                'warehouse_id' => $this->warehouse->id,
                'warehouse_location' => 'UNK-01',
                'customer_id' => $this->customer->id,
            ],
        ])]);

        $response->assertOk();
        $this->assertSame('applied', $response->json('results.0.result'));

        $package = Package::where('courier_tracking_number', 'SF-OFFLINE-88')->firstOrFail();
        $this->assertSame($this->customer->id, $package->customer_id);
        $this->assertGreaterThanOrEqual(1, Notification::where('package_id', $package->id)->count());
    }

    public function test_a_batch_keeps_going_when_one_capture_is_bad(): void
    {
        $first = $this->expected('OFFLINE-BATCH-1');
        $second = $this->expected('OFFLINE-BATCH-2');

        $response = $this->send([
            $this->capture(['package_id' => $first->id, 'client_id' => 'good-1']),
            $this->capture([
                'package_id' => $second->id,
                'client_id' => 'bad-1',
                'payload' => ['warehouse_id' => 999999, 'actual_weight' => 4.5, 'received_quantity' => 1, 'condition' => 'good', 'warehouse_location' => 'A-01'],
            ]),
            $this->capture(['package_id' => $second->id, 'client_id' => 'good-2']),
        ]);

        $response->assertOk();
        $this->assertSame('applied', $response->json('results.0.result'));
        $this->assertSame('invalid', $response->json('results.1.result'));
        $this->assertSame('applied', $response->json('results.2.result'));

        $this->assertSame('received_verified_china', $first->fresh()->current_status);
        $this->assertSame('received_verified_china', $second->fresh()->current_status);

        // A capture we refused to read is not remembered, so the phone may fix
        // it and send it again under the same identifier.
        $this->assertSame(2, OfflineReceive::count());
    }

    public function test_another_companys_carton_is_not_found(): void
    {
        $other = Company::create(['name' => 'Elsewhere Logistics', 'slug' => 'elsewhere-logistics', 'status' => 'active']);
        $foreign = Package::create([
            'company_id' => $other->id,
            'courier_tracking_number' => 'OTHER-1',
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'OTH-1',
            'expected_quantity' => 1,
            'current_status' => 'package_expected',
        ]);

        $response = $this->send([$this->capture(['package_id' => $foreign->id])]);

        $response->assertOk();
        $this->assertSame('unknown', $response->json('results.0.result'));
        $this->assertSame('package_expected', $foreign->fresh()->current_status);
    }

    public function test_a_queued_photo_is_filed_exactly_like_an_online_one(): void
    {
        Storage::fake('public');
        $package = $this->expected('OFFLINE-PHOTO');

        $photo = 'data:image/jpeg;base64,'.base64_encode('fake-jpeg-bytes');

        $this->send([$this->capture([
            'package_id' => $package->id,
            'payload' => [
                'warehouse_id' => $this->warehouse->id,
                'actual_weight' => 1.5,
                'received_quantity' => 1,
                'condition' => 'good',
                'warehouse_location' => 'A-02',
                'label_photo' => $photo,
                'label_scan_method' => 'offline-queue',
            ],
        ])])->assertOk();

        $attachment = PackageAttachment::where('package_id', $package->id)->where('type', 'label')->firstOrFail();
        $this->assertFalse((bool) $attachment->customer_visible);
        Storage::disk('public')->assertExists($attachment->path);
    }

    public function test_the_office_role_that_may_not_receive_cannot_use_this_door(): void
    {
        $ghana = User::create([
            'company_id' => $this->admin->company_id,
            'name' => 'Ghana Ops',
            'email' => 'ghana-offline@techengysolutions.com',
            'phone' => '+233 20 000 0002',
            'role' => 'ghana_operations',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->actingAs($ghana)
            ->postJson(route('receive.offline'), ['captures' => [$this->capture()]])
            ->assertForbidden();
    }
}
