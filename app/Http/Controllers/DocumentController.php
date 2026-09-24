<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\ImporterPayment;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Support\Barcode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Printable paperwork for the staff portals.
 *
 * These are the documents a shipping office actually hands to people: the
 * importer's bill, a payment receipt, the load manifest that travels with a
 * shipment, and the carton labels the China warehouse sticks on boxes.
 *
 * They are server-rendered print views rather than PDFs: the browser's own
 * print dialog produces the PDF, so there is no new rendering dependency in
 * the critical path of a document a customer might be waiting for.
 *
 * Every record arrives through route-model binding, and each model carries the
 * company scope, so one company can never open another's paperwork. The
 * explicit company check below is belt-and-braces on top of that scope.
 */
class DocumentController extends Controller
{
    /** The importer's bill for one consolidation. */
    public function bill(Request $request, Consolidation $consolidation): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        $consolidation->load([
            'customer:id,company_id,name,customer_code,phone,location,shipping_mark',
            'packages' => fn ($query) => $query->orderBy('internal_package_id'),
        ]);

        return $this->printable('print.bill', [
            'company' => $company,
            'consolidation' => $consolidation,
            'customer' => $consolidation->customer,
            'packages' => $consolidation->packages,
            'totals' => $this->packageTotals($consolidation->packages),
            'documentDate' => now(),
        ]);
    }

    /** A receipt for one recorded payment against a bill. */
    public function receipt(Request $request, ImporterPayment $payment): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $payment->company_id);

        $payment->load([
            'customer:id,company_id,name,customer_code,phone,location,shipping_mark',
            'consolidation:id,company_id,customer_id,reference,charge_amount,amount_paid,currency,status',
        ]);

        return $this->printable('print.receipt', [
            'company' => $company,
            'payment' => $payment,
            'customer' => $payment->customer,
            'consolidation' => $payment->consolidation,
            'documentDate' => now(),
        ]);
    }

    /** The manifest that travels with a load. */
    public function manifest(Request $request, ShipmentBatch $shipmentBatch): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $shipmentBatch->company_id);

        $shipmentBatch->load([
            'packages' => fn ($query) => $query
                ->with('customer:id,company_id,name,customer_code,shipping_mark')
                ->orderBy('shipping_mark'),
        ]);

        return $this->printable('print.manifest', [
            'company' => $company,
            'batch' => $shipmentBatch,
            'packages' => $shipmentBatch->packages,
            'totals' => $this->packageTotals($shipmentBatch->packages),
            'documentDate' => now(),
        ]);
    }

    /** One carton label. */
    public function label(Request $request, Package $package): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $package->company_id);

        $package->load(['customer:id,company_id,name,customer_code,location,shipping_mark']);

        return $this->printable('print.labels', [
            'company' => $company,
            'labels' => collect([$this->labelData($package)]),
            'sheetTitle' => 'Carton label',
            'documentDate' => now(),
        ]);
    }

    /** Every carton label in one consolidation, laid out for a sheet of A4. */
    public function labels(Request $request, Consolidation $consolidation): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        $consolidation->load([
            'customer:id,company_id,name,customer_code,location,shipping_mark',
            'packages' => fn ($query) => $query->orderBy('internal_package_id'),
        ]);

        return $this->printable('print.labels', [
            'company' => $company,
            'labels' => $consolidation->packages->map(fn (Package $package): array => $this->labelData($package)),
            'sheetTitle' => 'Carton labels — '.$consolidation->reference,
            'documentDate' => now(),
        ]);
    }

    /**
     * Everything one carton label prints.
     *
     * The label carries the shipping mark exactly as recorded, because that
     * mark is already written on the physical carton and is the identifier the
     * warehouse works with. Contact details are deliberately left off: a box
     * travelling through two countries does not need the importer's phone
     * number printed on the outside.
     */
    private function labelData(Package $package): array
    {
        $cartons = (int) ($package->received_quantity ?: $package->expected_quantity ?: 1);

        return [
            'mark' => $package->shipping_mark,
            'packageId' => $package->internal_package_id,
            'tracking' => $package->courier_tracking_number,
            'cartons' => $cartons,
            'destination' => $package->customer?->location,
            'customerCode' => $package->customer?->customer_code,
            'weight' => $package->actual_weight,
            'barcode' => Barcode::svg((string) $package->courier_tracking_number),
            'barcodePackageId' => Barcode::svg((string) $package->internal_package_id),
        ];
    }

    /** Counts and weights a bill or manifest needs, never negative, never null. */
    private function packageTotals(iterable $packages): array
    {
        $cartons = 0;
        $weight = 0.0;
        $cbm = 0.0;

        foreach ($packages as $package) {
            $cartons += (int) ($package->received_quantity ?: $package->expected_quantity ?: 1);
            $weight += (float) ($package->actual_weight ?? 0);
            $cbm += (float) $package->cbm;
        }

        return [
            'packages' => is_countable($packages) ? count($packages) : iterator_count($packages),
            'cartons' => $cartons,
            'weight' => round($weight, 3),
            'cbm' => round($cbm, 3),
        ];
    }

    /** Refuse quietly rather than leaking the existence of another company's record. */
    private function authoriseCompany(int $companyId, int $recordCompanyId): void
    {
        abort_unless($companyId === $recordCompanyId, 404);
    }

    /**
     * Print views must never be cached: a bill reprinted after a payment must
     * show the payment.
     */
    private function printable(string $view, array $data): Response
    {
        return response()
            ->view($view, $data)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
