<?php

namespace Tests\Feature;

use App\Models\MonitorSetting;
use App\Models\Notification;
use App\Models\User;
use App\Services\SystemMonitor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SystemMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $backupPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('role', 'system_admin')->firstOrFail();
        Notification::query()->delete();
        $this->backupPath = storage_path('framework/testing-monitor-backups');
        @mkdir($this->backupPath, 0777, true);
        file_put_contents($this->backupPath.'/site-latest.tar.gz', 'test backup');

        config([
            'monitoring.check_certificates' => false,
            'monitoring.portal_urls' => [
                'Owner portal' => 'https://control.example/health',
                'Staff portal' => 'https://staff.example/health',
                'Customer portal' => 'https://track.example/health',
            ],
            'mail.default' => 'array',
        ]);
        MonitorSetting::current()->update([
            'alert_email' => 'operator@example.com',
            'backup_path' => $this->backupPath,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->backupPath.'/site-latest.tar.gz');
        @rmdir($this->backupPath);
        parent::tearDown();
    }

    public function test_public_health_endpoints_are_minimal_and_healthy(): void
    {
        foreach (['tracking.health', 'staff.health', 'owner.health'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertExactJson(['status' => 'ok', 'service' => 'spanhaul']);
        }
    }

    public function test_monitor_checks_portals_queue_notifications_and_backup(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'ok', 'service' => 'spanhaul'])]);

        $run = app(SystemMonitor::class)->run(false);

        $this->assertSame('healthy', $run->status, json_encode($run->checks, JSON_PRETTY_PRINT));
        $this->assertSame(0, $run->failure_count);
        $this->assertCount(8, $run->checks); // +1 sales-enquiry SLA check, 13 Sep 2026
        $this->assertTrue(collect($run->checks)->every(fn ($check) => $check['ok']));
    }

    public function test_monitor_records_failures_and_alert_delivery_problem(): void
    {
        Http::fake(['*/health' => Http::response(['status' => 'unavailable'], 503)]);

        $run = app(SystemMonitor::class)->run();

        $this->assertSame('attention', $run->status);
        $this->assertSame(3, $run->failure_count);
        $this->assertStringContainsString('real mail transport', $run->alert_error);
        $this->assertDatabaseHas('activity_logs', ['action' => 'monitor.attention']);
    }

    public function test_owner_can_configure_monitoring_and_record_a_real_device_result(): void
    {
        $this->actingAs($this->owner)->put(route('owner.monitoring.update'), [
            'enabled' => true,
            'alert_email' => 'ops@example.com',
            'backup_path' => $this->backupPath,
            'alert_cooldown_minutes' => 120,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post(route('owner.monitoring.device-test'), [
            'device_tester' => 'Warehouse Tester',
            'device_details' => 'Tecno Spark 10 · Chrome',
            'device_result' => 'passed',
            'device_notes' => 'Receiving and package search completed.',
        ])->assertSessionHasNoErrors();

        $settings = MonitorSetting::current()->fresh();
        $this->assertSame('ops@example.com', $settings->alert_email);
        $this->assertSame('passed', $settings->device_result);
        $this->assertNotNull($settings->device_tested_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'device.acceptance_recorded']);

        $this->actingAs($this->owner)->get(route('owner.monitoring.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Monitoring')
                ->where('settings.device_result', 'passed'));
    }
}
