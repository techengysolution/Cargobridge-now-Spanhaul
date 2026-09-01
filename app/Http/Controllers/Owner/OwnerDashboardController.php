<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Customer;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Services\WhatsAppCloudService;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OwnerDashboardController extends Controller
{
    /** A queue job older than this means the scheduler is not draining it. */
    private const QUEUE_STALE_SECONDS = 900;

    public function __invoke(): Response
    {
        return Inertia::render('Owner/Dashboard', [
            'metrics' => [
                'companies' => Company::count(),
                'active_companies' => Company::where('status', 'active')->count(),
                'staff' => User::whereNotNull('company_id')->count(),
                'customers' => Customer::withoutGlobalScopes()->count(),
                'packages' => Package::withoutGlobalScopes()->count(),
                'active_shipments' => ShipmentBatch::withoutGlobalScopes()->whereNotIn('status', ['closed', 'cancelled'])->count(),
                'overdue_accounts' => CompanySubscription::with('company.payments')
                    ->get()
                    ->filter(fn (CompanySubscription $subscription) => $subscription->billingStatus() === 'overdue')
                    ->count(),
            ],
            'companies' => Company::withCount(['users', 'customers', 'packages'])
                ->with('subscription:id,company_id,amount,currency,renews_on,is_active')
                ->orderBy('name')
                ->limit(8)
                ->get(),
            'recentPackages' => Package::withoutGlobalScopes()->with(['company:id,name', 'customer:id,name'])
                ->latest()->limit(8)->get(),
            'recentActivity' => ActivityLog::with(['user:id,name', 'company:id,name'])
                ->latest()->limit(6)->get(),
            'health' => $this->health(),
        ]);
    }

    /**
     * Real production status, measured rather than asserted.
     *
     * The previous version of this panel was hardcoded to "Operational", which
     * meant it reported a healthy platform while WhatsApp was paused or the
     * queue had stopped draining.
     */
    private function health(): array
    {
        $checks = [];

        // Database reachability.
        try {
            DB::connection()->getPdo();
            $checks[] = ['label' => 'Database connection', 'ok' => true, 'warning' => false, 'detail' => 'Reachable'];
        } catch (Throwable $exception) {
            $checks[] = ['label' => 'Database connection', 'ok' => false, 'warning' => false, 'detail' => 'Not reachable'];
        }

        // WhatsApp credentials and delivery mode.
        $configured = false;
        try {
            $configured = app(WhatsAppCloudService::class)->configured();
        } catch (Throwable) {
            $configured = false;
        }
        $simulating = (bool) config('services.notifications.simulate');

        // The owner's decision of 30 Aug 2026: updates travel in the app for
        // now and WhatsApp is linked later. Neither the missing link nor the
        // in-app mode is therefore a fault — they are the normal state.
        $checks[] = [
            'label' => 'WhatsApp link',
            'ok' => true,
            'warning' => false,
            'detail' => $configured ? 'Credentials saved — complete the WhatsApp launch gates' : 'Not linked yet — updates use the app',
        ];
        $checks[] = [
            'label' => 'Updates channel',
            'ok' => true,
            'warning' => false,
            'detail' => $simulating ? 'In the app for now; WhatsApp can be linked later' : 'WhatsApp live',
        ];
        $otpPreview = (bool) config('services.customer_portal.preview_code');
        $checks[] = [
            'label' => 'Login codes',
            // Codes shown in the app are the intended sign-in while the app
            // is the channel. They only become a problem once WhatsApp is
            // live and codes should move to messages.
            'ok' => ! ($otpPreview && ! $simulating),
            'warning' => $otpPreview && ! $simulating,
            'detail' => $simulating
                ? 'Shown in the app — normal until WhatsApp is linked'
                : ($otpPreview ? 'Still on screen although WhatsApp is live — switch preview off' : 'Sent by message'),
        ];

        // Queue backlog: a stale pending job means the scheduler is not running.
        $oldestPending = null;
        try {
            $oldestPending = DB::table('jobs')->min('created_at');
        } catch (Throwable) {
            $oldestPending = null;
        }

        if ($oldestPending === null) {
            $checks[] = ['label' => 'Notification queue', 'ok' => true, 'warning' => false, 'detail' => 'Empty'];
        } else {
            $age = now()->timestamp - (int) $oldestPending;
            $stale = $age > self::QUEUE_STALE_SECONDS;
            $checks[] = [
                'label' => 'Notification queue',
                'ok' => ! $stale,
                // A stuck queue is a fault to fix, not a decision to make, so
                // it must count as a failure or the panel reads "needs a
                // decision" while notifications silently stop going out.
                'warning' => false,
                'detail' => $stale
                    ? 'Jobs waiting '.now()->createFromTimestamp((int) $oldestPending)->diffForHumans().' — check the cron job'
                    : 'Draining normally',
            ];
        }

        $failed = 0;
        try {
            $failed = (int) DB::table('failed_jobs')->count();
        } catch (Throwable) {
            $failed = 0;
        }
        $checks[] = [
            'label' => 'Failed jobs',
            'ok' => $failed === 0,
            'warning' => false,
            'detail' => $failed === 0 ? 'None' : "{$failed} needing attention",
        ];

        $failing = collect($checks)->where('ok', false)->where('warning', false)->count();
        $warning = collect($checks)->where('warning', true)->count();

        return [
            'checks' => $checks,
            'state' => $failing > 0 ? 'attention' : ($warning > 0 ? 'warning' : 'operational'),
            'summary' => $failing > 0
                ? "{$failing} check".($failing === 1 ? ' needs' : 's need').' attention'
                : ($warning > 0
                    ? "{$warning} check".($warning === 1 ? ' needs' : 's need').' a decision'
                    : 'All checks passing'),
        ];
    }
}
