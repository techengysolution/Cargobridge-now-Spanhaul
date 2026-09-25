<?php

namespace App\Http\Controllers;

use App\Models\StaffNotification;
use App\Models\StaffNotificationRead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff inbox.
 *
 * The owner's rule is that the company hears about every stage, even the ones
 * the importer is only shown quietly. This is where that lands: one list,
 * newest first, with what has not been opened yet marked.
 */
class StaffAlertController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $read = StaffNotificationRead::where('user_id', $user->id)->pluck('read_at', 'staff_notification_id');

        return Inertia::render('Alerts/Index', [
            'alerts' => StaffNotification::query()
                ->latest('created_at')
                ->latest('id')
                ->paginate(30)
                ->through(fn (StaffNotification $alert) => [
                    'id' => $alert->id,
                    'event_type' => $alert->event_type,
                    'title' => $alert->title,
                    'body' => $alert->body,
                    'link' => $alert->link,
                    'severity' => $alert->severity,
                    'created_at' => optional($alert->created_at)->toIso8601String(),
                    'read' => $read->has($alert->id),
                ]),
            'unreadCount' => StaffNotification::query()->unreadBy($user->id)->count(),
            // The outbound message log lives in the same area of the product;
            // a link keeps it reachable now that the bell points here.
            'canSeeOutboundLog' => $user->isCompanyAdmin(),
        ]);
    }

    /** Mark everything currently unread as read for this person. */
    public function markAllRead(Request $request): RedirectResponse
    {
        $user = $request->user();

        $ids = StaffNotification::query()->unreadBy($user->id)->pluck('id');

        foreach ($ids as $id) {
            StaffNotificationRead::firstOrCreate(
                ['staff_notification_id' => $id, 'user_id' => $user->id],
                ['read_at' => now()],
            );
        }

        return back()->with('success', $ids->count().' alert'.($ids->count() === 1 ? '' : 's').' marked as read.');
    }
}
