<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\MonitorSetting;
use App\Models\SystemMonitorRun;
use App\Services\ActivityLogger;
use App\Services\SystemMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OwnerMonitoringController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(): Response
    {
        $settings = MonitorSetting::current();

        return Inertia::render('Owner/Monitoring', [
            'settings' => $settings,
            'latest' => SystemMonitorRun::query()->latest()->first(),
            'history' => SystemMonitorRun::query()->latest()->limit(20)->get(),
            'healthUrls' => config('monitoring.portal_urls'),
            'mailerReady' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'schedule' => 'Every five minutes',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'alert_email' => ['required', 'email', 'max:191'],
            'backup_path' => ['required', 'string', 'max:500', 'regex:#^/(home|backup|var/backups|opt/backups)/#'],
            'alert_cooldown_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
        ]);

        $settings = MonitorSetting::current();
        $settings->update([...$data, 'updated_by' => $request->user()->id]);
        $this->activity->record('monitor.settings_updated', $settings, 'Updated automated monitoring settings.');

        return back()->with('success', __('Monitoring settings saved.'));
    }

    public function run(SystemMonitor $monitor): RedirectResponse
    {
        $run = $monitor->run();

        return back()->with($run->failure_count > 0 ? 'error' : 'success', $run->failure_count > 0
            ? "Monitoring completed: {$run->failure_count} check(s) need attention."
            : 'Monitoring completed: every check passed.');
    }

    public function recordDeviceTest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'device_tester' => ['required', 'string', 'max:191'],
            'device_details' => ['required', 'string', 'max:191'],
            'device_result' => ['required', Rule::in(['passed', 'failed'])],
            'device_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = MonitorSetting::current();
        $settings->update([
            ...$data,
            'device_tested_at' => now(),
            'updated_by' => $request->user()->id,
        ]);
        $this->activity->record('device.acceptance_recorded', $settings, "Recorded a {$data['device_result']} physical-device acceptance test.", $data);

        return back()->with('success', __('Physical-device acceptance result recorded.'));
    }
}
