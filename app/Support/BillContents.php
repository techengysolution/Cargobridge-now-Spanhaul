<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;

/**
 * Everything the bill view needs to render, built in one place.
 *
 * The same `print.bill` view is served from two doors — the office (staff
 * portal) and the importer's own account — and on 28 September the office door
 * learned four new things (the shipment reference, the rate in cedis, the
 * "how to pay" block and the importer's current mark) while the importer's door
 * did not. The bed caught it: "the importer can download their own bill" went
 * red. Two callers, one view, drifting data is a whole class of bug; this file
 * is where that class stops.
 */
class BillContents
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Company $company, Consolidation $consolidation, ?Customer $customer): array
    {
        $consolidation->loadMissing([
            'packages' => fn ($query) => $query->orderBy('internal_package_id'),
            'packages.batch:id,reference,shipping_method,estimated_arrival_at',
        ]);

        return [
            'company' => $company,
            /* Both pass-throughs are the COMPANY's choice, switched in its own
             * settings and off until it says otherwise — the owner's rule of
             * 28 September 2026: the SMS cost is the one a company may pass to
             * its importers, and the per-shipment platform fee is the company's
             * own cost unless it asks us to distribute that too. Nobody's
             * customer sees a new line because we shipped a feature.
             *
             * The amounts themselves sit on the bill row, fixed when the bill
             * was issued; while a bill is still a draft the paper says so
             * instead of quoting a figure that is about to change. */
            'showPassThroughNote' => (bool) ($company->importer_bill_show_sms || $company->importer_bill_show_platform_fee),
            'consolidation' => $consolidation,
            'customer' => $customer,
            'packages' => $consolidation->packages,
            'totals' => PackageTotals::of($consolidation->packages),
            /* Sea cargo is read by volume, air cargo by weight — and the bill is
               where that matters most, because it is the document the customer
               checks the charge against. One rule, from one place. */
            'cargoMethod' => $consolidation->cargoMethod(),
            /* The shipment this cargo is on: an importer holding a bill and a
               waybill should be able to see they describe the same thing. */
            'batches' => $consolidation->packages
                ->map(fn ($package) => $package->batch)
                ->filter()
                ->unique('id')
                ->values(),
            /* The rate in cedis, whatever the company prices in: the bill is the
               customer's document and every figure on it is in cedis. */
            'rateInCedis' => $consolidation->quotedInDollars() && $consolidation->fx_rate
                ? round((float) $consolidation->rate_per_cbm * (float) $consolidation->fx_rate, 2)
                : round((float) $consolidation->rate_per_cbm, 2),
            /* Paystack is switched on per company and issues a checkout link per
               payment attempt, so there is no standing URL to print. What the
               bill can honestly say is where to pay online from. */
            'payOnline' => app(\App\Services\PaystackService::class)->configured()
                && $company->paystack_connection_status === 'connected'
                && $consolidation->currency === 'GHS',
            // The mark their cartons carry TODAY, not a stale one: the bill is
            // what somebody matches against a carton in front of them.
            'customerMark' => $customer?->currentShippingMark($company),
        ];
    }
}
