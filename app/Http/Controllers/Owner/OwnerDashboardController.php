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

    /**
     * Delivery is judged over the same window as SystemMonitor's notification
     * check (config/monitoring.php), so the tile, the health panel and the
     * monitoring page can never disagree about the same day's failures.
     */
    private function notificationWindowHours(): int
    {
        return max(1, (int) config('monitoring.notification_window_hours', 24));
    }

    public function __invoke(): Response
    {
        // Failures inside the shared window (older ones stay in the
        // Notifications log, where they can still be retried).
        $failedNotifications = \App\Models\Notification::where('delivery_status', 'failed')
            ->where('created_at', '>=', now()->subHours($this->notificationWindowHours()))
            ->count();
        $queuedNotifications = \App\Models\Notification::where('delivery_status', 'queued')->count();
        $collectedThisMonth = \App\Models\Payment::where('is_void', false)
            ->whereBetween('paid_on', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->sum('amount');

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
                'failed_notifications' => $failedNotifications,
                'queued_notifications' => $queuedNotifications,
                'collected_this_month' => (float) $collectedThisMonth,
                'new_enquiries' => \App\Models\SalesEnquiry::where('status', 'new')->count(),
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

        // SMS gateway (Arkesel) - critical for Ghana
        $smsConfigured = false;
        try {
            $smsConfigured = app(\App\Services\SmsGatewayService::class)->configured();
        } catch (Throwable) {
            $smsConfigured = false;
        }
        $checks[] = [
            'label' => 'SMS gateway (Arkesel)',
            'ok' => $smsConfigured,
            'warning' => ! $smsConfigured,
            'detail' => $smsConfigured ? 'API key set, sender '.config('services.sms.sender_id') : 'ARKESEL_API_KEY missing — SMS will queue but not send',
        ];

        // Paystack
        $paystackConfigured = false;
        try {
            $paystackConfigured = app(\App\Services\PaystackService::class)->configured();
        } catch (Throwable) {
            $paystackConfigured = false;
        }
        $checks[] = [
            'label' => 'Paystack payments',
            'ok' => true,
            'warning' => ! $paystackConfigured,
            'detail' => $paystackConfigured ? 'Secret key set, mode '.app(\App\Services\PaystackService::class)->mode() : 'Not configured — companies cannot accept online payments',
        ];

        // The owner's decision of 30 Aug 2026: updates travel in the app for
        // now and WhatsApp is linked later. Neither the missing link nor the
        // in-app mode is therefore a fault — they are the normal state.
        $checks[] = [
            'label' => 'WhatsApp link',
            'ok' => true,
            'warning' => false,
            'detail' => $configured ? 'Credentials saved — complete the WhatsApp launch gates' : 'Not linked yet — updates use the app + SMS',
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
            'warning' => $failed > 0,
            'detail' => $failed === 0 ? 'None' : "{$failed} needing attention — check monitoring page",
        ];

        $windowHours = $this->notificationWindowHours();
        $failedNotifs = 0;
        try {
            $failedNotifs = \App\Models\Notification::where('delivery_status', 'failed')
                ->where('created_at', '>=', now()->subHours($windowHours))
                ->count();
        } catch (Throwable) {
            $failedNotifs = 0;
        }
        $checks[] = [
            'label' => 'Failed notifications',
            'ok' => $failedNotifs === 0,
            'warning' => $failedNotifs > 0,
            // The window is named in the copy, so the panel's number and the
            // Notifications log's total can be read as the different questions
            // they are.
            'detail' => $failedNotifs === 0
                ? "None in the last {$windowHours} hours"
                : "{$failedNotifs} failed in the last {$windowHours} hours — retry in Notifications log",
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
