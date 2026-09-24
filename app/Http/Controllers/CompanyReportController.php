<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The shipping company's own books, for its own administrators.
 *
 * Four questions an owner asks and could not previously answer from inside the
 * system: how much did we move, how much did we bill, how much did we collect,
 * and who still owes us — and for how long.
 *
 * Everything here is derived from the records the operators already keep, so
 * the report cannot drift from the work: volume comes from received packages,
 * and both billing and collections from the confirmed consolidations — the one
 * place where a bill and its settlement are kept. Nothing is typed in twice and
 * nothing is estimated.
 *
 * Collections deliberately read consolidation.amount_paid rather than the
 * importer_payments table. Most money here is taken by hand — cash, mobile
 * money, a bank transfer — and a manual settlement only ever moves
 * amount_paid; payment rows exist for online checkouts alone. Reading the
 * payment rows would therefore hide every offline cedi and leave the page's own
 * arithmetic wrong (billed minus collected would not equal outstanding).
 */
class CompanyReportController extends Controller
{
    /** Months of history the page offers. */
    private const PERIOD_CHOICES = [3, 6, 12];

    public function index(Request $request): Response
    {
        $company = $request->user()->company;
        $months = $this->months($request);

        return Inertia::render('Reports/Index', [
            'company' => $company->only(['id', 'name']),
            'months' => $months,
            'periodChoices' => self::PERIOD_CHOICES,
            'currency' => $currency = $this->reportCurrency($company),
            'currenciesExcluded' => $this->otherCurrencies($company, $currency),
            'series' => $this->series($company, $months, $currency),
            'summary' => $this->summary($company, $currency),
            'balances' => $this->importerBalances($company, $currency),
            'ageing' => $this->ageing($company, $currency),
        ]);
    }

    /** The same figures as a spreadsheet, for the bookkeeper. */
    public function export(Request $request): StreamedResponse
    {
        $company = $request->user()->company;
        $currency = $this->reportCurrency($company);
        $balances = $this->importerBalances($company, $currency);
        $summary = $this->summary($company, $currency);

        $rows = collect($balances)->map(fn (array $row) => [
            $row['customer_code'],
            $row['name'],
            $row['phone'],
            number_format($row['billed'], 2, '.', ''),
            number_format($row['paid'], 2, '.', ''),
            number_format($row['outstanding'], 2, '.', ''),
            $row['oldest_days'] ?? '',
            $row['last_payment_at'] ?? '',
        ]);

        $rows->push([]);
        $rows->push(['Summary', '', '', number_format($summary['billed'], 2, '.', ''),
            number_format($summary['collected'], 2, '.', ''), number_format($summary['outstanding'], 2, '.', ''), '', '']);

        return $this->csv(
            'importer-balances-'.$company->slug.'-'.now()->format('Y-m-d').'.csv',
            ['Importer code', 'Importer', 'Phone', 'Billed', 'Paid', 'Outstanding', 'Oldest unpaid (days)', 'Last payment'],
            $rows,
        );
    }

    // ------------------------------------------------------------- periods

    private function months(Request $request): int
    {
        $months = (int) $request->integer('months', 6);

        return in_array($months, self::PERIOD_CHOICES, true) ? $months : 6;
    }

    /** @return Collection<int, Carbon> */
    private function periods(int $months): Collection
    {
        return collect(range($months - 1, 0))
            ->map(fn (int $back) => now()->startOfMonth()->subMonthsNoOverflow($back))
            ->values();
    }

    /**
     * The currency the books are reported in.
     *
     * A company bills in one currency in practice. Where more than one appears
     * the most-used one is reported and the others are named on the page rather
     * than silently added together, because adding cedis to dollars produces a
     * number that is simply wrong.
     */
    private function reportCurrency(Company $company): string
    {
        $row = Consolidation::query()
            ->where('company_id', $company->id)
            // 'usage' is a reserved word in MySQL: SQLite accepted it and the
            // test bed said the page was fine while production returned a 500.
            ->selectRaw('currency, count(*) as currency_usage')
            ->groupBy('currency')
            ->orderByDesc('currency_usage')
            ->first();

        return $row?->currency ?: 'GHS';
    }

    /** @return array<int, string> */
    private function otherCurrencies(Company $company, string $currency): array
    {
        return Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', '!=', $currency)
            ->distinct()
            ->pluck('currency')
            ->all();
    }

    // -------------------------------------------------------------- series

    /**
     * Volume and money per month.
     *
     * Volume is dated by when cargo was read in (received_at) and money by when
     * the bill was confirmed, so the two columns answer different questions:
     * "what moved" and "what we charged for".
     *
     * @return array<int, array<string, mixed>>
     */
    private function series(Company $company, int $months, string $currency): array
    {
        $periods = $this->periods($months);
        $from = $periods->first()->copy()->startOfMonth();
        $to = $periods->last()->copy()->endOfMonth();

        $volume = Package::query()
            ->where('company_id', $company->id)
            ->whereBetween('received_at', [$from, $to])
            ->selectRaw($this->monthExpression('received_at').' as period')
            ->selectRaw('count(*) as packages')
            ->selectRaw('coalesce(sum(received_quantity), 0) as cartons')
            ->selectRaw('coalesce(sum(actual_weight), 0) as weight')
            ->selectRaw('coalesce(sum('.Package::volumeExpression().'), 0) as cbm')
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        $billed = Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('status', 'confirmed')
            ->whereBetween('confirmed_at', [$from, $to])
            ->selectRaw($this->monthExpression('confirmed_at').' as period')
            ->selectRaw('count(*) as bills')
            ->selectRaw('coalesce(sum(coalesce(charge_amount, total_cbm * coalesce(rate_per_cbm, 0))), 0) as amount')
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        // Collections sit against the month the bill belongs to, so a month's
        // row reads as "this is what we billed then, and this is how much of it
        // has come in since" — which is what a company chasing money wants to
        // see. Amounts already exclude refunds, because a refund takes the money
        // back out of amount_paid.
        $collected = Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('status', 'confirmed')
            ->where('amount_paid', '>', 0)
            ->whereBetween('confirmed_at', [$from, $to])
            ->selectRaw($this->monthExpression('confirmed_at').' as period')
            ->selectRaw('count(*) as payments')
            ->selectRaw('coalesce(sum(amount_paid), 0) as amount')
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        return $periods->map(function (Carbon $start) use ($volume, $billed, $collected): array {
            $key = $start->format('Y-m');
            $v = $volume->get($key);
            $b = $billed->get($key);
            $c = $collected->get($key);

            return [
                'period' => $key,
                'label' => $start->format('M Y'),
                'packages' => (int) ($v->packages ?? 0),
                'cartons' => (int) ($v->cartons ?? 0),
                'weight' => round((float) ($v->weight ?? 0), 2),
                'cbm' => round((float) ($v->cbm ?? 0), 3),
                'bills' => (int) ($b->bills ?? 0),
                'billed' => round((float) ($b->amount ?? 0), 2),
                'collected' => round((float) ($c->amount ?? 0), 2),
            ];
        })->all();
    }

    // ------------------------------------------------------------- summary

    /** @return array<string, mixed> */
    private function summary(Company $company, string $currency): array
    {
        $billed = (float) (Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('status', 'confirmed')
            ->selectRaw('coalesce(sum(coalesce(charge_amount, total_cbm * coalesce(rate_per_cbm, 0))), 0) as total')
            ->first()?->total ?? 0);

        $outstanding = (float) (Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('status', '!=', 'draft')
            ->selectRaw('coalesce(sum(coalesce(charge_amount, total_cbm * coalesce(rate_per_cbm, 0)) - amount_paid), 0) as total')
            ->first()?->total ?? 0);

        // Money actually received for the bills of this company, whichever way
        // it arrived. Refunds are already out of amount_paid, so this figure,
        // billed minus this, and outstanding always agree.
        $collected = (float) (Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('status', 'confirmed')
            ->selectRaw('coalesce(sum(amount_paid), 0) as total')
            ->first()?->total ?? 0);

        $owing = Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('status', '!=', 'draft')
            ->whereRaw('coalesce(charge_amount, total_cbm * coalesce(rate_per_cbm, 0)) - amount_paid > 0.009')
            ->distinct()
            ->count('customer_id');

        return [
            'currency' => $currency,
            'billed' => round($billed, 2),
            'collected' => round($collected, 2),
            'outstanding' => round(max(0, $outstanding), 2),
            'importersOwing' => $owing,
        ];
    }

    // ------------------------------------------------------------ balances

    /**
     * What each importer owes, oldest debt first — the collection list.
     *
     * Only importers with money outstanding are listed, because a row of zeroes
     * is not information. The age is counted from when the bill was issued
     * (or confirmed), which is when the importer was told they owed it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function importerBalances(Company $company, string $currency): array
    {
        $rows = Consolidation::query()
            ->where('consolidations.company_id', $company->id)
            ->where('consolidations.currency', $currency)
            ->where('consolidations.status', '!=', 'draft')
            ->join('customers', 'customers.id', '=', 'consolidations.customer_id')
            ->groupBy('customers.id', 'customers.name', 'customers.customer_code', 'customers.phone', 'customers.shipping_mark')
            ->havingRaw('coalesce(sum(coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0)) - consolidations.amount_paid), 0) > 0.009')
            ->orderByRaw('coalesce(sum(coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0)) - consolidations.amount_paid), 0) desc')
            ->selectRaw('customers.id as customer_id, customers.name, customers.customer_code, customers.phone, customers.shipping_mark')
            ->selectRaw('coalesce(sum(coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0))), 0) as billed')
            ->selectRaw('coalesce(sum(consolidations.amount_paid), 0) as paid')
            ->selectRaw('coalesce(sum(coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0)) - consolidations.amount_paid), 0) as outstanding')
            ->selectRaw('count(*) as bills')
            ->get();

        $lastPayments = ImporterPayment::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->whereIn('status', ['success', 'part_refunded', 'refunded'])
            ->selectRaw('customer_id, max(coalesce(paid_at, created_at)) as last_payment_at')
            ->groupBy('customer_id')
            ->pluck('last_payment_at', 'customer_id');

        // Money taken at the counter leaves no online payment row, so a bill
        // settled that way would otherwise show no last-payment date at all.
        // The bill itself records the day it was settled, so read that as well
        // and keep whichever date is the later of the two.
        Consolidation::query()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->where('amount_paid', '>', 0)
            ->whereNotNull('paid_at')
            ->selectRaw('customer_id, max(paid_at) as last_payment_at')
            ->groupBy('customer_id')
            ->pluck('last_payment_at', 'customer_id')
            ->each(function ($settledAt, $customerId) use ($lastPayments): void {
                $known = $lastPayments->get($customerId);
                if (! $known || Carbon::parse($settledAt)->greaterThan(Carbon::parse($known))) {
                    $lastPayments->put($customerId, $settledAt);
                }
            });

        $oldest = $this->oldestUnpaidDays($company, $currency);

        return $rows->map(fn ($row) => [
            'customer_id' => (int) $row->customer_id,
            'customer_code' => (string) $row->customer_code,
            'name' => (string) $row->name,
            'phone' => (string) $row->phone,
            'shipping_mark' => (string) ($row->shipping_mark ?? ''),
            'bills' => (int) $row->bills,
            'billed' => round((float) $row->billed, 2),
            'paid' => round((float) $row->paid, 2),
            'outstanding' => round((float) $row->outstanding, 2),
            'oldest_days' => $oldest[(int) $row->customer_id] ?? null,
            'last_payment_at' => $lastPayments->get($row->customer_id),
        ])->all();
    }

    /**
     * How long each importer's oldest unpaid bill has been waiting.
     *
     * @return array<int, int>
     */
    private function oldestUnpaidDays(Company $company, string $currency): array
    {
        // COALESCE over two date columns: a bill counts as issued when it was
        // sent, or when it was confirmed if it was never sent by SMS.
        $issued = 'coalesce(consolidations.bill_sent_at, consolidations.confirmed_at, consolidations.created_at)';

        return Consolidation::query()
            ->where('consolidations.company_id', $company->id)
            ->where('consolidations.currency', $currency)
            ->where('consolidations.status', '!=', 'draft')
            ->whereRaw('coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0)) - consolidations.amount_paid > 0.009')
            ->selectRaw('consolidations.customer_id, min('.$issued.') as oldest_at')
            ->groupBy('consolidations.customer_id')
            ->pluck('oldest_at', 'customer_id')
            ->map(fn ($date) => $date ? max(0, (int) Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay())) : null)
            ->all();
    }

    // -------------------------------------------------------------- ageing

    /**
     * Outstanding money by how long it has been outstanding.
     *
     * The buckets are the ones a freight office already thinks in: within the
     * month, then 30/60/90 day bands, then anything older — which is the column
     * that actually needs a phone call.
     *
     * @return array<int, array{bucket: string, amount: float, bills: int, importers: int}>
     */
    private function ageing(Company $company, string $currency): array
    {
        $issued = 'coalesce(consolidations.bill_sent_at, consolidations.confirmed_at, consolidations.created_at)';

        $rows = Consolidation::query()
            ->where('consolidations.company_id', $company->id)
            ->where('consolidations.currency', $currency)
            ->where('consolidations.status', '!=', 'draft')
            ->whereRaw('coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0)) - consolidations.amount_paid > 0.009')
            ->selectRaw("{$issued} as issued_at, consolidations.customer_id")
            ->selectRaw('coalesce(consolidations.charge_amount, consolidations.total_cbm * coalesce(consolidations.rate_per_cbm, 0)) - consolidations.amount_paid as outstanding')
            ->get();

        $buckets = [
            ['bucket' => '0–30 days', 'amount' => 0.0, 'bills' => 0, 'importers' => []],
            ['bucket' => '31–60 days', 'amount' => 0.0, 'bills' => 0, 'importers' => []],
            ['bucket' => '61–90 days', 'amount' => 0.0, 'bills' => 0, 'importers' => []],
            ['bucket' => 'Over 90 days', 'amount' => 0.0, 'bills' => 0, 'importers' => []],
        ];

        foreach ($rows as $row) {
            $days = $row->issued_at ? (int) Carbon::parse($row->issued_at)->startOfDay()->diffInDays(now()->startOfDay()) : 0;
            $index = match (true) {
                $days <= 30 => 0,
                $days <= 60 => 1,
                $days <= 90 => 2,
                default => 3,
            };

            $buckets[$index]['amount'] = round($buckets[$index]['amount'] + (float) $row->outstanding, 2);
            $buckets[$index]['bills']++;
            $buckets[$index]['importers'][(int) $row->customer_id] = true;
        }

        return array_map(function (array $bucket): array {
            $bucket['importers'] = count($bucket['importers']);

            return $bucket;
        }, $buckets);
    }

    // -------------------------------------------------------------- shared

    /**
     * SQL that renders a date column as YYYY-MM on whichever database is
     * actually connected (SQLite in tests, MySQL in production).
     */
    private function monthExpression(string $column = 'created_at'): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    private function csv(string $filename, array $headers, Collection $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
