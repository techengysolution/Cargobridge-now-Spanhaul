<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InvoiceSummaryResource;
use App\Models\Customer;
use App\Services\ImporterLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * v1 invoices — the money side. In this system a "bill" is a confirmed
 * consolidation and the running account is assembled by
 * ImporterLedgerService, the same arithmetic both desks already see, so the
 * API reports exactly that figure rather than a second, drifting one.
 *
 * Tenancy: importers are filtered to the credential's company before the
 * ledger service is ever asked for them, and a foreign customer code is a
 * plain 404 like an unknown one.
 */
class InvoiceController extends Controller
{
    public function __construct(private readonly ImporterLedgerService $ledger) {}

    /**
     * GET /api/v1/invoices — each of this company's importers with their
     * running account in summary form (billed, paid, refunded, outstanding).
     */
    public function index(Request $request): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');

        $customers = Customer::query()
            ->where('company_id', $credential->company_id)
            ->orderBy('customer_code')
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return InvoiceSummaryResource::collection($customers)->response();
    }

    /**
     * GET /api/v1/invoices/{customerCode} — the full statement for one
     * importer: every bill, payment and refund with a running balance, plus
     * the totals. Optional `from`/`to` (Y-m-d) turn it into a ranged
     * statement with an opening balance, exactly like the downloadable one.
     */
    public function statement(Request $request, string $customer_code): JsonResponse
    {
        $credential = $request->attributes->get('api.credential');

        $customer = Customer::query()
            ->where('company_id', $credential->company_id)
            ->where('customer_code', $customer_code)
            ->first();

        if ($customer === null) {
            throw new NotFoundHttpException();
        }

        $from = $this->dateParam($request, 'from');
        $to = $this->dateParam($request, 'to');

        $statement = $this->ledger->forCustomer($customer, 200, $from, $to);

        return response()->json(['data' => $this->shape($statement)]);
    }

    /**
     * The statement, minus what a customer system does not need: the company
     * branding block and the internal receipt `link` (a portal URL that is
     * not routable outside the app).
     *
     * @param  array<string, mixed>  $statement
     * @return array<string, mixed>
     */
    private function shape(array $statement): array
    {
        $rows = [];
        foreach ($statement['rows'] as $row) {
            $rows[] = [
                'at' => $this->iso($row['at']),
                'kind' => $row['kind'],
                'reference' => $row['reference'],
                'description' => $row['description'],
                'note' => $row['note'],
                'debit' => $row['debit'],
                'credit' => $row['credit'],
                'currency' => $row['currency'],
                'balance' => $row['balance'] ?? null,
            ];
        }

        $period = $statement['period'] === null ? null : [
            'from' => $statement['period']['from']?->toIso8601String(),
            'to' => $statement['period']['to']?->toIso8601String(),
            'opening' => $statement['period']['opening'],
        ];

        return [
            'customer' => [
                'customer_code' => $statement['customer']['customer_code'],
                'name' => $statement['customer']['name'],
                'phone' => $statement['customer']['phone'],
            ],
            'currency' => $statement['currency'],
            'currencies' => $statement['currencies'],
            'rows' => $rows,
            'row_count' => $statement['row_count'],
            'totals' => $statement['totals'],
            'period' => $period,
            'generated_at' => $statement['generated_at']?->toIso8601String(),
        ];
    }

    private function dateParam(Request $request, string $name): ?Carbon
    {
        $value = $request->query($name);

        if ($value === null || $value === '') {
            return null;
        }

        // Strict, library-free: exact Y-m-d shape plus checkdate(), so
        // 2026-02-30 is a 422, not a silent roll-over into March.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $m) !== 1
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                response()->json(['error' => 'invalid_date', 'message' => "'{$name}' must be a date in Y-m-d form."], 422)
            );
        }

        return Carbon::createFromFormat('Y-m-d', (string) $value);
    }

    /** @param  mixed  $value */
    private function iso($value): ?string
    {
        if ($value instanceof Carbon) {
            return $value->toIso8601String();
        }

        return $value === null ? null : Carbon::parse((string) $value)->toIso8601String();
    }
}
