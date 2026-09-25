<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Services\ImporterLedgerService;
use App\Support\PackageTotals;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The importer's own paperwork, downloaded from their portal.
 *
 * Same documents the office can print — the bill, the payment receipt and now a
 * running statement — but reached from the importer's side, and scoped to the
 * importer rather than to a signed-in user: the portal recognises people by
 * their phone, in the session, so there is no user to hang a company scope on.
 *
 * The rule that matters: an importer may download their own bill, their own
 * receipt, their own statement — and nothing else. Every route here re-checks
 * that the record belongs to one of the customers this session signed in as,
 * rather than trusting the id in the URL. Those checks have their own tests.
 */
class ImporterDocumentController extends Controller
{
    public function __construct(private readonly ImporterLedgerService $ledger) {}

    /** The bill for one of the importer's own confirmed consolidations. */
    public function bill(Request $request, Consolidation $consolidation): Response
    {
        $customer = $this->ownCustomer($request, $consolidation->customer_id);

        $consolidation->load([
            'packages' => fn ($query) => $query->orderBy('internal_package_id'),
        ]);

        return $this->printable('print.bill', [
            'company' => $customer->company,
            'consolidation' => $consolidation,
            'customer' => $customer,
            'packages' => $consolidation->packages,
            'totals' => PackageTotals::of($consolidation->packages),
            'documentDate' => now(),
            'documentTitle' => 'Your shipping bill',
        ]);
    }

    /** The receipt for a payment the importer made online. */
    public function receipt(Request $request, ImporterPayment $payment): Response
    {
        $customer = $this->ownCustomer($request, $payment->customer_id);

        $payment->load([
            'consolidation:id,company_id,customer_id,reference,charge_amount,amount_paid,currency,status',
        ]);

        return $this->printable('print.receipt', [
            'company' => $customer->company,
            'payment' => $payment,
            'customer' => $customer,
            'consolidation' => $payment->consolidation,
            'documentDate' => now(),
            'documentTitle' => 'Your payment receipt',
        ]);
    }

    /** A running statement: every bill, every payment, and the balance. */
    public function statement(Request $request): Response
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null);

        return $this->printable('print.statement', [
            'company' => $customer->company,
            'customer' => $customer,
            'statement' => $this->ledger->forCustomer($customer->load('company')),
            'documentDate' => now(),
            'documentTitle' => 'Your account statement',
        ]);
    }

    /** The same statement as a file the importer can keep or send to a bank. */
    public function statementCsv(Request $request): StreamedResponse
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null)->load('company');
        $statement = $this->ledger->forCustomer($customer);

        $name = 'statement-'.strtolower((string) ($customer->customer_code ?: 'importer')).'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(
            fn () => print($this->ledger->csv($statement)),
            $name,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * The importer this session signed in as, for the record being asked for.
     *
     * @param  int|null  $subjectId  the customer the record belongs to, or null when the
     *                               caller picks a linked customer explicitly
     */
    private function ownCustomer(Request $request, ?int $subjectId, ?int $explicitId = null): Customer
    {
        /** @var \Illuminate\Support\Collection<int, Customer> $customers */
        $customers = $request->attributes->get('portal_customers')
            ?? collect([$request->attributes->get('customer')])->filter();

        $wanted = $explicitId ?? $subjectId;

        $customer = $wanted !== null
            ? $customers->firstWhere('id', $wanted)
            : $customers->first();

        // Not this importer's document: answer exactly as if it did not exist,
        // so the portal never confirms that somebody else's bill is out there.
        abort_unless($customer, 404);

        return $customer->loadMissing('company');
    }

    /**
     * Render a print view with the same headers the staff paperwork uses. The
     * browser prints it, so there is no PDF service in the path of a document
     * an importer might be waiting for.
     */
    private function printable(string $view, array $data): Response
    {
        return response()->view($view, $data, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
