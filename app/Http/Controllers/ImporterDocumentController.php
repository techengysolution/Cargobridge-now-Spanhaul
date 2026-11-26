<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use App\Services\ImporterLedgerService;
use App\Services\LandedCostService;
use App\Services\DocumentPdf;
use App\Support\BillContents;
use App\Support\DeliveryNoteContents;
use App\Support\PackageTotals;
use App\Support\PodContents;
use App\Support\WaybillContents;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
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

        /* The same contents the office prints, from one place: this door and
           the staff door feed the same view, and they must never disagree
           about what a bill says. */
        return $this->printable('print.bill', BillContents::for(
            $customer->company,
            $consolidation,
            $customer,
        ) + [
            'documentDate' => now(),
            'documentTitle' => 'Your shipping bill',
        ]);
    }

    /** The proof of delivery for one of the importer's own shipments. */
    public function pod(Request $request, Consolidation $consolidation): Response
    {
        return $this->printable('print.pod', $this->documentData($request, $consolidation, 'pod'));
    }

    /** The delivery note for one of the importer's own shipments. */
    public function deliveryNote(Request $request, Consolidation $consolidation): Response
    {
        return $this->printable('print.delivery-note', $this->documentData($request, $consolidation, 'delivery-note'));
    }

    /** The waybill for one of the importer's own shipments. */
    public function waybill(Request $request, Consolidation $consolidation): Response
    {
        return $this->printable('print.waybill', $this->documentData($request, $consolidation, 'waybill'));
    }

    /**
     * The same four documents as a PDF.
     *
     * The owner asked for both: printable from the office, and a file the
     * importer can keep or forward. One presenter feeds both, so the paper and
     * the file cannot say different things about the same shipment.
     */
    public function billPdf(Request $request, Consolidation $consolidation): Response
    {
        $customer = $this->ownCustomer($request, $consolidation->customer_id);
        $data = BillContents::for(
            $customer->company,
            $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark'),
            $customer,
        ) + [
            'documentTitle' => 'Your shipping bill',
            'documentNumber' => (string) $consolidation->reference,
            'documentDate' => now(),
        ];

        return $this->pdf('pdf.bill', $data, 'Bill-'.$consolidation->reference.'.pdf');
    }

    public function podPdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->documentData($request, $consolidation, 'pod');

        return $this->pdf('pdf.pod', $data, 'Proof-of-delivery-'.$consolidation->reference.'.pdf');
    }

    public function deliveryNotePdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->documentData($request, $consolidation, 'delivery-note');

        return $this->pdf('pdf.delivery-note', $data, 'Delivery-note-'.$consolidation->reference.'.pdf');
    }

    public function waybillPdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->documentData($request, $consolidation, 'waybill');

        return $this->pdf('pdf.waybill', $data, 'Waybill-'.$consolidation->reference.'.pdf');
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

    /**
     * A running statement: every bill, every payment, and the balance.
     *
     * `?from=` and `?to=` narrow it to a period, and a narrowed statement still
     * balances — the ledger opens with the balance brought forward. Invalid or
     * reversed dates are corrected rather than refused, because the thing an
     * importer wants from this page is their paperwork, not a validation lesson.
     */
    public function statement(Request $request): Response
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null);
        [$from, $to] = $this->period($request);

        return $this->printable('print.statement', [
            'company' => $customer->company,
            'customer' => $customer,
            'statement' => $this->ledger->forCustomer($customer->load('company'), 200, $from, $to),
            'documentDate' => now(),
            'documentTitle' => 'Your account statement',
        ]);
    }

    /** The same statement as a file the importer can keep or send to a bank. */
    public function statementCsv(Request $request): StreamedResponse
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null)->load('company');
        [$from, $to] = $this->period($request);
        $statement = $this->ledger->forCustomer($customer, 200, $from, $to);

        $name = 'statement-'.strtolower((string) ($customer->customer_code ?: 'importer')).'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(
            fn () => print($this->ledger->csv($statement)),
            $name,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * The receipts for a period, on one printable sheet — the bundle an
     * accountant or a bank asks for. Each payment keeps the reference its own
     * receipt carries, so a line here and a receipt there are the same document.
     */
    public function receipts(Request $request): Response
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null)->load('company');
        [$from, $to] = $this->period($request);

        return $this->printable('print.receipts', [
            'company' => $customer->company,
            'customer' => $customer,
            'payments' => $this->paymentsInPeriod($customer, $from, $to),
            'period' => ['from' => $from, 'to' => $to],
            'documentDate' => now(),
            'documentTitle' => 'Your receipts',
        ]);
    }

    /** The same receipts as a spreadsheet file. */
    public function receiptsCsv(Request $request): StreamedResponse
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null)->load('company');
        [$from, $to] = $this->period($request);

        $rows = $this->paymentsInPeriod($customer, $from, $to);
        $company = $customer->company;
        $name = 'receipts-'.strtolower((string) ($customer->customer_code ?: 'importer')).'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows, $customer, $company, $from, $to): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Receipts', $company?->name ?? '', $customer->name], ',', '"', '');
            fputcsv($out, ['Period', $from?->format('Y-m-d') ?? 'the beginning', 'to', $to?->format('Y-m-d') ?? 'today'], ',', '"', '');
            fputcsv($out, [], ',', '"', '');
            fputcsv($out, ['Date', 'Receipt reference', 'Bill', 'Amount', 'Currency', 'Gateway reference'], ',', '"', '');

            foreach ($rows as $payment) {
                fputcsv($out, [
                    ($payment->paid_at ?? $payment->created_at)?->format('Y-m-d H:i'),
                    $payment->reference,
                    $payment->consolidation?->reference ?? '',
                    number_format((float) $payment->amount, 2, '.', ''),
                    strtoupper((string) $payment->currency),
                    (string) $payment->provider_reference,
                ], ',', '"', '');
            }

            fputcsv($out, [], ',', '"', '');
            fputcsv($out, ['Total received', number_format($rows->sum(fn ($payment) => (float) $payment->amount), 2, '.', '')], ',', '"', '');
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The card an importer hands to their supplier: their own shipping mark,
     * the China warehouse address and the phone number, on one page.
     */
    public function supplierCard(Request $request): Response
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null)->load('company');
        $company = $customer->company;
        $requested = strtolower((string) $request->query('method', 'all'));
        $method = match ($requested) {
            'air' => 'air',
            'sea' => $company->hasSeparateSeaWarehouse() ? 'sea' : 'all',
            default => 'all',
        };
        $title = match ($method) {
            'air' => 'Air cargo supplier card',
            'sea' => 'Sea cargo supplier card',
            default => 'Supplier card',
        };

        return $this->printable('print.supplier-card', [
            'company' => $company,
            'customer' => $customer,
            'method' => $method,
            'documentDate' => now(),
            'documentTitle' => $title,
        ]);
    }

    /**
     * The cost estimate on paper (owner's item G). The same arithmetic as the
     * portal's calculator, with the parameters in the query string, so a page
     * the importer can print, save or send to a partner carries exactly the
     * numbers they were looking at on screen.
     */
    public function estimate(Request $request): Response
    {
        $customer = $this->ownCustomer($request, null, $request->integer('customer_id') ?: null)->load('company');

        $method = $request->query('method') === 'air' ? 'air' : 'sea';
        $cbm = max(0.0, (float) $request->query('cbm', 1));
        $weight = max(0.0, (float) $request->query('weight', 0));
        $value = max(0.0, (float) $request->query('value', 0));
        $currency = strtoupper((string) $request->query('currency', 'GHS')) === 'USD' ? 'USD' : 'GHS';

        return $this->printable('print.estimate', [
            'company' => $customer->company,
            'customer' => $customer,
            'estimate' => app(LandedCostService::class)->estimate($customer->company, $method, $cbm, $weight, $value, $currency),
            'documentDate' => now(),
            'documentTitle' => 'Cost estimate',
        ]);
    }

    /**
     * The importer's records page: the statement on screen, the receipts in the
     * same period, and every download in one place, so nobody has to ask the
     * office for a piece of paper the system already has.
     */
    public function index(Request $request): InertiaResponse
    {
        // The one phone rule the rest of the portal reads by: whatever phone
        // signed in, these are that phone's own accounts and nobody else's.
        $customers = Customer::forPortalPhone((string) $request->session()->get('customer_phone_digits'))->get();

        abort_unless($customers->isNotEmpty(), 404);

        $selected = $customers->firstWhere('id', $request->integer('customer_id') ?: null) ?? $customers->first();
        $selected->loadMissing('company');

        [$from, $to] = $this->period($request);

        return Inertia::render('Customer/Documents', [
            'companies' => $customers->map(fn (Customer $customer) => [
                'customer_id' => $customer->id,
                'company_id' => $customer->company_id,
                'name' => $customer->company?->name,
                'customer_code' => $customer->customer_code,
                'has_separate_sea_warehouse' => (bool) $customer->company?->hasSeparateSeaWarehouse(),
            ])->values(),
            'selected' => $selected->id,
            'statement' => $this->ledger->forCustomer($selected, 500, $from, $to),
            'receipts' => $this->paymentsInPeriod($selected, $from, $to)->map(fn (ImporterPayment $payment) => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'bill' => $payment->consolidation?->reference,
                'amount' => (float) $payment->amount,
                'currency' => strtoupper((string) $payment->currency),
                'paid_at' => ($payment->paid_at ?? $payment->created_at)?->toDateString(),
                'refunded' => (float) $payment->refunded_amount,
                'receipt_url' => route('customer.documents.receipt', $payment->id, false),
            ])->values(),
            // The shipment papers the office already prints — POD, delivery
            // note, waybill — were reachable only by typing the address. The
            // documents page is where an importer looks for paper, so the three
            // are listed there per shipment (owner's reorganisation, 28 Sep
            // 2026: "the POD, delivery note and waybill get linked here at
            // last"). Ownership is enforced by ownCustomer() on each route, so
            // this list can only ever name this importer's own shipments.
            'shipments' => Consolidation::withoutGlobalScopes()
                ->where('customer_id', $selected->id)
                ->where('status', 'confirmed')
                ->orderByDesc('confirmed_at')
                ->orderByDesc('id')
                ->limit(12)
                ->get(['id', 'reference', 'confirmed_at'])
                ->map(fn (Consolidation $consolidation) => [
                    'id' => $consolidation->id,
                    'reference' => (string) $consolidation->reference,
                    'confirmed_at' => $consolidation->confirmed_at?->toDateString(),
                    'pod_url' => route('customer.documents.pod', $consolidation->id, false),
                    'pod_pdf_url' => route('customer.documents.pod.pdf', $consolidation->id, false),
                    'delivery_note_url' => route('customer.documents.delivery-note', $consolidation->id, false),
                    'delivery_note_pdf_url' => route('customer.documents.delivery-note.pdf', $consolidation->id, false),
                    'waybill_url' => route('customer.documents.waybill', $consolidation->id, false),
                    'waybill_pdf_url' => route('customer.documents.waybill.pdf', $consolidation->id, false),
                ])->values(),
            'filters' => [
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
                'preset' => (string) $request->query('preset', ''),
            ],
        ]);
    }

    /**
     * The two settled payments periods this portal has always used: what the
     * importer asked for, with reversed dates put back the right way round.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function period(Request $request): array
    {
        $from = $this->day($request->query('from'));
        $to = $this->day($request->query('to'));

        if ($from !== null && $to !== null && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function day(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The payments a period holds, oldest first. Only money that actually moved
     * (the same states the ledger counts) — a pending checkout is not a receipt.
     *
     * @return \Illuminate\Support\Collection<int, ImporterPayment>
     */
    private function paymentsInPeriod(Customer $customer, ?Carbon $from, ?Carbon $to)
    {
        return ImporterPayment::withoutGlobalScopes()
            ->with('consolidation:id,reference')
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['success', 'part_refunded', 'refunded'])
            ->when($from !== null, fn ($query) => $query->whereRaw('COALESCE(paid_at, created_at) >= ?', [$from->toDateTimeString()]))
            ->when($to !== null, fn ($query) => $query->whereRaw('COALESCE(paid_at, created_at) <= ?', [$to->copy()->endOfDay()->toDateTimeString()]))
            ->orderByRaw('COALESCE(paid_at, created_at)')
            ->orderBy('id')
            ->get();
    }

    /**
     * The importer this session signed in as, for the record being asked for.
     *
     * @param  int|null  $subjectId  the customer the record belongs to, or null when the
     *                               caller picks a linked customer explicitly
     */
    /**
     * One importer-facing document's facts, authorised against the session's
     * own customers. `$which` is the presenter's name, not a URL, so a typo
     * fails in the test suite rather than on somebody's phone.
     *
     * @return array<string, mixed>
     */
    private function documentData(Request $request, Consolidation $consolidation, string $which): array
    {
        $customer = $this->ownCustomer($request, $consolidation->customer_id);
        $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark');

        $contents = match ($which) {
            'pod' => PodContents::for($customer->company, $consolidation, $customer),
            'delivery-note' => DeliveryNoteContents::for($customer->company, $consolidation, $customer),
            'waybill' => WaybillContents::for($customer->company, $consolidation, $customer),
            default => throw new \InvalidArgumentException('Unknown document: '.$which),
        };

        return $contents + [
            'documentTitle' => match ($which) {
                'pod' => 'Proof of delivery',
                'delivery-note' => 'Delivery note',
                default => 'Waybill',
            },
            'documentDate' => now(),
        ];
    }

    private function pdf(string $view, array $data, string $filename): Response
    {
        return app(DocumentPdf::class)->render($view, $data, $filename, true);
    }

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
