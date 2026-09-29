@extends('print.layout', ['documentTitle' => 'Importer bill'])

@php
    $currency = $consolidation->currency ?: 'GHS';
    $money = fn ($value) => number_format((float) $value, 2);
    $charge = $consolidation->finalCharge();
    $outstanding = $consolidation->outstandingAmount();
    $statusLabel = [
        'draft' => 'Draft — not yet issued',
        'part_paid' => 'Part paid',
        'paid' => 'Paid in full',
    ][$consolidation->settlementStatus()] ?? ucfirst(str_replace('_', ' ', $consolidation->settlementStatus()));
@endphp

@section('content')
<div class="sheet">

    <div class="head">
        <div class="brand">
            <div class="mark">
                @if ($company->logo_data)
                    <img src="{{ $company->logo_data }}" alt="{{ $company->name }}">
                @else
                    {{ strtoupper(substr($company->name, 0, 2)) }}
                @endif
            </div>
            <div>
                <div class="name">{{ $company->name }}</div>
                <div class="line">{{ $company->ghana_office_address ?: 'Ghana operations' }}@if ($company->support_phone) · {{ $company->support_phone }}@endif</div>
                @if ($company->support_email)<div class="line">{{ $company->support_email }}</div>@endif
            </div>
        </div>
        <div class="right">
            @if ($company->china_warehouse_address)
                <b>China warehouse</b><br>{{ $company->china_warehouse_address }}<br>
            @endif
            @if ($company->china_warehouse_contact){{ $company->china_warehouse_contact }}<br>@endif
            <span style="font-size:9.6px">Printed {{ $documentDate->format('d M Y, H:i') }}</span>
        </div>
    </div>

    <div class="title">
        <div>
            <h1>Importer bill</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                Charges calculated from the confirmed weights and measurements on the package records below.
            </div>
        </div>
        <div class="ref">
            Bill number
            <b>{{ $consolidation->reference }}</b>
            <span>{{ $statusLabel }}</span>
            {{-- The owner asked for a bill DATE, distinct from the moment
                 somebody happened to print it. The billing date is when the
                 charge was raised; the print time still sits in the header. --}}
            <span>Bill date {{ ($consolidation->bill_sent_at ?: $consolidation->created_at)->format('d M Y') }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Billed to</h2>
            <div class="big">{{ $customer?->name ?: 'Importer' }}</div>
            <div class="row"><span class="k">Importer code</span><span class="v">{{ $customer?->customer_code ?: '—' }}</span></div>
            <div class="row"><span class="k">Shipping mark</span><span class="v mono">{{ $customerMark ?: ($customer?->shipping_mark ?: '—') }}</span></div>
            <div class="row"><span class="k">Phone</span><span class="v">{{ $customer?->phone ?: '—' }}</span></div>
            <div class="row"><span class="k">Location</span><span class="v">{{ $customer?->location ?: '—' }}</span></div>
        </div>
        <div class="panel">
            <h2>Bill details</h2>
            <div class="row"><span class="k">Consolidation</span><span class="v mono">{{ $consolidation->reference }}</span></div>
            <div class="row"><span class="k">Packages</span><span class="v">{{ $totals['packages'] }}</span></div>
            <div class="row"><span class="k">Cartons</span><span class="v">{{ $totals['cartons'] }}</span></div>
            @php $chargedOn = \App\Support\CargoMeasure::primary($cargoMethod ?? null); @endphp
            <div class="row"><span class="k">Total volume{{ $chargedOn === 'cbm' ? ' (charged on)' : '' }}</span><span class="v" @if ($chargedOn === 'cbm') style="font-weight:700" @endif>{{ number_format((float) $consolidation->total_cbm, 3) }} CBM</span></div>
            @if ($chargedOn !== 'cbm')
                <div class="row"><span class="k">Total weight</span><span class="v">{{ number_format($totals['weight'], 2) }} kg</span></div>
            @endif
            <div class="row"><span class="k">Shipment</span><span class="v mono">{{ $batches->pluck('reference')->join(', ') ?: '—' }}</span></div>
            <div class="row"><span class="k">Rate per CBM</span><span class="v">{{ $consolidation->quotedInDollars() ? 'USD' : $currency }} {{ $money($consolidation->rate_per_cbm) }}</span></div>
            @if ($consolidation->quotedInDollars() && $consolidation->fx_rate)
                <div class="row"><span class="k">Your rate</span><span class="v">{{ $currency }} {{ $money($consolidation->fx_rate) }} per USD 1.00</span></div>
            @endif
            @if ($consolidation->bill_due_at)
                <div class="row"><span class="k">Due date</span><span class="v">{{ $consolidation->bill_due_at->format('d M Y') }}@if ($consolidation->bill_due_at->isPast() && $outstanding > 0) <span style="color:#8E2F28">(overdue)</span>@endif</span></div>
            @endif
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:22%">Package ID</th>
                <th style="width:22%">Tracking number</th>
                <th>Shipping mark</th>
                <th class="num" style="width:9%">Cartons</th>
                <th class="num" style="width:13%">Weight (kg)</th>
                <th class="num" style="width:11%">CBM</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($packages as $package)
                @php $cartons = (int) ($package->received_quantity ?: $package->expected_quantity ?: 1); @endphp
                <tr>
                    <td class="mono">{{ $package->internal_package_id }}</td>
                    <td class="mono">{{ $package->courier_tracking_number }}</td>
                    <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                    <td class="num">{{ $cartons }}</td>
                    <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</td>
                    <td class="num">{{ number_format((float) $package->cbm, 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="color:var(--muted)">No packages are attached to this consolidation yet.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total — {{ $totals['packages'] }} package(s)</td>
                <td class="num">{{ $totals['cartons'] }}</td>
                <td class="num">{{ number_format($totals['weight'], 2) }}</td>
                <td class="num">{{ number_format($totals['cbm'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    @if (abs($totals['cbm'] - (float) $consolidation->total_cbm) > 0.001)
        {{-- The billed volume is the confirmed consolidation volume. If the
             individual measurements do not add up to it, say so here rather
             than let the importer find the difference at the counter. --}}
        <div class="note">
            <b>About the billed volume.</b> The charge is calculated on the confirmed consolidation volume of
            {{ number_format((float) $consolidation->total_cbm, 3) }} CBM. The package measurements above add up to
            {{ number_format($totals['cbm'], 3) }} CBM; any difference is corrected in the confirmed volume before billing.
        </div>
    @endif

    <div class="totals">
        <table>
            {{-- Every figure a customer sees is in cedis. A company may PRICE
                 in dollars, and the conversion happens here — but the working
                 is stated in cedis, because that is what the importer is
                 charged. The owner's standing rule: everything going to a
                 customer is in GHS. --}}
            <tr><td class="k">Freight charge — {{ number_format((float) $consolidation->total_cbm, 3) }} CBM × {{ $currency }} {{ $money($rateInCedis) }} per CBM</td>
                <td class="num">{{ $currency }} {{ $money($charge) }}</td></tr>
            @if ($consolidation->quotedInDollars() && $consolidation->fx_rate)
                <tr><td class="k" style="font-size:9.6px;color:var(--muted)">Priced at USD {{ $money($consolidation->rate_per_cbm) }} per CBM, converted at {{ $money($consolidation->fx_rate) }} GHS per USD 1.00.</td>
                    <td class="num"></td></tr>
            @endif
            <tr><td class="k">Weight carried — {{ number_format($totals['weight'], 2) }} kg on {{ $totals['cartons'] }} carton(s)</td>
                <td class="num"></td></tr>
            {{-- Passed on to the importer only when the COMPANY switched it on,
                 and fixed at the moment the bill was issued. --}}
            @if ($consolidation->passthroughSmsAmount() > 0)
                <tr><td class="k">Digital updates — {{ $consolidation->passthrough_sms_messages }} text message(s) about your packages</td>
                    <td class="num">{{ $currency }} {{ $money($consolidation->passthroughSmsAmount()) }}</td></tr>
            @endif
            @if ($consolidation->passthroughPlatformAmount() > 0)
                <tr><td class="k">Platform fee — {{ rtrim(rtrim(number_format((float) $consolidation->passthrough_platform_units, 3), '0'), '.') }} shipment unit(s)</td>
                    <td class="num">{{ $currency }} {{ $money($consolidation->passthroughPlatformAmount()) }}</td></tr>
            @endif
            @if ($consolidation->bill_sent_at === null && $showPassThroughNote)
                <tr><td class="k" style="font-size:9.6px;color:var(--muted)">Digital updates and the platform fee, where this company passes them on, are added when the bill is issued.</td>
                    <td class="num"></td></tr>
            @endif
            <tr><td class="k">Amount received</td><td class="num">{{ $currency }} {{ $money($consolidation->amount_paid) }}</td></tr>
            <tr><td>Outstanding balance</td><td class="num">{{ $currency }} {{ $money($outstanding) }}</td></tr>
        </table>
    </div>

    @if ($consolidation->notes)
        <div class="note"><b>Notes.</b> {{ $consolidation->notes }}</div>
    @endif

    <div class="note">
        <b>How to pay.</b>
        Please quote the bill number <span class="mono">{{ $consolidation->reference }}</span> with your payment.
        @if ($company->momo_number)
            Mobile Money: <span class="mono">{{ $company->momo_number }}</span>@if ($company->momo_account_name) ({{ $company->momo_account_name }})@endif.
        @endif
        Cash is accepted at {{ $company->ghana_office_address ?: 'our Ghana office' }}.
        @if ($payOnline)
            Pay online at {{ route('customer.login') }} — open this bill in your account and pay by card.
        @endif
        @if ($company->support_phone) Questions: {{ $company->support_phone }}.@endif
        @if ($company->support_email) {{ $company->support_email }}.@endif
        Cargo is released once the outstanding balance is settled.
        @if ($consolidation->payment_note) {{ $consolidation->payment_note }}@endif
    </div>

    <div class="sign">
        <div>Prepared by — {{ $company->name }}</div>
        <div>Received by — importer</div>
    </div>

    <div class="foot">
        <span>{{ $company->name }} · {{ $consolidation->reference }}</span>
        <span>Generated by Spanhaul · {{ $documentDate->format('d M Y H:i') }}</span>
    </div>
</div>
@endsection
