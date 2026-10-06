<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Customer;
use App\Services\ImporterLedgerService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One importer's running account, in summary form: what is billed, what has
 * come in, what is refunded, what is still owed — per currency, so a cedi
 * account and a dollar quote never get added together.
 *
 * The figures come from ImporterLedgerService — the same arithmetic both
 * desks already see — not a second calculation. `limit 0` asks the service
 * for the totals without the rows, which are what the statement endpoint is
 * for.
 *
 * @mixin Customer
 */
class InvoiceSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $statement = app(ImporterLedgerService::class)->forCustomer($this->resource, 0);

        return [
            'customer_code' => $this->customer_code,
            'name' => $this->name,
            'phone' => $this->phone,
            'currency' => $statement['currency'],
            'totals' => $statement['totals'],
        ];
    }
}
