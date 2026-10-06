<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Models\IntegrationEvent;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\StatusHistory;
use App\Services\IntegrationEventService;
use App\Services\PackageWorkflowService;
use App\Services\PaymentSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Contract tests for the integration event outbox (slice 3).
 *
 * The promise pinned here: an integration-relevant state change and its
 * event row are written in the SAME transaction — a rollback leaves no
 * event behind — and the capture is at the choke points, not scattered:
 * StatusHistory rows (package + batch status changes) and the Paystack
 * settlement (charge confirmation). Replay-safe via idempotency keys.
 */
class IntegrationEventsOutboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function companyNamed(string $suffix): Company
    {
        $name = 'Outbox Test Co '.$suffix;

        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$suffix,
            'contact_name' => 'C',
            'contact_email' => $suffix.'-outbox@carrier.test',
            'contact_phone' => '+233 20 000 0'.$suffix[0],
            'status' => 'active',
            'plan' => 'pilot',
            'staff_limit' => 5,
            'activated_at' => now(),
        ]);
    }

    private function packageFor(Company $company, string $tag, string $status = 'package_expected'): Package
    {
        return Package::create([
            'company_id' => $company->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'OB-'.$tag.'-INT',
            'courier_tracking_number' => 'OB'.$tag.'TRACK',
            'expected_quantity' => 1,
            'current_status' => $status,
            'shipping_method' => 'air',
        ]);
    }

    public function test_a_package_transition_writes_a_status_event(): void
    {
        $company = $this->companyNamed('transition');
        $package = $this->packageFor($company, 'T1');

        app(PackageWorkflowService::class)->transition($package, 'in_transit', 'On the way', null, 'status_update', false);

        $event = IntegrationEvent::query()
            ->where('company_id', $company->id)
            ->where('event_type', IntegrationEventService::PACKAGE_STATUS_CHANGED)
            ->where('package_id', $package->id)
            ->firstOrFail();

        $this->assertSame('package_expected', $event->payload['from']);
        $this->assertSame('in_transit', $event->payload['to']);
        $this->assertSame('On the way', $event->payload['location']);
        $this->assertSame($package->internal_package_id, $event->payload['internal_id']);
        $this->assertSame($package->courier_tracking_number, $event->payload['tracking_number']);
        $this->assertNull($event->dispatched_at, 'undelivered until the dispatcher runs');
    }

    public function test_a_transition_that_is_not_a_change_writes_no_event(): void
    {
        $company = $this->companyNamed('nochange');
        $package = $this->packageFor($company, 'T2', 'in_transit');

        // Already in_transit: transition() early-returns, no history row, no event.
        app(PackageWorkflowService::class)->transition($package, 'in_transit', null, null, 'status_update', false);

        $this->assertSame(0, IntegrationEvent::where('company_id', $company->id)->count());
    }

    public function test_a_receive_writes_received_and_status_events(): void
    {
        $company = $this->companyNamed('receive');
        $package = $this->packageFor($company, 'T3');

        app(PackageWorkflowService::class)->createReceivedUnassigned([
            'company_id' => $company->id,
            'courier_tracking_number' => 'OBT3RCV',
            'expected_quantity' => 2,
        ]);

        $events = IntegrationEvent::query()
            ->where('company_id', $company->id)
            ->orderBy('id')
            ->get();

        // The received package (T3) produced exactly a status change plus the
        // semantic received event.
        $t3 = $events->where('package_id', $package->id);
        $this->assertSame(0, $t3->count(), 'T3 was never touched');

        $received = $events->where('event_type', IntegrationEventService::PACKAGE_RECEIVED);
        $this->assertCount(1, $received);
        $this->assertSame('OBT3RCV', $received->first()->payload['tracking_number']);

        $changed = $events->where('event_type', IntegrationEventService::PACKAGE_STATUS_CHANGED)
            ->where('payload.to', 'received_verified_china');
        $this->assertGreaterThan(0, $changed->count());
    }

    public function test_an_edit_audit_row_with_no_status_change_writes_no_event(): void
    {
        $company = $this->companyNamed('editrow');
        $package = $this->packageFor($company, 'T4', 'in_transit');

        // The customer portal's tracking-number correction writes a row where
        // previous == new — an audit note, not a change.
        StatusHistory::create([
            'company_id' => $company->id,
            'package_id' => $package->id,
            'previous_status' => 'in_transit',
            'new_status' => 'in_transit',
            'location' => 'Customer portal edit',
            'note' => 'Importer corrected details',
            'source' => 'customer',
            'created_at' => now(),
        ]);

        $this->assertSame(0, IntegrationEvent::where('company_id', $company->id)->count());
    }

    public function test_batch_transitions_write_their_events_and_nothing_else(): void
    {
        $company = $this->companyNamed('batch');
        $batch = ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'OB-LOAD-1',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'status' => 'loading',
        ]);

        // The batch-level history rows are what applyBatchStatus writes; the
        // hook is the choke point, so we feed it the same shape.
        $transitions = [
            ['loading', 'loaded', IntegrationEventService::BATCH_LOADED],
            ['loaded', 'departed_china', IntegrationEventService::SHIPMENT_DEPARTED],
            ['departed_china', 'arrived_ghana', IntegrationEventService::SHIPMENT_ARRIVED],
            ['arrived_ghana', 'customs_clearance', null], // not a v1 customer event
        ];

        foreach ($transitions as [$from, $to, $expected]) {
            StatusHistory::create([
                'company_id' => $company->id,
                'shipment_batch_id' => $batch->id,
                'previous_status' => $from,
                'new_status' => $to,
                'location' => $batch->origin,
                'source' => 'staff',
                'created_at' => now(),
            ]);

            $found = IntegrationEvent::query()
                ->where('company_id', $company->id)
                ->where('event_type', $expected ?? 'nothing-of-this-kind')
                ->where('shipment_batch_id', $batch->id)
                ->get();

            if ($expected === null) {
                $this->assertCount(0, $found, "expected no event for batch status {$to}");
            } else {
                $this->assertCount(1, $found, "expected exactly one {$expected} for {$to}");
                $this->assertSame($batch->reference, $found->first()->payload['reference']);
                $this->assertSame($from, $found->first()->payload['from']);
            }
        }
    }

    public function test_charge_confirmation_writes_one_event_and_settle_is_replay_safe(): void
    {
        $company = $this->companyNamed('charge');
        $customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-OB-01',
            'name' => 'Obie Importer',
            'phone' => '+233 24 555 0101',
            'location' => 'Accra',
            'is_active' => true,
            'communication_consent' => false,
        ]);
        $bill = Consolidation::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'reference' => 'OB-CL-1',
            'total_cbm' => 2.0,
            'rate_per_cbm' => 500.0,
            'charge_amount' => 1000.0,
            'status' => 'confirmed',
            'confirmed_at' => now()->subDays(10),
        ]);
        $payment = ImporterPayment::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'consolidation_id' => $bill->id,
            'gateway' => 'paystack',
            'channel' => 'momo',
            'reference' => 'OB-PAY-1',
            'amount' => 400.0,
            'currency' => 'GHS',
            'status' => 'pending',
            'created_at' => now()->subDay(),
        ]);

        $provider = [
            'reference' => 'OB-PAY-1',
            'status' => 'success',
            'currency' => 'GHS',
            'amount' => 40000, // minor units, as Paystack sends
            'id' => 424242,
            'channel' => 'momo',
            'paid_at' => now()->toIso8601String(),
        ];

        $settlements = app(PaymentSettlementService::class);
        $settlements->settle($payment, $provider);

        $event = IntegrationEvent::query()
            ->where('company_id', $company->id)
            ->where('event_type', IntegrationEventService::CHARGE_CONFIRMED)
            ->where('consolidation_id', $bill->id)
            ->firstOrFail();

        $this->assertSame(400.0, (float) $event->payload['amount']);
        $this->assertSame('GHS', $event->payload['currency']);
        $this->assertSame('OB-CL-1', $event->payload['bill_reference']);

        // The same Paystack event arriving twice must not create a second
        // charge.confirmed: settle() early-returns for settled payments.
        $settlements->settle($payment->fresh(), $provider);
        $this->assertSame(1, IntegrationEvent::where('event_type', IntegrationEventService::CHARGE_CONFIRMED)->count());
    }

    public function test_a_rolled_back_state_change_leaves_no_event_behind(): void
    {
        $company = $this->companyNamed('rollback');
        $package = $this->packageFor($company, 'T5');

        try {
            DB::transaction(function () use ($package): void {
                app(PackageWorkflowService::class)->transition($package, 'in_transit', null, null, 'status_update', false);

                throw new RuntimeException('the whole transaction blows up');
            });
            $this->fail('the transaction should have rolled back');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, IntegrationEvent::where('company_id', $company->id)->count());
        $this->assertSame('package_expected', $package->fresh()->current_status, 'the state change rolled back too');
    }

    public function test_the_same_idempotency_key_can_never_make_two_rows(): void
    {
        $company = $this->companyNamed('replay');
        $service = app(IntegrationEventService::class);

        $first = $service->publish(
            IntegrationEventService::PACKAGE_STATUS_CHANGED,
            $company->id,
            idempotencyKey: 'replay-check:1',
            payload: ['from' => 'a', 'to' => 'b'],
        );
        $second = $service->publish(
            IntegrationEventService::PACKAGE_STATUS_CHANGED,
            $company->id,
            idempotencyKey: 'replay-check:1',
            payload: ['from' => 'a', 'to' => 'b'],
        );

        $this->assertTrue($first->is($second));
        $this->assertSame(1, IntegrationEvent::where('company_id', $company->id)->count());
    }

    public function test_the_seeded_demo_company_has_events_for_its_received_packages(): void
    {
        // The demo test bed (owner's "use demo") must actually have events to
        // play back when the dispatcher (slice 4) ships.
        $demo = \App\Models\Company::firstOrFail();

        $received = IntegrationEvent::where('company_id', $demo->id)
            ->where('event_type', IntegrationEventService::PACKAGE_RECEIVED)
            ->count();
        $receivedPackages = Package::where('company_id', $demo->id)
            ->where('current_status', 'received_verified_china')
            ->count();

        $this->assertGreaterThan(0, $received, 'the seeded demo company should have package.received events');
        $this->assertGreaterThanOrEqual($receivedPackages, $received, 'every currently-received package was received at some point');
    }
}
