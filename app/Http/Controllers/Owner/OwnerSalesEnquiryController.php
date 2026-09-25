<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SalesEnquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OwnerSalesEnquiryController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(SalesEnquiry::STATUSES)],
        ]);

        $query = SalesEnquiry::query()
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)).'%';
                $query->where(function ($query) use ($like): void {
                    $query->where('company_name', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('work_email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('utm_source', 'like', $like)
                        ->orWhere('utm_campaign', 'like', $like);
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status));

        $counts = SalesEnquiry::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return Inertia::render('Owner/SalesEnquiries/Index', [
            'enquiries' => $query->latest()->paginate(20)->withQueryString(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'counts' => collect(SalesEnquiry::STATUSES)
                ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)]),
            'statuses' => SalesEnquiry::STATUSES,
        ]);
    }

    public function update(Request $request, SalesEnquiry $salesEnquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(SalesEnquiry::STATUSES)],
            'owner_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $previousStatus = $salesEnquiry->status;
        $salesEnquiry->fill($validated);

        if ($previousStatus !== $validated['status'] && in_array($validated['status'], ['contacted', 'qualified', 'won'], true)) {
            $salesEnquiry->contacted_at ??= now();
        }

        $salesEnquiry->closed_at = in_array($validated['status'], ['won', 'not_a_fit'], true)
            ? ($salesEnquiry->closed_at ?? now())
            : null;
        $salesEnquiry->save();

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'sales_enquiry.updated',
            'subject_type' => SalesEnquiry::class,
            'subject_id' => $salesEnquiry->id,
            'description' => "Sales enquiry for {$salesEnquiry->company_name}: {$previousStatus} to {$salesEnquiry->status}",
        ]);

        return back()->with('success', __('Sales enquiry updated.'));
    }
}
