<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Payment;
use App\Models\ShipmentBatch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform reports.
 *
 * Two halves, because they answer different questions:
 *   - Volume: what actually moved, per company, per month.
 *   - Revenue: what is owed, what was collected, who is overdue.
 *
 * Every query here is platform-wide, so the company global scope is bypassed
 * explicitly rather than relying on the owner having no company_id.
 */
class OwnerReportsController extends Controller
{
    private const MAX_MONTHS = 12;

    public function index(Request $request): Response
    {
        $months = min(max((int) $request->query('months', 6), 1), self::MAX_MONTHS);
        $periods = $this->periods($months);

        return Inertia::render('Owner/Reports/Index', [
            'months' => $months,
            'periods' => $periods->map(fn (CarbonImmutable $period) => $period->format('Y-m'))->values(),
            'totals' => $this->totals(),
            'volume' => $this->volume($periods),
            'revenue' => $this->revenue(),
            'generatedAt' => now()->toDateTimeString(),
        ]);
    }

    public function exportVolume(Request $request)
    {
        $months = min(max((int) $request->query('months', 6), 1), self::MAX_MONTHS);
        $periods = $this->periods($months);
        $volume = $this->volume($periods);
        $monthKeys = $periods->map(fn (CarbonImmutable $p) => $p->format('Y-m'))->values();

        $headers = ['Company', 'Plan', 'Status', ...$monthKeys->all(), 'Total in period', 'All time packages'];
        $rows = collect($volume)->map(fn ($row) => [
            $row['name'],
            $row['plan'],
            $row['status'],
            ...$row['packages_by_month'],
            $row['package_total'],
            $row['packages_all_time'],
        ]);

        return $this->csvResponse('volume-'.$months.'m-'.now()->format('Y-m-d').'.csv', $headers, $rows);
    }

    public function exportRevenue(Request $request)
    {
        $revenue = $this->revenue();
        $headers = ['Company', 'Plan', 'Amount', 'Currency', 'Cycle', 'Renews on', 'Billing state', 'Collected this month', 'Collected total'];
        $rows = collect($revenue['companies'])->map(fn ($r) => [
            $r['name'], $r['plan'], $r['amount'], $r['currency'], $r['billing_cycle'], $r['renews_on'] ?? '', $r['status'], $r['collected_this_month'], $r['collected_total'],
        ]);

        return $this->csvResponse('revenue-'.now()->format('Y-m-d').'.csv', $headers, $rows);
    }

    private function csvResponse(string $filename, array $headers, \Illuminate\Support\Collection $rows)
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /** Oldest period first, so tables read left to right in time order. */
    private function periods(int $months): Collection
    {
        return collect(range($months - 1, 0))
            ->map(fn (int $back) => CarbonImmutable::now()->startOfMonth()->subMonthsNoOverflow($back))
            ->values();
    }

    /**
     * SQL expression that renders created_at as YYYY-MM.
     *
     * MySQL and SQLite format dates differently, and this report runs on both
     * (SQLite in tests, MySQL in production), so the expression is chosen from
     * the live connection driver rather than hardcoded.
     */
    private function monthExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";
    }

    private function totals(): array
    {
        return [
            'companies' => Company::count(),
            'active_companies' => Company::where('status', 'active')->count(),
            'importers' => Customer::withoutGlobalScopes()->count(),
            'packages' => Package::withoutGlobalScopes()->count(),
            'shipments' => ShipmentBatch::withoutGlobalScopes()->count(),
            'open_shipments' => ShipmentBatch::withoutGlobalScopes()
                ->whereNotIn('status', ['closed', 'cancelled'])->count(),
        ];
    }

    /**
     * Per-company, per-month counts of packages, shipments and new importers.
     * Grouped in SQL rather than in PHP so a large platform stays cheap.
     */
    private function volume(Collection $periods): array
    {
        $from = $periods->first()->startOfMonth();
        $to = $periods->last()->endOfMonth();

        $month = $this->monthExpression();

        $packageRows = Package::withoutGlobalScopes()
            ->selectRaw("company_id, {$month} as month, count(*) as total")
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('company_id', 'month')
            ->get();

        $shipmentRows = ShipmentBatch::withoutGlobalScopes()
            ->selectRaw("company_id, {$month} as month, count(*) as total")
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('company_id', 'month')
            ->get();

        $importerRows = Customer::withoutGlobalScopes()
            ->selectRaw("company_id, {$month} as month, count(*) as total")
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('company_id', 'month')
            ->get();

        $index = fn (Collection $rows) => $rows
            ->groupBy('company_id')
            ->map(fn (Collection $group) => $group->pluck('total', 'month'));

        $packages = $index($packageRows);
        $shipments = $index($shipmentRows);
        $importers = $index($importerRows);

        $monthKeys = $periods->map(fn (CarbonImmutable $period) => $period->format('Y-m'));

        return Company::query()
            ->withCount(['packages', 'customers'])
            ->orderBy('name')
            ->get()
            ->map(function (Company $company) use ($monthKeys, $packages, $shipments, $importers): array {
                $packageSeries = $monthKeys->map(fn (string $key) => (int) ($packages[$company->id][$key] ?? 0));
                $shipmentSeries = $monthKeys->map(fn (string $key) => (int) ($shipments[$company->id][$key] ?? 0));
                $importerSeries = $monthKeys->map(fn (string $key) => (int) ($importers[$company->id][$key] ?? 0));

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'plan' => $company->plan,
                    'status' => $company->status,
                    'packages_by_month' => $packageSeries->values(),
                    'shipments_by_month' => $shipmentSeries->values(),
                    'importers_by_month' => $importerSeries->values(),
                    'package_total' => (int) $packageSeries->sum(),
                    'shipment_total' => (int) $shipmentSeries->sum(),
                    'importer_total' => (int) $importerSeries->sum(),
                    'packages_all_time' => $company->packages_count,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Money: contracted value, collected to date, collected this month, and a
     * per-company renewal state ordered so the overdue ones surface first.
     */
    private function revenue(): array
    {
        $subscriptions = CompanySubscription::with('company:id,name,plan,status')
            ->get()
            ->filter(fn (CompanySubscription $subscription) => (bool) $subscription->company);

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $companies = $subscriptions->map(function (CompanySubscription $subscription) use ($monthStart, $monthEnd): array {
            $collected = (float) $subscription->company->payments()->where('is_void', false)->sum('amount');
            $thisMonth = (float) $subscription->company->payments()
                ->where('is_void', false)
                ->whereBetween('paid_on', [$monthStart, $monthEnd])
                ->sum('amount');

            return [
                'company_id' => $subscription->company_id,
                'name' => $subscription->company->name,
                'plan' => $subscription->plan,
                'currency' => $subscription->currency,
                'amount' => (float) $subscription->amount,
                'billing_cycle' => $subscription->billing_cycle,
                'renews_on' => $subscription->renews_on?->toDateString(),
                'status' => $subscription->billingStatus(),
                'collected_total' => $collected,
                'collected_this_month' => $thisMonth,
            ];
        });

        // Overdue first, then by renewal date, so the top of the list is the
        // list of phone calls to make.
        $order = ['overdue' => 0, 'due_soon' => 1, 'paid' => 2, 'not_billed' => 3, 'cancelled' => 4];

        $ranked = $companies->sortBy([
            fn ($a, $b) => ($order[$a['status']] ?? 9) <=> ($order[$b['status']] ?? 9),
            fn ($a, $b) => strcmp((string) $a['renews_on'], (string) $b['renews_on']),
        ])->values();

        return [
            'companies' => $ranked->all(),
            'contracted_monthly' => (float) $subscriptions
                ->where('is_active', true)
                ->where('billing_cycle', 'monthly')
                ->sum('amount'),
            'collected_total' => (float) Payment::where('is_void', false)->sum('amount'),
            'collected_this_month' => (float) Payment::where('is_void', false)
                ->whereBetween('paid_on', [$monthStart, $monthEnd])
                ->sum('amount'),
            'overdue_count' => $ranked->where('status', 'overdue')->count(),
            'billed_count' => $subscriptions->count(),
            'currency' => 'USD',  // company billing is contracted in dollars
        ];
    }
}
