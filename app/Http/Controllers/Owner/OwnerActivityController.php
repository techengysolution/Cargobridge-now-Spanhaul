<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Company;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Control-panel audit trail: who changed what, and when.
 *
 * Owner actions only. Filterable, because "show me everything" is useless once
 * a few weeks of company edits have accumulated.
 */
class OwnerActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $action = (string) $request->query('action');
        $companyId = (int) $request->query('company');

        $actions = ActivityLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return Inertia::render('Owner/Activity/Index', [
            'entries' => ActivityLog::query()
                ->with(['user:id,name', 'company:id,name'])
                ->when($action !== '', fn ($query) => $query->where('action', $action))
                ->when($companyId > 0, fn ($query) => $query->where('company_id', $companyId))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'filters' => ['action' => $action, 'company' => $companyId ?: null],
            'actions' => $actions,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request)
    {
        $action = (string) $request->query('action');
        $companyId = (int) $request->query('company');

        $entries = ActivityLog::query()
            ->with(['user:id,name', 'company:id,name'])
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($companyId > 0, fn ($q) => $q->where('company_id', $companyId))
            ->latest()
            ->limit(5000)
            ->get();

        $headers = ['Time', 'Action', 'Description', 'Company', 'User', 'Subject type', 'Subject ID'];
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);
        foreach ($entries as $e) {
            fputcsv($handle, [
                $e->created_at?->toDateTimeString(),
                $e->action,
                $e->description,
                $e->company?->name ?? '',
                $e->user?->name ?? '',
                $e->subject_type ?? '',
                $e->subject_id ?? '',
            ]);
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="activity-'.now()->format('Y-m-d').'.csv"',
        ]);
    }
}
