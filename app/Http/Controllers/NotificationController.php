<?php

namespace App\Http\Controllers;

use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(): Response
    {
        $companyId = request()->user()->company_id;

        return Inertia::render('Notifications/Index', [
            'notifications' => Notification::with(['customer:id,name', 'package:id,internal_package_id,courier_tracking_number', 'loadingSchedule:id,reference', 'consolidation:id,reference'])
                ->where('company_id', $companyId)
                ->latest()
                ->paginate(25),
            'health' => [
                'sent' => Notification::where('company_id', $companyId)->where(fn ($q) => $q->whereNotNull('sent_at')->orWhereIn('delivery_status', ['sent', 'delivered', 'read']))->count(),
                'delivered' => Notification::where('company_id', $companyId)->whereIn('delivery_status', ['delivered', 'read'])->count(),
                'failed' => Notification::where('company_id', $companyId)->where('delivery_status', 'failed')->count(),
                'queued' => Notification::where('company_id', $companyId)->where('delivery_status', 'queued')->count(),
            ],
            'isSimulation' => config('services.notifications.simulate', true),
        ]);
    }

    public function retry(Notification $notification): RedirectResponse
    {
        abort_unless($notification->company_id === request()->user()->company_id, 403);

        if ($notification->delivery_status !== 'failed') {
            return back()->with('info', 'Only failed messages can be retried.');
        }

        $notification->update([
            'delivery_status' => 'queued',
            'error_message' => null,
            'attempt_count' => 0,
        ]);

        if (! config('services.notifications.simulate', true)) {
            SendNotificationJob::dispatch($notification->id);
        } else {
            $notification->update([
                'delivery_status' => 'delivered',
                'sent_at' => now(),
                'delivered_at' => now(),
                'attempt_count' => 1,
            ]);
        }

        return back()->with('success', __('Notification queued for retry.'));
    }
}
