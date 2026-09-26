@extends('print.layout', ['documentTitle' => $documentTitle ?? 'Your receipts'])

{{--
    Every payment the importer made in a period, on one sheet.

    Owner's item D (26 September 2026): *"Statement and receipts as downloads,
    with a date range, so an importer can keep their own records without asking
    your office."* The individual receipts already existed per payment; this is
    the bundle a bank, an insurer or an accountant asks for — the payments in a
    window, in date order, each with the reference its own receipt carries.
--}}
@php
    $money = fn ($value) => number_format((float) $value, 2);
    $fmtDay = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('d M Y') : '—';
    $total = collect($payments)->sum(fn ($payment) => (float) $payment->amount);
    $currency = collect($payments)->pluck('currency')->filter()->unique()->count() === 1
        ? collect($payments)->pluck('currency')->filter()->first()
        : null;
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
            <b>Receipts</b><br>
            Prepared {{ $documentDate->format('d M Y, H:i') }}<br>
            <span style="font-size:9.6px">Payments recorded in this period, in date order.</span>
        </div>
    </div>

    <div class="title">
        <div>
            <h1>Your receipts</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                @if ($period['from'] || $period['to'])
                    {{ $period['from'] ? $period['from']->format('d M Y') : 'From the beginning' }}
                    to {{ $period['to'] ? $period['to']->format('d M Y') : 'today' }}.
                @else
                    Every payment we hold for this account.
                @endif
                Each line is the receipt for one payment.
            </div>
        </div>
        <div class="ref">
            Importer
            <b>{{ $customer->customer_code ?: ($customer->phone ?: '—') }}</b>
            <span>{{ $customer->name }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Account</h2>
            <div class="big">{{ $customer->name }}</div>
            <div class="row"><span class="k">Importer code</span><span class="v">{{ $customer->customer_code ?: '—' }}</span></div>
            <div class="row"><span class="k">Shipping mark</span><span class="v mono">{{ $customer->shipping_mark ?: '—' }}</span></div>
            <div class="row"><span class="k">Phone</span><span class="v">{{ $customer->phone ?: '—' }}</span></div>
        </div>
        <div class="panel">
            <h2>This period</h2>
            <div class="row"><span class="k">Receipts</span><span class="v">{{ count($payments) }}</span></div>
            <div class="row"><span class="k">Total received</span><span class="v"><b>{{ $currency ?: '' }} {{ $money($total) }}</b></span></div>
            <div class="row"><span class="k">Currencies</span><span class="v">{{ $currency ?: 'mixed' }}</span></div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:15%">Date</th>
                <th style="width:20%">Receipt reference</th>
                <th>What it paid</th>
                <th class="num" style="width:16%">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td>{{ $fmtDay($payment->paid_at ?? $payment->created_at) }}</td>
                    <td class="mono">{{ $payment->reference }}</td>
                    <td>
                        {{ $payment->consolidation?->reference ? 'Bill '.$payment->consolidation->reference : 'Payment on account' }}
                        @if ($payment->provider_reference)
                            <div style="color:var(--muted);font-size:10.4px;margin-top:2px">Gateway reference {{ $payment->provider_reference }}</div>
                        @endif
                        @if ((float) $payment->refunded_amount > 0)
                            <div style="color:var(--muted);font-size:10.4px;margin-top:2px">Refunded {{ number_format((float) $payment->refunded_amount, 2) }} {{ $payment->currency }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $payment->currency }} {{ $money($payment->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" style="color:var(--muted)">No payments were recorded on this account in that period.</td></tr>
            @endforelse
        </tbody>
        @if (count($payments) > 1)
            <tfoot>
                <tr>
                    <td colspan="3">Total received{{ $currency ? ' ('.$currency.')' : '' }}</td>
                    <td class="num">{{ $currency ?: '' }} {{ $money($total) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="note">
        <b>About these receipts.</b>
        A payment appears here once it has settled. Payments taken at the office are recorded against your bill
        rather than as a separate receipt — the statement shows them, dated when the bill's balance changed.
        @if (count($payments) > 0)
            The receipt for one payment prints from the link beside it in your portal.
        @endif
        Questions about a line: {{ $company->support_phone ?: 'contact your shipping company' }}@if ($company->support_email), {{ $company->support_email }}@endif.
    </div>

    <div class="foot">
        <span>{{ $company->name }} · receipts for {{ $customer->name }} ({{ $customer->customer_code ?: 'no code' }})</span>
        <span>Prepared {{ $documentDate->format('d M Y, H:i') }}</span>
    </div>
</div>
@endsection
