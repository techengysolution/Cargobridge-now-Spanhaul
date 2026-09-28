@extends('pdf.layout', ['documentTitle' => 'Bill'])

@php
    $money = fn ($value) => number_format((float) $value, 2);
    $charge = (float) $consolidation->finalCharge();
    $outstanding = max(0, $charge - (float) $consolidation->amount_paid);
    $currency = $consolidation->currency === 'USD' ? 'USD' : 'GHS';
    $fmt = fn ($date) => $date ? $date->format('d M Y') : '—';
@endphp

@section('content')

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 50%">
            <div class="panel">
                <h2>Bill to</h2>
                <p><b>{{ $customer?->name ?: 'Unclaimed cargo' }}</b></p>
                @if ($customer?->customer_code)<p class="small mono">{{ $customer->customer_code }}</p>@endif
                @if ($customer?->phone)<p class="small">{{ $customer->phone }}</p>@endif
                @if ($customer?->location)<p class="small muted">{{ $customer->location }}</p>@endif
            </div>
        </td>
        <td style="width: 50%; padding-left: 5pt">
            <div class="panel">
                <h2>Shipment</h2>
                <p class="mono"><b>{{ $consolidation->reference }}</b></p>
                @forelse ($batches as $batch)
                    <p class="small mono">{{ $batch->reference }} · {{ ucfirst((string) $batch->shipping_method) }}</p>
                @empty
                    <p class="small muted">Not on a movement yet</p>
                @endforelse
                <p class="small">Shipping mark <span class="mono">{{ $customer?->shipping_mark ?: '—' }}</span></p>
            </div>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th style="width: 20%">Package</th>
            <th style="width: 22%">Tracking</th>
            <th style="width: 20%">Shipping mark</th>
            <th class="num" style="width: 10%">Ctns</th>
            <th class="num" style="width: 13%">Weight</th>
            <th class="num" style="width: 15%">CBM</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($packages as $package)
            <tr>
                <td class="mono">{{ $package->internal_package_id }}</td>
                <td class="mono">{{ $package->courier_tracking_number }}</td>
                <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                <td class="num">{{ (int) ($package->received_quantity ?: $package->expected_quantity ?: 1) }}</td>
                <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</td>
                <td class="num">{{ number_format((float) $package->cbm, 3) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">No packages are attached to this shipment yet.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="3">Total — {{ $totals['packages'] }} package(s)</td>
            <td class="num">{{ $totals['cartons'] }}</td>
            <td class="num">{{ number_format($totals['weight'], 2) }}</td>
            <td class="num">{{ number_format($totals['cbm'], 3) }}</td>
        </tr>
    </tbody>
</table>

@if (abs($totals['cbm'] - (float) $consolidation->total_cbm) > 0.001)
    <div class="note">
        <b>About the billed volume.</b> The charge is calculated on the confirmed consolidation volume of
        {{ number_format((float) $consolidation->total_cbm, 3) }} CBM. The package measurements above add up to
        {{ number_format($totals['cbm'], 3) }} CBM; any difference is corrected in the confirmed volume before billing.
    </div>
@endif

{{-- Every figure the customer sees is in cedis: the owner's standing rule on
     28 September 2026 — everything going to a customer is in GHS. A company may
     price in dollars and the conversion is stated underneath, never instead. --}}
<table class="items" style="margin-top: 8pt">
    <tbody>
        <tr>
            <td class="muted">Freight charge — {{ number_format((float) $consolidation->total_cbm, 3) }} CBM × {{ $currency }} {{ $money($rateInCedis) }} per CBM</td>
            <td class="num" style="width: 26%">{{ $currency }} {{ $money($charge) }}</td>
        </tr>
        @if ($consolidation->quotedInDollars() && $consolidation->fx_rate)
            <tr>
                <td class="muted small">Priced at USD {{ $money($consolidation->rate_per_cbm) }} per CBM, converted at {{ $money($consolidation->fx_rate) }} GHS per USD 1.00.</td>
                <td></td>
            </tr>
        @endif
        <tr>
            <td class="muted">Weight carried — {{ number_format($totals['weight'], 2) }} kg on {{ $totals['cartons'] }} carton(s)</td>
            <td></td>
        </tr>
        @if ($consolidation->passthroughSmsAmount() > 0)
            <tr>
                <td class="muted">Digital updates — {{ $consolidation->passthrough_sms_messages }} text message(s) about your packages</td>
                <td class="num">{{ $currency }} {{ $money($consolidation->passthroughSmsAmount()) }}</td>
            </tr>
        @endif
        @if ($consolidation->passthroughPlatformAmount() > 0)
            <tr>
                <td class="muted">Platform fee — {{ rtrim(rtrim(number_format((float) $consolidation->passthrough_platform_units, 3), '0'), '.') }} shipment unit(s)</td>
                <td class="num">{{ $currency }} {{ $money($consolidation->passthroughPlatformAmount()) }}</td>
            </tr>
        @endif
        @if ($consolidation->bill_sent_at === null && $showPassThroughNote)
            <tr>
                <td class="muted small">Digital updates and the platform fee, where this company passes them on, are added when the bill is issued.</td>
                <td></td>
            </tr>
        @endif
        <tr>
            <td class="muted">Amount received</td>
            <td class="num">{{ $currency }} {{ $money($consolidation->amount_paid) }}</td>
        </tr>
        <tr class="total">
            <td>Outstanding balance</td>
            <td class="num">{{ $currency }} {{ $money($outstanding) }}</td>
        </tr>
    </tbody>
</table>

@if ($consolidation->due_at || $consolidation->bill_due_at)
    <p class="small muted" style="margin-top: 5pt">Payment due {{ $fmt($consolidation->due_at ?: $consolidation->bill_due_at) }}.</p>
@endif

@if ($consolidation->notes)
    <div class="note"><b>Notes.</b> {{ $consolidation->notes }}</div>
@endif

<div class="note">
    <b>How to pay.</b> Please quote the bill number <span class="mono">{{ $consolidation->reference }}</span> with your payment.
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

<table class="sig">
    <tr>
        <td style="width: 48%">Prepared by — {{ $company->name }}</td>
        <td style="width: 4%"></td>
        <td style="width: 48%">Received by — importer</td>
    </tr>
</table>

@endsection
