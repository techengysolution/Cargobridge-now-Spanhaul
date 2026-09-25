<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Notification;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform-wide notification log for owner.
 * Lets owner see delivery health per company, retry failures, and understand
 * how importers receive messages across all tenants.
 */
class OwnerNotificationsController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = (int) $request->query('company');
        $status = (string) $request->query('status');
        $channel = (string) $request->query('channel');

        $query = Notification::withoutGlobalScopes()
            ->with(['company:id,name', 'customer:id,name', 'package:id,internal_package_id,courier_tracking_number'])
            ->when($companyId > 0, fn ($q) => $q->where('company_id', $companyId))
            ->when(in_array($status, ['queued', 'sent', 'delivered', 'read', 'failed'], true), fn ($q) => $q->where('delivery_status', $status))
            ->when(in_array($channel, ['sms', 'whatsapp', 'app', 'email'], true), fn ($q) => $q->where('channel', $channel))
            ->latest();

        $notifications = $query->paginate(30)->withQueryString();

        $totals = [
            'all' => Notification::withoutGlobalScopes()->count(),
            'failed' => Notification::withoutGlobalScopes()->where('delivery_status', 'failed')->count(),
            'queued' => Notification::withoutGlobalScopes()->where('delivery_status', 'queued')->count(),
            'delivered_24h' => Notification::withoutGlobalScopes()->where('created_at', '>=', now()->subDay())->whereIn('delivery_status', ['delivered', 'read'])->count(),
            'by_channel' => Notification::withoutGlobalScopes()->selectRaw('channel, count(*) as total')->groupBy('channel')->pluck('total', 'channel'),
            'by_company' => Notification::withoutGlobalScopes()->selectRaw('company_id, count(*) as total')->groupBy('company_id')->get()->mapWithKeys(fn ($row) => [$row->company_id => $row->total]),
        ];

        return Inertia::render('Owner/Notifications/Index', [
            'notifications' => $notifications,
            'filters' => ['company' => $companyId ?: null, 'status' => $status ?: null, 'channel' => $channel ?: null],
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'totals' => $totals,
        ]);
    }

    public function __invoke(Request $request): Response
    {
        return $this->index($request);
    }

    public function retry(Request $request)
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'status' => ['nullable', 'in:failed,queued'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $companyId = $data['company_id'] ?? (int) $request->query('company');
        $status = $data['status'] ?? (string) $request->query('status') ?: 'failed';
        $limit = $data['limit'] ?? 20;

        $query = Notification::withoutGlobalScopes()
            ->when($companyId > 0, fn ($q) => $q->where('company_id', $companyId))
            ->where('delivery_status', $status)
            ->latest()
            ->limit($limit);

        $notifications = $query->get();
        $retried = 0;

        foreach ($notifications as $notification) {
            try {
                // Reuse existing retry logic: dispatch job if not simulation
                if (config('services.notifications.simulate')) {
                    $notification->update(['delivery_status' => 'delivered', 'delivered_at' => now(), 'error_message' => null]);
                } else {
                    \App\Jobs\SendNotificationJob::dispatch($notification)->onQueue('notifications');
                    $notification->update(['delivery_status' => 'queued', 'error_message' => null]);
                }
                $retried++;
            } catch (\Throwable $e) {
                // skip failed retry
            }
        }

        return back()->with('success', "Retried {$retried} notification(s) with status {$status}".($companyId ? " for company #{$companyId}" : "").".");
    }

    public function retryOne(Notification $notification)
    {
        $notification = Notification::withoutGlobalScopes()->findOrFail($notification->id);

        if (config('services.notifications.simulate')) {
            $notification->update(['delivery_status' => 'delivered', 'delivered_at' => now(), 'error_message' => null]);
        } else {
            \App\Jobs\SendNotificationJob::dispatch($notification)->onQueue('notifications');
            $notification->update(['delivery_status' => 'queued', 'error_message' => null]);
        }

        return back()->with('success', __('Notification queued for retry.'));
    }
}
