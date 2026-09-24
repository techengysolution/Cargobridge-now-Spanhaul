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
            // Production has the Arkesel key set; without it the monitor's SMS
            // gateway check fails and this suite would measure the wrong world.
            // (Placeholder value, never a real credential.)
            'services.sms.api_key' => 'test-key-not-a-credential',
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
        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'service' => 'spanhaul']),
            // The gateway check now also reads the messaging balance, so a
            // healthy account has to be part of the fixture.
            '*/sms/api*' => Http::response(['balance' => 1200, 'user' => 'Tester', 'country' => 'Ghana']),
        ]);

        $run = app(SystemMonitor::class)->run(false);

        $this->assertSame('healthy', $run->status, json_encode($run->checks, JSON_PRETTY_PRINT));
        $this->assertSame(0, $run->failure_count);
        // database + 3 portals + queue + notifications + SMS gateway + Paystack
        // + backup + sales-enquiry SLA (13 Sep 2026) + company credit
        // (24 Sep 2026). The SMS/Paystack pair landed 20 Sep 2026, after this
        // test was last touched.
        $this->assertCount(11, $run->checks);
        $this->assertTrue(collect($run->checks)->every(fn ($check) => $check['ok']));
        $this->assertEqualsCanonicalizing(
            ['Database', 'Owner portal HTTPS', 'Staff portal HTTPS', 'Customer portal HTTPS', 'Queue freshness',
                'Notification delivery (24h)', 'SMS gateway', 'Company credit', 'Paystack', 'Database/site backup',
                'Sales enquiry first reply'],
            collect($run->checks)->pluck('label')->all(),
        );
        $this->assertStringContainsString('Arkesel key set', (string) collect($run->checks)->firstWhere('label', 'SMS gateway')['detail']);
        $this->assertStringContainsString('1200 credits left', (string) collect($run->checks)->firstWhere('label', 'SMS gateway')['detail']);
        $this->assertStringContainsString('Not configured', (string) collect($run->checks)->firstWhere('label', 'Paystack')['detail'],
            'Paystack stays deliberately off until the account is verified — that is a notice, not a failure');
    }

    public function test_monitor_records_failures_and_alert_delivery_problem(): void
    {
        Http::fake([
            '*/health' => Http::response(['status' => 'unavailable'], 503),
            '*/sms/api*' => Http::response(['balance' => 1200, 'user' => 'Tester']),
        ]);

        $run = app(SystemMonitor::class)->run();

        $this->assertSame('attention', $run->status);
        $this->assertSame(3, $run->failure_count, 'only the three portal checks fail: the SMS gateway is configured and funded in this test');
        $this->assertSame(
            ['Owner portal HTTPS', 'Staff portal HTTPS', 'Customer portal HTTPS'],
            collect($run->checks)->where('ok', false)->pluck('label')->values()->all(),
        );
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
