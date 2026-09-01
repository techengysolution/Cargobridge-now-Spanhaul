<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LoadingSchedule;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoadingScheduleAndBulkNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('role', 'company_admin')->firstOrFail();
    }

    public function test_staff_can_publish_a_loading_schedule_and_notify_customers(): void
    {
        $this->actingAs($this->admin)->post(route('schedules.store'), [
            'reference' => 'SEA-NEXT-01',
            'shipping_method' => 'sea',
            'origin' => 'Shenzhen, China',
            'destination' => 'Tema, Ghana',
            'cargo_cutoff_at' => now()->addDays(4)->toDateTimeString(),
            'loading_at' => now()->addDays(5)->toDateTimeString(),
            'estimated_departure_at' => now()->addDays(6)->toDateTimeString(),
            'estimated_arrival_at' => now()->addDays(40)->toDateTimeString(),
            'customer_note' => 'Book space early.',
        ])->assertSessionHasNoErrors();

        $schedule = LoadingSchedule::where('reference', 'SEA-NEXT-01')->firstOrFail();
        $this->actingAs($this->admin)->post(route('schedules.publish', $schedule))->assertSessionHasNoErrors();
        $this->assertSame('published', $schedule->fresh()->status);
        $this->assertSame(Customer::count(), Notification::where('event_type', 'loading_schedule_published')->where('channel', 'whatsapp')->count());
        $this->assertStringContainsString('Cargo cutoff', Notification::where('event_type', 'loading_schedule_published')->firstOrFail()->rendered_message);
    }

    public function test_cancelling_a_published_schedule_notifies_only_its_original_recipients(): void
    {
        $schedule = LoadingSchedule::create([
            'company_id' => $this->admin->company_id,
            'reference' => 'AIR-CANCEL-01', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra',
            'cargo_cutoff_at' => now()->addDays(2), 'loading_at' => now()->addDays(3),
            'status' => 'draft', 'created_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)->post(route('schedules.publish', $schedule))->assertSessionHasNoErrors();
        $originalRecipients = Notification::where('loading_schedule_id', $schedule->id)
            ->where('event_type', 'loading_schedule_published')
            ->pluck('customer_id')->unique();

        $lateCustomer = Customer::create([
            'company_id' => $this->admin->company_id,
            'customer_code' => 'C-LATE',
            'name' => 'Late Customer',
            'phone' => '+233209999999',
            'whatsapp_number' => '+233209999999',
            'preferred_channels' => ['whatsapp'],
            'communication_consent' => true,
            'consent_recorded_at' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('schedules.cancel', $schedule))->assertSessionHasNoErrors();

        $cancelledRecipients = Notification::where('loading_schedule_id', $schedule->id)
            ->where('event_type', 'loading_schedule_cancelled')
            ->pluck('customer_id')->unique();
        $this->assertEqualsCanonicalizing($originalRecipients->all(), $cancelledRecipients->all());
        $this->assertFalse($cancelledRecipients->contains($lateCustomer->id));
        $this->assertStringContainsString('has been cancelled', Notification::where('event_type', 'loading_schedule_cancelled')->firstOrFail()->rendered_message);
    }

    public function test_cancelling_a_draft_schedule_sends_no_customer_message(): void
    {
        $schedule = LoadingSchedule::create([
            'company_id' => $this->admin->company_id,
            'reference' => 'SEA-DRAFT-CANCEL', 'shipping_method' => 'sea',
            'origin' => 'Shenzhen', 'destination' => 'Tema',
            'cargo_cutoff_at' => now()->addDays(2), 'loading_at' => now()->addDays(3),
            'status' => 'draft', 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->post(route('schedules.cancel', $schedule))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $schedule->fresh()->status);
        $this->assertDatabaseMissing('notifications', [
            'loading_schedule_id' => $schedule->id,
            'event_type' => 'loading_schedule_cancelled',
        ]);
    }

    public function test_customer_portal_shows_upcoming_loading_dates(): void
    {
        $customer = Customer::firstOrFail();
        $schedule = LoadingSchedule::create([
            'company_id' => $customer->company_id,
            'reference' => 'AIR-NEXT-01', 'shipping_method' => 'air',
            'origin' => 'Guangzhou', 'destination' => 'Accra',
            'cargo_cutoff_at' => now()->addDays(2), 'loading_at' => now()->addDays(3),
            'status' => 'published', 'published_at' => now(), 'created_by' => $this->admin->id,
        ]);
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $customer));
        $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Dashboard')->has('loadingSchedules', 1)
            ->where('loadingSchedules.0.reference', 'AIR-NEXT-01'));
    }

    public function test_bulk_batch_update_sends_one_consolidated_message_per_customer(): void
    {
        $customer = Customer::firstOrFail();
        $customer->update(['preferred_channels' => ['whatsapp'], 'communication_consent' => true]);
        $batch = ShipmentBatch::create([
            'company_id' => $customer->company_id, 'reference' => 'AIR-BULK-01',
            'shipping_method' => 'air', 'origin' => 'Guangzhou', 'destination' => 'Accra',
            'status' => 'loaded', 'created_by' => $this->admin->id,
        ]);
        foreach (['TRACK-A-001', 'TRACK-A-002'] as $index => $tracking) {
            Package::create([
                'company_id' => $customer->company_id, 'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id, 'secure_token' => (string) Str::uuid(),
                'internal_package_id' => 'BULK-00'.($index + 1), 'courier_tracking_number' => $tracking,
                'description' => 'Test goods', 'shipping_method' => 'air', 'current_status' => 'loaded_for_shipment',
            ]);
        }

        Notification::where('customer_id', $customer->id)->delete();
        $this->actingAs($this->admin)->post(route('batches.advance', $batch))->assertSessionHasNoErrors();

        $messages = Notification::where('customer_id', $customer->id)->where('event_type', 'batch_status_update')->get();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('TRACK-A-001', $messages->first()->rendered_message);
        $this->assertStringContainsString('TRACK-A-002', $messages->first()->rendered_message);
        $this->assertSame(2, Package::where('shipment_batch_id', $batch->id)->where('current_status', 'departed_china')->count());
    }

    public function test_customer_registration_ignores_supplier_information(): void
    {
        $customer = Customer::firstOrFail();
        $owner = User::where('role', 'system_admin')->firstOrFail();
        $this->actingAs($owner)->post(route('owner.customers.preview', $customer));
        $this->post(route('customer.packages.store'), [
            'customer_id' => $customer->id,
            'courier_tracking_number' => 'NO-SUPPLIER-001',
            'shipping_method' => 'air',
            'description' => 'Customer goods',
            'expected_quantity' => 1,
            'supplier' => 'This value must be ignored',
        ])->assertSessionHasNoErrors();
        $this->assertNull(Package::where('courier_tracking_number', 'NO-SUPPLIER-001')->firstOrFail()->supplier);
    }
}
