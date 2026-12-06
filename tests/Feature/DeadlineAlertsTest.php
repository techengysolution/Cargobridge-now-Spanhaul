<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CustomsClearance;
use App\Models\CustomsClearanceEvent;
use App\Models\Customer;
use App\Models\LoadingSchedule;
use App\Models\ShipmentBatch;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\DeadlineAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeadlineAlertsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private DeadlineAlertService $alerts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->usePublicPath(base_path('public'));

        $this->company = Company::create([
            'name' => 'Asterline Freight',
            'slug' => 'asterline-freight',
            'contact_name' => 'Kofi Mensah',
            'contact_email' => 'ops@asterline.example',
            'contact_phone' => '+233 24 000 1000',
            'support_phone' => '+233 24 000 1001',
            'china_warehouse_address' => 'Unit 7, 88 Baiyun Road, Guangzhou, China',
            'warehouse_receiver_prefix' => 'AFRGH',
            'china_warehouse_contact' => '+86 20 8888 1234',
            'ghana_office_address' => '12 Liberation Road, Accra',
            'status' => 'active',
            'plan' => 'growth',
            'staff_limit' => 20,
        ]);

        $this->alerts = app(DeadlineAlertService::class);
    }

    private function schedule(array $overrides = []): LoadingSchedule
    {
        return LoadingSchedule::forceCreate(array_merge([
            'company_id' => $this->company->id,
            'reference' => 'AST-AIR-CH-01',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'cargo_cutoff_at' => now()->addHours(24),
            'loading_at' => now()->addHours(48),
            'status' => 'published',
        ], $overrides));
    }

    private function consignment(): array
    {
        $customer = Customer::create([
            'company_id' => $this->company->id,
            'name' => 'Akosua Mensah',
            'phone' => '233245550142',
            'location' => 'Tema',
            'customer_code' => 'C-0106',
            'portal_pin_hash' => bcrypt('4821'),
            'communication_consent' => true,
        ]);

        $admin = User::create([
            'company_id' => $this->company->id,
            'name' => 'Company Admin',
            'email' => 'admin-alerts@asterline.example',
            'role' => 'company_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('SecretPass!2026'),
        ]);

        $batch = ShipmentBatch::create([
            'company_id' => $this->company->id,
            'reference' => 'AST-AIR-CH10-01',
            'shipping_method' => 'air',
            'origin' => 'Guangzhou, China',
            'destination' => 'Accra, Ghana',
            'status' => 'open_for_assignment',
            'created_by' => $admin->id,
        ]);

        return [$customer, $batch];
    }

    private function clearance(array $overrides = []): CustomsClearance
    {
        [$customer, $batch] = $this->consignment();

        return CustomsClearance::create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-100001',
            'stage' => 'lodged',
            'currency' => 'GHS',
        ], $overrides));
    }

    private function backdate($model, string $column, \DateTimeInterface $when): void
    {
        DB::table($model->getTable())->where('id', $model->getKey())->update([$column => $when]);
    }

    // ------------------------------------------------------------- cutoffs

    public function test_a_cutoff_inside_the_24h_window_logs_once_per_day(): void
    {
        $this->schedule();

        $this->assertSame(1, $this->alerts->sweep('loading_cutoff_24h')['loading_cutoff_24h']);
        // An hourly sweep sees the same cutoff again later in the day: no second row.
        $this->assertSame(0, $this->alerts->sweep('loading_cutoff_24h')['loading_cutoff_24h']);

        $this->assertSame(1, StaffNotification::where('event_type', 'loading_cutoff_24h')->count());
    }

    public function test_the_72h_and_24h_windows_are_separate_watches(): void
    {
        $this->schedule(['cargo_cutoff_at' => now()->addHours(72)]);

        $this->assertSame(1, $this->alerts->sweep('loading_cutoff_72h')['loading_cutoff_72h']);
        $this->assertSame(0, $this->alerts->sweep('loading_cutoff_24h')['loading_cutoff_24h']);
    }

    public function test_a_missed_cutoff_is_flagged_while_loading_is_still_ahead(): void
    {
        $this->schedule(['cargo_cutoff_at' => now()->subHours(2), 'loading_at' => now()->addHours(6)]);

        $result = $this->alerts->sweep('loading_cutoff_missed');
        $this->assertSame(1, $result['loading_cutoff_missed']);
        $this->assertSame('critical', StaffNotification::where('event_type', 'loading_cutoff_missed')->firstOrFail()->severity);
    }

    public function test_a_passed_cutoff_after_loading_is_not_flagged(): void
    {
        $this->schedule(['cargo_cutoff_at' => now()->subHours(2), 'loading_at' => now()->subHour()]);

        $this->assertSame(0, $this->alerts->sweep('loading_cutoff_missed')['loading_cutoff_missed']);
    }

    // ------------------------------------------------------------- customs

    public function test_a_customs_file_still_for_three_days_is_flagged(): void
    {
        $clearance = $this->clearance();
        $this->backdate($clearance, 'created_at', now()->subDays(4));

        $result = $this->alerts->sweep('customs_stalled');
        $this->assertSame(1, $result['customs_stalled']);
        $this->assertSame($clearance->id, StaffNotification::where('event_type', 'customs_stalled')->firstOrFail()->subject_id);
    }

    public function test_a_recent_stage_movement_keeps_the_file_quiet(): void
    {
        $clearance = $this->clearance();
        $this->backdate($clearance, 'created_at', now()->subDays(4));

        $event = CustomsClearanceEvent::create([
            'company_id' => $this->company->id,
            'customs_clearance_id' => $clearance->id,
            'stage' => 'valued',
            'from_stage' => 'lodged',
            'source' => 'staff',
        ]);
        $this->backdate($event, 'created_at', now()->subDay());

        $this->assertSame(0, $this->alerts->sweep('customs_stalled')['customs_stalled']);
    }

    // ---------------------------------------------------------- collection

    public function test_cargo_sitting_past_collection_is_flagged(): void
    {
        $this->clearance(['ready_for_collection_at' => now()->subDays(6)]);

        $result = $this->alerts->sweep('collection_dwell');
        $this->assertSame(1, $result['collection_dwell']);
    }

    public function test_cargo_collected_within_the_window_stays_quiet(): void
    {
        $this->clearance(['ready_for_collection_at' => now()->subDays(2)]);

        $this->assertSame(0, $this->alerts->sweep('collection_dwell')['collection_dwell']);
    }

    // ------------------------------------------------------------ dry run

    public function test_a_dry_run_counts_without_writing_anything(): void
    {
        $this->schedule();

        $result = $this->alerts->sweep('loading_cutoff_24h', dryRun: true);

        $this->assertSame(1, $result['loading_cutoff_24h']);
        $this->assertSame(0, StaffNotification::count());
    }

    public function test_an_unknown_rule_touches_nothing(): void
    {
        $this->assertSame([], $this->alerts->sweep('not_a_rule'));
    }
}
