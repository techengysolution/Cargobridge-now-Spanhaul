<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "If a package is unknown owner and later an importer logs into their account
 * to claim it by registering the package in the system, that package is supposed
 * to link to that customer and the detail is updated in the shipping portal."
 * — the owner.
 *
 * He is describing the customer's side of the exceptions queue. The warehouse
 * scans a carton nobody registered and it is saved as unidentified: it belongs to
 * no importer, so it is visible to nobody in the customer portal. Until now the
 * only way out was a member of staff matching it by hand, while the importer —
 * who knows the number printed on their own label — could see nothing and was
 * told to wait.
 *
 * The registration the importer can already do in their portal is now also the
 * claim. These tests are the promises attached to that:
 *
 *   · registering a number the warehouse has already scanned links it to them,
 *     at once, and says so plainly;
 *   · the warehouse's own record is not rewritten by the claim — photos,
 *     location, weight, description, condition and receiver stay as recorded
 *     (attaching an owner must not alter evidence);
 *   · cargo that already belongs to someone else cannot be claimed, and the
 *     refusal says nothing about whose it is;
 *   · claiming must not walk a carton backwards — one already flagged damaged,
 *     or already moved on towards Ghana, keeps its status;
 *   · a genuinely new number still registers as an expected package, exactly as
 *     before.
 */
class ImporterClaimTest extends TestCase
{
    use RefreshDatabase;

    protected User $china;

    protected Warehouse $warehouse;

    protected Customer $customer;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $this->company = $admin->company;

        $this->warehouse = Warehouse::where('code', 'CAN-01')->firstOrFail();

        $this->china = User::create([
            'company_id' => $this->company->id, 'name' => 'China Desk', 'email' => 'china-claim@techengysolutions.com',
            'phone' => '+86 20 0000 0002', 'role' => 'china_warehouse', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-9101',
            'shipping_mark' => 'GT(CLAIMANT-9101)',
            'name' => 'Claimant Importer',
            'phone' => '233201119901',
            'is_active' => true,
            'preferred_channels' => ['sms'],
            'communication_consent' => true,
        ]);
    }

    /** The warehouse scans a carton nobody registered. */
    private function scanUnknownCarton(string $tracking = '131147069470', array $extra = []): Package
    {
        $this->actingAs($this->china)->post(route('receive.unidentified'), array_filter(array_merge([
            'courier_tracking_number' => $tracking,
            'warehouse_id' => $this->warehouse->id,
            'warehouse_location' => 'UNK-07',
            'received_quantity' => 1,
            'description' => 'Sealed brown carton, tape marked 1311',
            'condition' => 'good',
        ], $extra), fn ($v) => $v !== null))->assertRedirect(route('receive.index'));

        return Package::where('courier_tracking_number', $tracking)->firstOrFail();
    }

    /**
     * The importer, at home, signed into their portal, registers that number.
     *
     * The staff session opened earlier in the test is closed first: a claim is
     * made by a customer, and the audit trail must say so rather than being
     * attributed to whoever happened to be signed into the office.
     */
    private function claim(string $tracking, Customer $as = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withSession(['customer_phone_digits' => ($as ?? $this->customer)->phone])
            ->post(route('customer.packages.store'), [
                'customer_id' => ($as ?? $this->customer)->id,
                'courier_tracking_number' => $tracking,
                'shipping_method' => 'air',
                'description' => 'My carton from Yiwu',
                'expected_quantity' => 1,
            ]);
    }

    public function test_registering_a_carton_the_warehouse_already_scanned_links_it_to_the_importer(): void
    {
        $orphan = $this->scanUnknownCarton();
        $this->assertNull($orphan->customer_id, 'precondition: the carton has no owner');

        $this->claim('131147069470')->assertRedirect();

        $claimed = $orphan->fresh();

        $this->assertSame($this->customer->id, $claimed->customer_id,
            'the carton the importer registered must now be theirs');
        $this->assertSame('received_verified_china', $claimed->current_status,
            'cargo the warehouse scanned and verified is received, not merely expected');
        $this->assertNotNull($claimed->received_at, 'the original receipt time is kept');

        // The story must be legible to staff afterwards: who claimed it, and how.
        $history = $claimed->histories()->latest('id')->first();
        $this->assertNotNull($history);
        $this->assertStringContainsString('Claimant Importer', (string) $history->note);
        $this->assertStringContainsString('registered the tracking number', (string) $history->note);
        // Recorded as customer-sourced, so staff can see this was not done at a desk.
        $this->assertSame('customer', $history->source);
    }

    public function test_a_claim_updates_what_the_shipping_company_sees(): void
    {
        $orphan = $this->scanUnknownCarton();
        $this->claim('131147069470');

        // Staff side: the carton is no longer in the exceptions list, and it shows
        // the importer on the package page — no staff action was needed.
        $this->actingAs($this->china)
            ->get(route('receive.index'))
            ->assertOk()
            ->assertInertia(function ($page) use ($orphan) {
                $awaiting = collect($page->toArray()['props']['awaitingOwner'] ?? [])->pluck('id');
                $this->assertFalse($awaiting->contains($orphan->id),
                    'a claimed carton must leave the awaiting-owner queue');
            });

        $this->actingAs($this->china)
            ->get(route('packages.show', $orphan->id))
            ->assertOk()
            ->assertInertia(function ($page) {
                $pkg = $page->toArray()['props']['package'] ?? [];
                $this->assertSame($this->customer->id, $pkg['customer_id'] ?? null,
                    'the staff package page must show the importer who claimed it');
            });
    }

    public function test_the_claim_does_not_rewrite_the_warehouse_record(): void
    {
        $orphan = $this->scanUnknownCarton('131147069470', ['internal_notes' => 'Tape said 1311, label unreadable']);

        $read = fn (Package $p) => collect($p->only(['warehouse_id', 'warehouse_location', 'received_quantity', 'description', 'condition', 'internal_notes', 'received_by']))
            ->map(fn ($v) => (string) $v)
            ->put('received_at', optional($p->received_at)->toDateTimeString())
            ->all();

        $before = $read($orphan);

        $this->claim('131147069470');
        $after = $read($orphan->fresh());

        $this->assertSame($before, $after,
            'attaching an owner must never alter what the receiving desk recorded — the evidence stands');
    }

    public function test_a_carton_already_owned_by_someone_else_cannot_be_claimed(): void
    {
        $other = Customer::create([
            'company_id' => $this->company->id, 'customer_code' => 'C-9102', 'shipping_mark' => 'GT(OTHER-9102)',
            'name' => 'Rightful Owner', 'phone' => '233201119902', 'is_active' => true,
        ]);

        $package = Package::create([
            'company_id' => $this->company->id, 'customer_id' => $other->id,
            'courier_tracking_number' => '555666777888', 'internal_package_id' => 'CGH-TEST-0001',
            'current_status' => 'received_verified_china', 'shipping_method' => 'air',
            'description' => 'Someone else\'s carton', 'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $this->claim('555666777888')->assertSessionHasErrors('courier_tracking_number');

        $this->assertSame($other->id, $package->fresh()->customer_id,
            'a package that already has an owner must not change hands through a claim');
    }

    public function test_the_refusal_to_claim_someone_elses_carton_does_not_name_them(): void
    {
        $other = Customer::create([
            'company_id' => $this->company->id, 'customer_code' => 'C-9103', 'shipping_mark' => 'GT(PRIVATE-9103)',
            'name' => 'Private Importer', 'phone' => '233201119903', 'is_active' => true,
        ]);

        Package::create([
            'company_id' => $this->company->id, 'customer_id' => $other->id,
            'courier_tracking_number' => '999000111222', 'internal_package_id' => 'CGH-TEST-0002',
            'current_status' => 'received_verified_china', 'shipping_method' => 'sea',
            'description' => 'Not yours', 'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $response = $this->claim('999000111222');
        $response->assertSessionHasErrors('courier_tracking_number');

        $message = session('errors')->first('courier_tracking_number');
        $this->assertStringNotContainsString('Private Importer', $message,
            'a refusal must not tell one importer who owns another carton');
        $this->assertStringNotContainsString('C-9103', $message);
    }

    public function test_claiming_does_not_walk_a_flagged_carton_backwards(): void
    {
        // A carton the warehouse has already flagged as damaged keeps that truth.
        $damaged = $this->scanUnknownCarton('777111222333');
        $damaged->update(['current_status' => 'damaged_package']);

        $this->claim('777111222333');
        $this->assertSame('damaged_package', $damaged->fresh()->current_status,
            'the damaged flag is information the importer must still see after claiming');

        // A carton already moved on towards Ghana keeps its progress.
        $moved = $this->scanUnknownCarton('888222333444');
        $moved->update(['current_status' => 'arrived_ghana']);

        $this->claim('888222333444');
        $this->assertSame('arrived_ghana', $moved->fresh()->current_status,
            'claiming must not send cargo back to "received in China"');
    }

    public function test_registering_a_number_that_is_already_mine_says_so_without_duplicating(): void
    {
        $mine = Package::create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id,
            'courier_tracking_number' => '123123123123', 'internal_package_id' => 'CGH-TEST-0003',
            'current_status' => 'received_verified_china', 'shipping_method' => 'air',
            'description' => 'Already mine', 'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $this->claim('123123123123')->assertSessionHasNoErrors();

        $this->assertSame(1, Package::withoutGlobalScopes()->where('courier_tracking_number', '123123123123')->count(),
            're-registering a number you already own must not create a second package');
        $this->assertSame($this->customer->id, $mine->fresh()->customer_id);
    }

    public function test_a_genuinely_new_number_still_registers_as_expected(): void
    {
        $this->claim('444555666777')->assertSessionHasNoErrors();

        $created = Package::where('courier_tracking_number', '444555666777')->firstOrFail();

        $this->assertSame($this->customer->id, $created->customer_id);
        $this->assertSame('package_expected', $created->current_status,
            'a number the warehouse has never seen is an expectation, not a receipt');
        $this->assertNull($created->received_at);
    }

    public function test_a_claimed_carton_appears_in_the_importers_portal_immediately(): void
    {
        $orphan = $this->scanUnknownCarton();
        $this->assertSame(0, Notification::where('package_id', $orphan->id)->count(), 'nobody to notify before the claim');

        $this->claim('131147069470');

        $this->withSession(['customer_phone_digits' => $this->customer->phone])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(function ($page) use ($orphan) {
                $ids = collect($page->toArray()['props']['packages'] ?? [])->pluck('id');
                $this->assertTrue($ids->contains($orphan->id),
                    'the carton the importer just claimed is missing from their own portal');
            });

        // "Items must always tell it real update in the customer interface" — and
        // the claim itself is an update worth telling them about.
        $this->assertGreaterThan(0, Notification::where('package_id', $orphan->id)->count(),
            'claiming a carton must queue the receipt message, as any matched receipt does');
    }

    public function test_an_importer_cannot_claim_a_carton_for_another_customer_id(): void
    {
        $other = Customer::create([
            'company_id' => $this->company->id, 'customer_code' => 'C-9104', 'shipping_mark' => 'GT(NEIGHBOUR-9104)',
            'name' => 'Neighbour Importer', 'phone' => '233201119904', 'is_active' => true,
        ]);

        $orphan = $this->scanUnknownCarton('606060606060');

        // Signed in as our importer, but naming somebody else as the owner.
        $this->withSession(['customer_phone_digits' => $this->customer->phone])
            ->post(route('customer.packages.store'), [
                'customer_id' => $other->id,
                'courier_tracking_number' => '606060606060',
                'shipping_method' => 'air',
                'description' => 'Not mine to claim',
                'expected_quantity' => 1,
            ])
            ->assertSessionHasErrors('customer_id');

        $this->assertNull($orphan->fresh()->customer_id,
            'a claim must only ever link cargo to the importer who is signed in');
    }
}
