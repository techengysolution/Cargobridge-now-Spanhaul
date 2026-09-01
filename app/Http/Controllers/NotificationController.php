<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Notifications/Index', [
            'notifications' => Notification::with(['customer:id,name', 'package:id,internal_package_id', 'loadingSchedule:id,reference', 'consolidation:id,reference'])->latest()->paginate(25),
            'health' => [
                'sent' => Notification::whereNotNull('sent_at')->count(),
                'delivered' => Notification::whereIn('delivery_status', ['delivered', 'read'])->count(),
                'failed' => Notification::where('delivery_status', 'failed')->count(),
            ],
        ]);
    }

    public function retry(Notification $notification): RedirectResponse
    {
        $notification->update(['delivery_status' => 'delivered', 'attempt_count' => $notification->attempt_count + 1, 'error_message' => null, 'sent_at' => now(), 'delivered_at' => now()]);

        return back()->with('success', 'Notification retried successfully.');
    }
}
