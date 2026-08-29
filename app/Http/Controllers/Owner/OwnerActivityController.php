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
}
