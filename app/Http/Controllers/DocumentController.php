<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Models\ImporterPayment;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Support\Barcode;
use App\Services\PaystackService;
use App\Services\DocumentPdf;
use App\Support\BillContents;
use App\Support\DeliveryNoteContents;
use App\Support\PackageTotals;
use App\Support\PodContents;
use App\Support\WaybillContents;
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

        return $this->printable('print.bill', BillContents::for(
            $company,
            $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark'),
            $consolidation->customer,
        ) + ['documentDate' => now()]);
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
            'totals' => PackageTotals::of($shipmentBatch->packages),
            'documentDate' => now(),
        ]);
    }

    /** The proof of delivery for one shipment. */
    public function pod(Request $request, Consolidation $consolidation): Response
    {
        return $this->printable('print.pod', $this->podData($request, $consolidation));
    }

    /** The delivery note for one shipment. */
    public function deliveryNote(Request $request, Consolidation $consolidation): Response
    {
        return $this->printable('print.delivery-note', $this->deliveryNoteData($request, $consolidation));
    }

    /** The waybill for one shipment. */
    public function waybill(Request $request, Consolidation $consolidation): Response
    {
        return $this->printable('print.waybill', $this->waybillData($request, $consolidation));
    }

    /*
     * The PDF half. Same presenters, one template each, a file the office can
     * send on WhatsApp instead of asking the importer to come and read a screen.
     */

    public function billPdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->billData($request, $consolidation);

        return $this->pdf('pdf.bill', $data, 'Bill-'.$consolidation->reference.'.pdf');
    }

    public function podPdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->podData($request, $consolidation);

        return $this->pdf('pdf.pod', $data, 'Proof-of-delivery-'.$consolidation->reference.'.pdf');
    }

    public function deliveryNotePdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->deliveryNoteData($request, $consolidation);

        return $this->pdf('pdf.delivery-note', $data, 'Delivery-note-'.$consolidation->reference.'.pdf');
    }

    public function waybillPdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->waybillData($request, $consolidation);

        return $this->pdf('pdf.waybill', $data, 'Waybill-'.$consolidation->reference.'.pdf');
    }

    public function manifestPdf(Request $request, ShipmentBatch $shipmentBatch): Response
    {
        $data = $this->manifestData($request, $shipmentBatch);

        return $this->pdf('pdf.manifest', $data, 'Manifest-'.$shipmentBatch->reference.'.pdf');
    }

    public function labelsPdf(Request $request, Consolidation $consolidation): Response
    {
        $data = $this->labelsData($request, $consolidation);

        return $this->pdf('pdf.labels', $data, 'Labels-'.$consolidation->reference.'.pdf');
    }

    public function labelPdf(Request $request, Package $package): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $package->company_id);

        $package->load(['customer:id,company_id,name,customer_code,location,shipping_mark', 'batch:id,shipping_method']);

        return $this->pdf('pdf.labels', [
            'company' => $company,
            'labels' => collect([$this->labelData($package)]),
            'documentTitle' => 'Carton label',
            'documentNumber' => (string) $package->internal_package_id,
            'documentDate' => now(),
        ], 'Label-'.$package->internal_package_id.'.pdf');
    }

    /** One carton label. */
    public function label(Request $request, Package $package): Response
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $package->company_id);

        $package->load(['customer:id,company_id,name,customer_code,location,shipping_mark', 'batch:id,shipping_method']);

        return $this->printable('print.labels', [
            'company' => $company,
            'labels' => collect([$this->labelData($package)]),
            'sheetTitle' => 'Carton label',
            'documentDate' => now(),
        ]);
    }

    /**
     * Carton labels for a hand-picked set of this company's packages, on one
     * printable sheet. The packages list opens it in a new tab for the ticked rows.
     */
    public function packageLabels(Request $request): Response
    {
        $company = $request->user()->company;

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:300'],
            'ids.*' => ['integer'],
        ]);

        $packages = Package::query()
            ->where('company_id', $company->id)
            ->whereIn('id', $data['ids'])
            ->with(['customer:id,company_id,name,customer_code,location,shipping_mark', 'batch:id,shipping_method'])
            ->orderBy('internal_package_id')
            ->get();

        abort_if($packages->isEmpty(), 404);

        return $this->printable('print.labels', [
            'company' => $company,
            'labels' => $packages->map(fn (Package $package): array => $this->labelData($package)),
            'sheetTitle' => 'Carton labels — '.$packages->count().' '.($packages->count() === 1 ? 'package' : 'packages'),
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
            'packages.batch:id,shipping_method',
        ]);

        return $this->printable('print.labels', [
            'company' => $company,
            'labels' => $consolidation->packages->map(fn (Package $package): array => $this->labelData($package, $consolidation)),
            // One code for the whole group — see the view for why.
            'groupLabel' => $this->groupLabelData($consolidation),
            'sheetTitle' => 'Carton labels — '.$consolidation->reference,
            'documentDate' => now(),
        ]);
    }

    /**
     * The single barcode that stands for the whole consolidation.
     *
     * A 200-carton group would otherwise mean 200 scans before the shipment can
     * be booked in. The group reference encodes to one Code 128 symbol that the
     * receiving screen resolves to every carton in the group, so the desk scans
     * once and confirms the shipment. The per-carton labels still print — a box
     * that travels alone still needs its own identity — but nobody has to walk
     * the pallet with a scanner.
     *
     * @return array<string, mixed>
     */
    private function groupLabelData(Consolidation $consolidation): array
    {
        $packages = $consolidation->packages;

        return [
            'reference' => (string) $consolidation->reference,
            'barcode' => Barcode::svg((string) $consolidation->reference, 2.0, 54),
            'packageCount' => $packages->count(),
            'cartons' => (int) $packages->sum(fn (Package $package): int => (int) ($package->received_quantity ?: $package->expected_quantity ?: 1)),
            'trackings' => $packages->pluck('courier_tracking_number')->filter()->values()->all(),
            'mark' => $consolidation->customer?->shipping_mark,
            'destination' => $consolidation->customer?->location,
        ];
    }

    /**
     * Everything one carton label prints.
     *
     * The label carries the shipping mark exactly as recorded, because that
     * mark is already written on the physical carton and is the identifier the
     * warehouse works with. Contact details are deliberately left off: a box
     * travelling through two countries does not need the importer's phone
     * number printed on the outside.
     *
     * It also carries the group code when the carton belongs to a group. The
     * owner asked for it plainly — "each carton should carry it group code" —
     * and the warehouse reason is that boxes do get separated: one carton
     * miscounted, sent early, or repacked on its own must still say which
     * shipment it belongs to, and the desk can type that code to pull up the
     * whole group. The barcode stays the carton's own; the group code is text,
     * so it survives a scuffed label and a scanner that is not to hand.
     */
    private function labelData(Package $package, ?Consolidation $consolidation = null): array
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
            'cbm' => $package->cbm,
            /* Which of the two a person should read first: a sea carton is
               counted in volume, an air carton in weight (CargoMeasure). The
               label has room for one figure beside the cartons, so it prints the
               one that matters, and 'measureLabel' says which it is. */
            'measureKey' => \App\Support\CargoMeasure::primary($package->batch?->shipping_method ?: $package->shipping_method),
            'measureLabel' => \App\Support\CargoMeasure::primaryLabel($package->batch?->shipping_method ?: $package->shipping_method),
            'groupReference' => $consolidation?->reference,
            // 30 units tall instead of the default 46: the label is a fixed
            // 88mm box with four to a sheet, and at 46 the address line printed
            // through the border. 30 still stands ~15mm tall and a Code 128 of
            // this density scans from well under that.
            'barcode' => Barcode::svg((string) $package->courier_tracking_number, 1.6, 30),
            'barcodePackageId' => Barcode::svg((string) $package->internal_package_id, 1.6, 30),
        ];
    }

    /**
     * The facts a document prints, gathered once.
     *
     * The print view and the PDF template read the same array, so the paper
     * version and the file version of a bill can never disagree about a figure.
     */
    private function billData(Request $request, Consolidation $consolidation): array
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        return BillContents::for(
            $company,
            $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark'),
            $consolidation->customer,
        ) + [
            'documentTitle' => 'Bill',
            'documentNumber' => (string) $consolidation->reference,
            'documentDate' => now(),
        ];
    }

    private function podData(Request $request, Consolidation $consolidation): array
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark');

        return PodContents::for($company, $consolidation, $consolidation->customer) + [
            'documentTitle' => 'Proof of delivery',
            'documentDate' => now(),
        ];
    }

    private function deliveryNoteData(Request $request, Consolidation $consolidation): array
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark');

        return DeliveryNoteContents::for($company, $consolidation, $consolidation->customer) + [
            'documentTitle' => 'Delivery note',
            'documentDate' => now(),
        ];
    }

    private function waybillData(Request $request, Consolidation $consolidation): array
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        $consolidation->load('customer:id,company_id,name,customer_code,phone,location,shipping_mark');

        return WaybillContents::for($company, $consolidation, $consolidation->customer) + [
            'documentTitle' => 'Waybill',
            'documentDate' => now(),
        ];
    }

    private function manifestData(Request $request, ShipmentBatch $shipmentBatch): array
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $shipmentBatch->company_id);

        $shipmentBatch->load([
            'packages' => fn ($query) => $query
                ->with('customer:id,company_id,name,customer_code,shipping_mark')
                ->orderBy('shipping_mark'),
        ]);

        return [
            'company' => $company,
            'batch' => $shipmentBatch,
            'packages' => $shipmentBatch->packages,
            'totals' => PackageTotals::of($shipmentBatch->packages),
            'documentTitle' => 'Load manifest',
            'documentNumber' => (string) $shipmentBatch->reference,
            'documentDate' => now(),
        ];
    }

    private function labelsData(Request $request, Consolidation $consolidation): array
    {
        $company = $request->user()->company;
        $this->authoriseCompany($company->id, $consolidation->company_id);

        $consolidation->load([
            'customer:id,company_id,name,customer_code,location,shipping_mark',
            'packages' => fn ($query) => $query->orderBy('internal_package_id'),
        ]);

        return [
            'company' => $company,
            'labels' => $consolidation->packages
                ->map(fn (Package $package): array => $this->labelData($package, $consolidation))
                ->map(fn (array $label): array => $label + ['barcode' => Barcode::forPdf($label['tracking'], 1.0, 26)]),
            'groupLabel' => $this->groupLabelData($consolidation),
            'documentTitle' => 'Carton labels',
            'documentNumber' => (string) $consolidation->reference,
            'documentDate' => now(),
        ];
    }

    /** A PDF response from the shared renderer — one engine, one font set. */
    private function pdf(string $view, array $data, string $filename): Response
    {
        return app(DocumentPdf::class)->render($view, $data, $filename, true);
    }

    /** Counts and weights a bill or manifest needs, never negative, never null. */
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
