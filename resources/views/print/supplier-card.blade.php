@extends('print.layout', ['documentTitle' => $documentTitle ?? 'Supplier card'])

{{--
    The card an importer sends to their supplier.

    Owner's item H (26 September 2026): *"A printable card with the importer's
    own shipping mark, the China address and the phone number, ready to send to
    their supplier."*

    It is deliberately one page with one job: the shipping mark big enough to
    copy, and the address a supplier needs to write on a carton in China. The
    mark is what the warehouse matches cargo by when a tracking number is
    missing or unreadable, so it is printed at the size of a carton label, not
    as a line of small print.
--}}
@php
    $mark = $customer->currentShippingMark($company);
    $block = $company->personalizedWarehouseAddress($customer);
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
            <b>Supplier card</b><br>
            Sent {{ $documentDate->format('d M Y') }}<br>
            <span style="font-size:9.6px">Send this to whoever ships your goods in China.</span>
        </div>
    </div>

    <div class="title">
        <div>
            <h1>How to send my goods</h1>
            <div style="font-size:11.5px;color:var(--muted);margin-top:3px">
                Give this page to your supplier. Every parcel must carry the mark below and go to the address on it.
            </div>
        </div>
        <div class="ref">
            Importer
            <b>{{ $customer->customer_code ?: ($customer->phone ?: '—') }}</b>
            <span>{{ $customer->name }}</span>
        </div>
    </div>

    <div class="panel" style="margin-bottom:8mm">
        <h2>Write this mark on every carton, in marker, exactly like this</h2>
        <div style="font-family:'PlexMono',monospace;font-weight:700;font-size:30px;letter-spacing:1.4px;line-height:1.15;padding:8mm 0 4mm;text-align:center;word-break:break-word">
            {{ $mark ?: 'The shipping company has not set your mark yet' }}
        </div>
        <div style="text-align:center;font-size:11.5px;color:var(--muted)">
            {{ $mark
                ? 'Capitals and brackets matter — we match cargo by this mark. One carton of many? Write the same mark on each one.'
                : 'Contact your shipping company before sending anything; without a mark we cannot match your cargo.' }}
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Send the goods here (China)</h2>
            @if ($block)
                <pre class="mono" style="white-space:pre-wrap;font-size:12.6px;line-height:1.65;margin-top:4px">{{ $block }}</pre>
            @else
                <div style="color:var(--muted);margin-top:4px">Your shipping company has not published its China warehouse address yet. Please contact them before instructing a supplier.</div>
            @endif
            @if ($company->china_warehouse_contact)
                <div class="row" style="margin-top:5mm"><span class="k">Warehouse receiver</span><span class="v mono">{{ $company->china_warehouse_contact }}</span></div>
            @endif
        </div>
        <div class="panel">
            <h2>Whose cargo this is</h2>
            <div class="big">{{ $customer->name }}</div>
            <div class="row"><span class="k">Importer code</span><span class="v mono">{{ $customer->customer_code ?: '—' }}</span></div>
            <div class="row"><span class="k">Shipping mark</span><span class="v mono">{{ $mark ?: '—' }}</span></div>
            <div class="row"><span class="k">Phone</span><span class="v">{{ $customer->phone ?: '—' }}</span></div>
            @if ($customer->location)
                <div class="row"><span class="k">Location</span><span class="v">{{ $customer->location }}</span></div>
            @endif
            <div class="row"><span class="k">Questions</span><span class="v">{{ $company->support_phone ?: ($company->support_email ?: 'Contact your shipping company') }}</span></div>
        </div>
    </div>

    <div class="note">
        <b>What happens next.</b>
        Your supplier sends the goods to the China address above. When the warehouse receives them they scan the
        tracking number on each parcel and match it to you by this shipping mark — that is why the mark has to be on
        the carton, not only on the paperwork. Your portal then shows each parcel, its weight, its photos and its
        journey to Ghana, and you are told as it moves.
    </div>

    <div class="foot">
        <span>{{ $company->name }} · supplier card for {{ $customer->name }} ({{ $customer->customer_code ?: 'no code' }})</span>
        <span>Prepared {{ $documentDate->format('d M Y, H:i') }}</span>
    </div>
</div>
@endsection
