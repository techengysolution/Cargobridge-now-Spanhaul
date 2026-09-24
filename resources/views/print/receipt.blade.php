@extends('print.layout', ['documentTitle' => 'Payment receipt'])

@php
    use App\Support\AmountInWords;

    $currency = $payment->currency ?: ($consolidation->currency ?: 'GHS');
    $money = fn ($value) => number_format((float) $value, 2);

    $charge = $consolidation?->finalCharge();
    $paidToDate = $consolidation?->amount_paid;
    $outstanding = $consolidation?->outstandingAmount();

    $channel = match (strtolower((string) $payment->channel)) {
        'cash' => 'Cash',
        'momo', 'mobile_money' => 'Mobile money',
        'bank', 'bank_transfer', 'transfer' => 'Bank transfer',
        'online', 'paystack', 'card' => 'Online payment',
        default => $payment->channel ? ucfirst(str_replace('_', ' ', $payment->channel)) : 'Recorded payment',
    };

    $statusLabel = match (strtolower((string) $payment->status)) {
        'success', 'paid', 'completed', 'settled' => 'Paid',
        'pending', 'processing' => 'Pending confirmation',
        'failed' => 'Failed',
        'refunded', 'partially_refunded' => 'Refunded',
        default => ucfirst((string) $payment->status ?: 'Recorded'),
    };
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
            <b>Receipt</b><br>
            {{ $payment->reference }}<br>
            Printed {{ $documentDate->format('d M Y, H:i') }}
        </div>
    </div>

    <div class="title">
        <div>
            <h1>Payment receipt</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                Recorded against {{ $consolidation?->reference ? 'the bill '.$consolidation->reference : 'the importer account' }}.
            </div>
        </div>
        <div class="ref">
            Receipt number
            <b>{{ $payment->reference }}</b>
            <span>{{ $statusLabel }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Received from</h2>
            <div class="big">{{ $customer?->name ?: 'Importer' }}</div>
            <div class="row"><span class="k">Importer code</span><span class="v">{{ $customer?->customer_code ?: '—' }}</span></div>
            <div class="row"><span class="k">Shipping mark</span><span class="v mono">{{ $customer?->shipping_mark ?: '—' }}</span></div>
            <div class="row"><span class="k">Phone</span><span class="v">{{ $customer?->phone ?: '—' }}</span></div>
        </div>
        <div class="panel">
            <h2>Payment</h2>
            <div class="big">{{ $currency }} {{ $money($payment->amount) }}</div>
            <div class="row"><span class="k">Method</span><span class="v">{{ $channel }}</span></div>
            <div class="row"><span class="k">Date paid</span><span class="v">{{ $payment->paid_at ? $payment->paid_at->format('d M Y, H:i') : 'Recorded '.$payment->created_at?->format('d M Y, H:i') }}</span></div>
            @if ($payment->provider_reference)
                <div class="row"><span class="k">Provider reference</span><span class="v mono">{{ $payment->provider_reference }}</span></div>
            @endif
        </div>
    </div>

    <div class="note" style="margin-top:0">
        <b>Amount received in words.</b> {{ AmountInWords::cedi($payment->amount, $currency) }}.
    </div>

    @if ($consolidation)
        <div class="totals" style="margin-top:16px">
            <table>
                <tr><td class="k">Bill total ({{ $consolidation->reference }})</td>
                    <td class="num">{{ $currency }} {{ $money($charge) }}</td></tr>
                <tr><td class="k">Received to date</td>
                    <td class="num">{{ $currency }} {{ $money($paidToDate) }}</td></tr>
                <tr><td>Balance outstanding</td>
                    <td class="num">{{ $currency }} {{ $money($outstanding) }}</td></tr>
            </table>
        </div>

        <div class="note">
            @if ((float) $outstanding <= 0)
                <b>This bill is settled in full.</b> Thank you — the cargo can be released.
            @else
                <b>Balance remaining:</b> {{ $currency }} {{ $money($outstanding) }}. Cargo is released once the outstanding balance is settled.
            @endif
        </div>
    @endif

    @if ($payment->refunded_amount > 0)
        <div class="note">
            <b>Refund recorded.</b> {{ $currency }} {{ $money($payment->refunded_amount) }}
            @if ($payment->refunded_at) on {{ $payment->refunded_at->format('d M Y') }}@endif
            @if ($payment->refund_reference) · reference {{ $payment->refund_reference }}@endif
        </div>
    @endif

    <div class="sign">
        <div>Received by — {{ $company->name }}</div>
        <div>Importer's copy</div>
    </div>

    <div class="foot">
        <span>{{ $company->name }} · receipt {{ $payment->reference }}</span>
        <span>Generated by Spanhaul · {{ $documentDate->format('d M Y H:i') }}</span>
    </div>
</div>
@endsection
