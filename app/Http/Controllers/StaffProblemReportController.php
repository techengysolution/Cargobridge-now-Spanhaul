<?php

namespace App\Http\Controllers;

use App\Models\CustomerProblemReply;
use App\Models\CustomerProblemReport;
use App\Services\CustomerNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Importers' problem reports, answered by the office.
 *
 * Until now the report was write-only: an importer could send one and nothing
 * in either portal could read it, let alone answer it. This is the office's side
 * of that conversation (owner's item E, 26 September 2026): the queue, the short
 * thread, and the two buttons that change its state.
 *
 * Scoped to the company the signed-in person works for — CompanyScope on the
 * model does that — so a shipping company's team reads its own importers'
 * reports and never another company's.
 */
class StaffProblemReportController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'open');
        $allowed = [CustomerProblemReport::OPEN, CustomerProblemReport::ANSWERED, CustomerProblemReport::CLOSED];

        $reports = CustomerProblemReport::query()
            ->with([
                'replies.user:id,name',
                'package:id,internal_package_id,courier_tracking_number',
                'customer:id,name,customer_code,phone,company_id',
                'customer.company:id,name',
            ])
            ->when(in_array($status, $allowed, true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Problems/Index', [
            'reports' => [
                'data' => collect($reports->items())->map(fn (CustomerProblemReport $report) => $report->toPortalArray())->all(),
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'total' => $reports->total(),
                'per_page' => $reports->perPage(),
            ],
            'filters' => ['status' => $status],
            'counts' => [
                'open' => CustomerProblemReport::query()->where('status', CustomerProblemReport::OPEN)->count(),
                'answered' => CustomerProblemReport::query()->where('status', CustomerProblemReport::ANSWERED)->count(),
                'closed' => CustomerProblemReport::query()->where('status', CustomerProblemReport::CLOSED)->count(),
            ],
        ]);
    }

    /**
     * The office answers. The importer is told through the same notification
     * machinery as everything else — so if they have asked for a text for
     * "answers to my reports", this is the message they get.
     */
    public function reply(Request $request, CustomerProblemReport $report): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'close' => ['nullable', 'boolean'],
        ]);

        $reply = CustomerProblemReply::create([
            'company_id' => $report->company_id,
            'report_id' => $report->id,
            'author_type' => CustomerProblemReply::AUTHOR_STAFF,
            'user_id' => $request->user()?->id,
            'body' => $data['body'],
        ]);

        $report->forceFill([
            'status' => ($data['close'] ?? false) ? CustomerProblemReport::CLOSED : CustomerProblemReport::ANSWERED,
            'answered_at' => now(),
            'resolved_at' => ($data['close'] ?? false) ? now() : $report->resolved_at,
            'resolution_note' => ($data['close'] ?? false) ? $data['body'] : $report->resolution_note,
            'resolved_by' => ($data['close'] ?? false) ? $request->user()?->id : $report->resolved_by,
        ])->save();

        $report->loadMissing('customer.company');
        if ($report->customer) {
            app(CustomerNotificationService::class)->sendProblemReply($report, $reply);
        }

        return back()->with('success', __('Answer sent to the importer.'));
    }

    /** The office marks it settled without another message. */
    public function close(Request $request, CustomerProblemReport $report): RedirectResponse
    {
        $data = $request->validate([
            'resolution_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $report->forceFill([
            'status' => CustomerProblemReport::CLOSED,
            'resolved_at' => now(),
            'resolution_note' => $data['resolution_note'] ?? $report->resolution_note,
            'resolved_by' => $request->user()?->id,
        ])->save();

        return back()->with('success', __('Report closed.'));
    }

    /** Reopened: the importer came back with more, or the answer missed. */
    public function reopen(Request $request, CustomerProblemReport $report): RedirectResponse
    {
        $report->forceFill([
            'status' => CustomerProblemReport::OPEN,
            'answered_at' => null,
            'resolved_at' => null,
        ])->save();

        return back()->with('success', __('Report reopened.'));
    }
}
