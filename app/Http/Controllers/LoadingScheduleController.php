<?php

namespace App\Http\Controllers;

use App\Models\LoadingSchedule;
use App\Services\CustomerNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LoadingScheduleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Schedules/Index', [
            'schedules' => LoadingSchedule::latest('loading_at')->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        LoadingSchedule::create([...$data, 'company_id' => $request->user()->company_id, 'created_by' => $request->user()->id, 'status' => 'draft']);

        return back()->with('success', __('Loading schedule saved as a draft. Publish it when the dates are confirmed.'));
    }

    public function update(Request $request, LoadingSchedule $loadingSchedule): RedirectResponse
    {
        abort_if(in_array($loadingSchedule->status, ['loading', 'completed', 'cancelled'], true), 422, 'This schedule can no longer be edited.');
        $loadingSchedule->update($this->validated($request, $loadingSchedule));

        return back()->with('success', __('Loading schedule updated. Publish again to notify customers about the revised dates.'));
    }

    public function publish(LoadingSchedule $loadingSchedule, CustomerNotificationService $notifications): RedirectResponse
    {
        abort_if($loadingSchedule->cargo_cutoff_at->isPast(), 422, 'The cargo cutoff must be in the future before publishing.');
        $loadingSchedule->update([
            'status' => 'published',
            'published_at' => now(),
            'notification_version' => $loadingSchedule->notification_version + 1,
        ]);
        $count = $notifications->publishLoadingSchedule($loadingSchedule->fresh());

        return back()->with('success', __('Schedule published. :count customer notification(s) generated.', ['count' => $count]));
    }

    public function cancel(LoadingSchedule $loadingSchedule, CustomerNotificationService $notifications): RedirectResponse
    {
        abort_if($loadingSchedule->status === 'cancelled', 422, 'This loading schedule is already cancelled.');
        abort_if($loadingSchedule->status === 'completed', 422, 'A completed loading schedule cannot be cancelled.');

        $wasPublished = $loadingSchedule->status === 'published' || $loadingSchedule->published_at !== null;
        $loadingSchedule->update(['status' => 'cancelled']);
        $count = $wasPublished ? $notifications->cancelLoadingSchedule($loadingSchedule->fresh()) : 0;

        return back()->with('success', $wasPublished
            ? "Loading schedule cancelled. {$count} original recipient(s) were notified."
            : 'Draft loading schedule cancelled. No customer notification was needed.');
    }

    public function destroy(Request $request, LoadingSchedule $loadingSchedule): RedirectResponse
    {
        abort_unless($loadingSchedule->company_id === $request->user()->company_id, 403);
        abort_if(in_array($loadingSchedule->status, ['loading', 'completed'], true), 422, 'A schedule that is loading or completed cannot be deleted — cancel it instead.');

        $loadingSchedule->delete();

        return back()->with('success', __('Loading schedule deleted.'));
    }

    private function validated(Request $request, ?LoadingSchedule $schedule = null): array
    {
        $companyId = $request->user()->company_id;

        return $request->validate([
            'reference' => ['required', 'string', 'max:50', Rule::unique('loading_schedules')->where('company_id', $companyId)->ignore($schedule?->id)],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'origin' => ['required', 'string', 'max:191'],
            'destination' => ['required', 'string', 'max:191'],
            'cargo_cutoff_at' => ['required', 'date', 'after:now'],
            'loading_at' => ['required', 'date', 'after:cargo_cutoff_at'],
            'estimated_departure_at' => ['nullable', 'date', 'after_or_equal:loading_at'],
            'estimated_arrival_at' => ['nullable', 'date', 'after:estimated_departure_at'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
