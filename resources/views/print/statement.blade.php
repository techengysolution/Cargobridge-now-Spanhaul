@extends('print.layout', ['documentTitle' => $documentTitle ?? 'Account statement'])

@php
    $rows = $statement['rows'] ?? [];
    $totals = $statement['totals'] ?? [];
    $money = fn ($value) => number_format((float) $value, 2);
    $currencies = $statement['currencies'] ?? [];
    $period = $statement['period'] ?? null;
    $opening = $period['opening'] ?? [];
    $fmtDay = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('d M Y') : null;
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
            <b>Statement of account</b><br>
            Prepared {{ $documentDate->format('d M Y, H:i') }}<br>
            <span style="font-size:9.6px">Every confirmed bill, every payment recorded, in date order.</span>
        </div>
    </div>

    <div class="title">
        <div>
            <h1>Statement of account</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                @if ($period)
                    {{-- A ranged statement is a statement of that period, and it says
                         so on its face: what came in before it is the opening line. --}}
                    {{ $fmtDay($period['from']) ?? 'From the beginning' }} to {{ $fmtDay($period['to']) ?? 'today' }}.
                    Money that moved before this period is shown as the balance brought forward.
                @else
                    Running balance. A charge increases what you owe; a payment reduces it.
                @endif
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
            <h2>Balance</h2>
            @foreach ($totals as $currency => $figures)
                <div class="row"><span class="k">Billed in {{ $currency }}</span><span class="v">{{ $currency }} {{ $money($figures['billed']) }}</span></div>
                <div class="row"><span class="k">Received in {{ $currency }}</span><span class="v">{{ $currency }} {{ $money($figures['paid']) }}</span></div>
                @if (($figures['refunded'] ?? 0) > 0)
                    <div class="row"><span class="k">Refunded in {{ $currency }}</span><span class="v">{{ $currency }} {{ $money($figures['refunded']) }}</span></div>
                @endif
                @if ($period)
                    <div class="row"><span class="k">Brought forward</span><span class="v">{{ $currency }} {{ $money($figures['opening'] ?? 0) }}</span></div>
                    <div class="row"><span class="k">Closing balance</span><span class="v"><b>{{ $currency }} {{ $money($figures['closing'] ?? $figures['outstanding']) }}</b></span></div>
                @else
                    <div class="row"><span class="k">Outstanding</span><span class="v"><b>{{ $currency }} {{ $money($figures['outstanding']) }}</b></span></div>
                @endif
            @endforeach
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:16%">Date</th>
                <th style="width:18%">Reference</th>
                <th>What it was</th>
                <th class="num" style="width:13%">Charged</th>
                <th class="num" style="width:13%">Paid</th>
                <th class="num" style="width:15%">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($opening as $currency => $amount)
                <tr>
                    <td>—</td>
                    <td class="mono">—</td>
                    <td>Balance brought forward <div style="color:var(--muted);font-size:10.4px;margin-top:2px">Everything before {{ $fmtDay($period['from']) ?? 'this period' }}.</div></td>
                    <td class="num"></td>
                    <td class="num"></td>
                    <td class="num">{{ $currency }} {{ $money($amount) }}</td>
                </tr>
            @endforeach
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['at'] ? \Illuminate\Support\Carbon::parse($row['at'])->format('d M Y') : '—' }}</td>
                    <td class="mono">{{ $row['reference'] }}</td>
                    <td>
                        {{ $row['description'] }}
                        @if (! empty($row['note']))<div style="color:var(--muted);font-size:10.4px;margin-top:2px">{{ $row['note'] }}</div>@endif
                    </td>
                    <td class="num">{{ $row['debit'] !== null ? $money($row['debit']) : '' }}</td>
                    <td class="num">{{ $row['credit'] !== null ? $money($row['credit']) : '' }}</td>
                    <td class="num">{{ $row['currency'] }} {{ $money($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="color:var(--muted)">{{ $period ? 'Nothing moved on this account in that period.' : 'No confirmed bills on this account yet.' }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            @foreach ($totals as $currency => $figures)
                <tr>
                    <td colspan="3">{{ $period ? 'Movement in this period' : 'Outstanding' }}, {{ $currency }}</td>
                    <td class="num">{{ $money($figures['billed']) }}</td>
                    <td class="num">{{ $money($figures['paid']) }}</td>
                    <td class="num">{{ $currency }} {{ $money($period ? ($figures['closing'] ?? $figures['outstanding']) : $figures['outstanding']) }}</td>
                </tr>
            @endforeach
        </tfoot>
    </table>

    <div class="note">
        <b>About this statement.</b>
        Bills appear on the date the consolidation was confirmed. A payment taken at the office is shown as
        “Payment recorded by the office” — that is money the company entered against your bill, dated when the
        balance last changed. Payments made online each appear with the reference your receipt carries.
        @if (count($currencies) > 1)
            Amounts in different currencies are kept apart and never added together.
        @endif
        Questions about a line: {{ $company->support_phone ?: 'contact your shipping company' }}@if ($company->support_email), {{ $company->support_email }}@endif.
    </div>

    <div class="foot">
        <span>{{ $company->name }} · statement for {{ $customer->name }} ({{ $customer->customer_code ?: 'no code' }})</span>
        <span>Prepared {{ $documentDate->format('d M Y, H:i') }}</span>
    </div>
</div>
@endsection
