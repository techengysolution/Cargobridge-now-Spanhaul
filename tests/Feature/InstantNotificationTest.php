<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Services\CustomerNotificationService;
use App\Services\PackageWorkflowService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "When the status of a package changes, the SMS notification should be instant."
 * — the owner.
 *
 * He was right, and the reason it was not is invisible in this test suite: the
 * tests run with a synchronous queue (phpunit.xml sets QUEUE_CONNECTION=sync),
 * where a queued job runs in the same breath as the code that dispatched it.
 * Production runs a database queue with no long-lived worker — the scheduler
 * runs `queue:work --stop-when-empty` once a minute — so every message waited
 * for the next tick. Measured against the live data before the fix: median 17
 * seconds, worst case 60.
 *
 * Every test here therefore sets the queue to the database, exactly as
 * production does, and asserts that the message still goes out — with no
 * worker, no queue pass, and nobody running the queue for it.
 */
class InstantNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        // Production's queue: a table, and a worker that is not running.
        config([
            'queue.default' => 'database',
            'services.notifications.simulate' => false,
            'services.sms.provider' => 'arkesel',
            'services.sms.api_key' => 'test-arkesel-key',
            'services.sms.sender_id' => 'TECHENGY',
        ]);

        $this->customer = Customer::firstOrFail();
        $this->customer->update([
            'preferred_channels' => ['sms'],
            'phone' => '0240000123',
            'communication_consent' => true,
        ]);

        $this->package = Package::where('customer_id', $this->customer->id)->firstOrFail();
    }

    /** Whether the SMS provider is up. Http::fake() appends patterns rather than
     *  replacing them, so a second Http::fake() would leave the first in charge —
     *  this single fake reads the flag instead, which also models the real thing:
     *  the provider recovers and the retry goes through. */
    protected bool $providerUp = true;

    private function acceptEverything(): void
    {
        $this->providerUp = true;

        Http::fake(['sms.arkesel.com/*' => fn () => $this->providerUp
            ? Http::response(['code' => 'success', 'message_id' => 'ark-instant'], 200)
            : Http::response(['error' => 'service unavailable'], 503)]);
    }

    public function test_a_status_change_is_texted_at_once_without_a_queue_pass(): void
    {
        $this->acceptEverything();

        app(PackageWorkflowService::class)->transition($this->package, 'ready_for_collection', 'Accra warehouse');

        $notification = Notification::where('package_id', $this->package->id)
            ->where('event_type', 'package_ready')->firstOrFail();

        $this->assertSame('sent', $notification->fresh()->delivery_status,
            'the importer waited for the next queue tick');
        $this->assertNotNull($notification->fresh()->sent_at);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sms.arkesel.com'));
    }

    public function test_every_milestone_the_importer_cares_about_is_immediate(): void
    {
        $this->acceptEverything();
        $workflow = app(PackageWorkflowService::class);

        foreach ([
            'received_verified_china' => 'warehouse_receipt',
            'loaded_for_shipment' => 'package_loaded',
            'departed_china' => 'package_departed',
            'arrived_ghana' => 'package_arrived',
        ] as $status => $event) {
            $workflow->transition($this->package->fresh(), $status, 'China warehouse');

            $notification = Notification::where('package_id', $this->package->id)
                ->where('event_type', $event)->firstOrFail();

            $this->assertSame('sent', $notification->fresh()->delivery_status,
                "the {$event} message did not go out immediately");
            $this->assertNotNull($notification->fresh()->sent_at);
        }
    }

    public function test_the_queued_copy_is_still_there_as_a_safety_net(): void
    {
        $this->acceptEverything();

        app(PackageWorkflowService::class)->transition($this->package, 'in_transit', 'At sea');

        $this->assertGreaterThan(0, DB::table('jobs')->count(),
            'nothing was queued: a failed immediate attempt would lose the message entirely');
    }

    public function test_the_safety_net_sends_what_the_immediate_attempt_could_not(): void
    {
        // The provider is down when the status changes...
        $this->acceptEverything();
        $this->providerUp = false;

        app(PackageWorkflowService::class)->transition($this->package, 'arrived_ghana', 'Tema port');

        $notification = Notification::where('package_id', $this->package->id)
            ->where('event_type', 'package_arrived')->firstOrFail();

        $this->assertSame('queued', $notification->fresh()->delivery_status,
            'a failed send must stay queued, not be recorded as sent');
        $this->assertNull($notification->fresh()->sent_at);
        $this->assertGreaterThan(0, DB::table('jobs')->count(),
            'the message was dropped instead of being left for the queue to retry');
    }

    public function test_the_queue_pass_then_delivers_it(): void
    {
        $this->acceptEverything();
        $this->providerUp = false;
        app(PackageWorkflowService::class)->transition($this->package, 'arrived_ghana', 'Tema port');

        // ...the provider recovers, and the minute tick runs the queued job.
        $this->acceptEverything();
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--once' => true])->run();

        $notification = Notification::where('package_id', $this->package->id)
            ->where('event_type', 'package_arrived')->firstOrFail();

        $this->assertSame('sent', $notification->fresh()->delivery_status,
            'the safety net did not deliver the message the immediate attempt missed');
    }

    public function test_the_immediate_attempt_and_the_queue_never_send_twice(): void
    {
        $this->acceptEverything();

        app(PackageWorkflowService::class)->transition($this->package, 'delivered', 'Accra');

        // The queued copy is picked up on the next queue pass, as the cron does.
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--once' => true])->run();

        $sent = 0;
        Http::assertSent(function ($request) use (&$sent) {
            if (str_contains($request->url(), 'sms.arkesel.com')) {
                $sent++;
            }

            return true;
        });

        $this->assertSame(1, $sent, 'the importer was texted twice about one status change');
    }

    public function test_a_claim_confirmation_is_immediate_too(): void
    {
        $this->acceptEverything();

        // Cargo the warehouse scanned with no owner, as in the exceptions queue.
        $orphan = Package::create([
            'company_id' => $this->package->company_id,
            'courier_tracking_number' => '121212121212',
            'internal_package_id' => 'CGH-TEST-INSTANT',
            'current_status' => 'unidentified_package',
            'shipping_method' => 'air',
            'description' => 'Unmatched carton',
            'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $this->withSession(['customer_phone_digits' => $this->customer->phone])
            ->post(route('customer.packages.store'), [
                'customer_id' => $this->customer->id,
                'courier_tracking_number' => '121212121212',
                'shipping_method' => 'air',
                'description' => 'My carton',
                'expected_quantity' => 1,
            ])->assertRedirect();

        $notification = Notification::where('package_id', $orphan->id)
            ->where('event_type', 'warehouse_receipt')->firstOrFail();

        $this->assertSame('sent', $notification->fresh()->delivery_status,
            'the importer claimed their cargo and was not told immediately');
    }

    public function test_a_reminder_from_the_scheduler_goes_out_immediately(): void
    {
        $this->acceptEverything();

        $sent = app(CustomerNotificationService::class)->sendBulkReceipt(collect([$this->package]));

        $this->assertSame(1, $sent);
        $notification = Notification::where('package_id', $this->package->id)
            ->where('event_type', 'warehouse_receipt')->firstOrFail();

        $this->assertSame('sent', $notification->fresh()->delivery_status,
            'a scheduler reminder waited for a queue pass');
    }

    public function test_a_batch_larger_than_the_cap_still_reaches_everyone(): void
    {
        $this->acceptEverything();

        // One packing list, more importers than one request will text itself.
        // The ones over the cap must simply wait for the queue pass — losing
        // them would be far worse than a minute's delay.
        $packages = collect(range(1, 25))->map(function (int $index) {
            $customer = Customer::create([
                'company_id' => $this->customer->company_id,
                'customer_code' => 'C-8'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                'name' => 'Batch Importer '.$index,
                'phone' => '02400012'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'is_active' => true,
                'communication_consent' => true,
                'preferred_channels' => ['sms'],
            ]);

            return Package::create([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'courier_tracking_number' => '9000000000'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'internal_package_id' => 'CGH-TEST-BULK-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'current_status' => 'received_verified_china',
                'shipping_method' => 'sea',
                'description' => 'Batch carton',
                'secure_token' => (string) \Illuminate\Support\Str::uuid(),
            ]);
        });

        app(CustomerNotificationService::class)->sendBulkReceipt($packages);

        $rows = Notification::whereIn('package_id', $packages->pluck('id'))->get();
        $this->assertCount(count($packages), $rows, 'every importer in the batch must have a message');

        // The first ones went immediately...
        $this->assertSame('sent', $rows->first()->delivery_status);
        // ...and everything else is queued for the next pass, not lost.
        $this->assertGreaterThan(0, DB::table('jobs')->count());

        foreach ($rows as $row) {
            $this->assertContains($row->delivery_status, ['sent', 'queued'],
                'a batched message must be sent now or queued — never dropped');
        }
    }

    public function test_an_importer_without_consent_is_still_not_texted(): void
    {
        $this->acceptEverything();

        $this->customer->update(['communication_consent' => false]);

        app(PackageWorkflowService::class)->transition($this->package->fresh(), 'ready_for_collection', 'Accra');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sms.arkesel.com'));
    }

    public function test_immediate_delivery_does_not_skip_the_pilot_allowance(): void
    {
        $this->acceptEverything();

        // A company that has used up its free allowance is not texted at all;
        // the message goes to the portal instead. Sending sooner must not mean
        // sending around the gate that protects the owner's SMS bill.
        $company = $this->customer->company;
        $company->update(['created_at' => now()->subMonths(2), 'activated_at' => now()->subMonths(2)]);
        $this->customer->update(['preferred_channels' => ['sms']]);

        Notification::where('customer_id', $this->customer->id)->delete();

        app(PackageWorkflowService::class)->transition($this->package->fresh(), 'ready_for_collection', 'Accra');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sms.arkesel.com'));

        $notification = Notification::where('package_id', $this->package->id)->latest('id')->firstOrFail();
        $this->assertSame('app', $notification->channel,
            'with the allowance gone the update belongs in the portal, not in a text');
    }
}
