@extends('print.layout', ['documentTitle' => $documentTitle ?? 'Supplier card'])

{{--
    The card an importer sends to their supplier.

    Supports either a single China warehouse address (Air & Sea), separate
    Air and Sea China warehouse addresses on one sheet (?method=all), or a
    dedicated Air-only (?method=air) / Sea-only (?method=sea) card file.
--}}
@php
    $mark = $customer->currentShippingMark($company);
    $method = $method ?? 'all';
    $separateSea = $company->hasSeparateSeaWarehouse();
    $airFields = $company->personalizedWarehouseFields($customer, 'air');
    $seaFields = $separateSea ? $company->personalizedWarehouseFields($customer, 'sea') : null;
    $singleFields = $method === 'sea' && $separateSea ? $seaFields : $airFields;
    $airBlock = $company->personalizedWarehouseAddress($customer, 'air');
    $seaBlock = $separateSea ? $company->personalizedWarehouseAddress($customer, 'sea') : '';
    $singleBlock = $method === 'sea' && $separateSea ? $seaBlock : $airBlock;
    $singleContact = $method === 'sea' && $separateSea
        ? $company->chinaContactForMethod('sea')
        : $company->chinaContactForMethod('air');
    $modeLabel = match ($method) {
        'air' => 'Air cargo warehouse',
        'sea' => 'Sea cargo warehouse',
        default => $separateSea ? 'Air & Sea warehouses' : 'Air & Sea cargo',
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
            <b>{{ $documentTitle ?? 'Supplier card' }}</b><br>
            <span>{{ $modeLabel }}</span><br>
            Sent {{ $documentDate->format('d M Y') }}<br>
            <span style="font-size:9.6px">Send this to whoever ships your goods in China.</span>
        </div>
    </div>

    <div class="title">
        <div>
            <h1>
                @if ($method === 'air')
                    How to send my Air cargo
                @elseif ($method === 'sea')
                    How to send my Sea cargo
                @else
                    How to send my goods
                @endif
            </h1>
            <div style="font-size:11.5px;color:var(--muted);margin-top:3px">
                @if ($method === 'air' && $separateSea)
                    Send <b>Air cargo only</b> to the China address below. Every parcel must carry the shipping mark.
                @elseif ($method === 'sea' && $separateSea)
                    Send <b>Sea cargo only</b> to the China address below. Every parcel must carry the shipping mark.
                @elseif ($separateSea)
                    Give this page to your supplier. Use the <b>Air warehouse</b> for Air shipments and the <b>Sea warehouse</b> for Sea shipments.
                @else
                    Give this page to your supplier. Every parcel must carry the mark below and go to the address on it.
                @endif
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

    @if ($method === 'all' && $separateSea)
        <div class="panels" style="margin-bottom:8mm">
            <div class="panel">
                <h2>Air cargo warehouse (China)</h2>
                @if ($airBlock)
                    @if ($airFields['region'] !== '')<div class="row"><span class="k">Region</span><span class="v">{{ $airFields['region'] }}</span></div>@endif
                    <div class="row"><span class="k">Detailed address</span><span class="v">{{ $airFields['address_with_mark'] }}</span></div>
                    <div class="row"><span class="k">Receiver</span><span class="v mono">{{ $airFields['receiver_with_mark'] }}</span></div>
                    @if ($airFields['contact'] !== '')<div class="row"><span class="k">Phone</span><span class="v mono">{{ $airFields['contact'] }}</span></div>@endif
                    @if ($airFields['zip'] !== '')<div class="row"><span class="k">Zip code</span><span class="v mono">{{ $airFields['zip'] }}</span></div>@endif
                    <pre class="mono" style="white-space:pre-wrap;font-size:11.6px;line-height:1.55;margin-top:4mm;padding-top:3mm;border-top:1px dashed var(--line)">{{ $airBlock }}</pre>
                @else
                    <div style="color:var(--muted);margin-top:4px">Air warehouse address not published yet.</div>
                @endif
            </div>
            <div class="panel">
                <h2>Sea cargo warehouse (China)</h2>
                @if ($seaBlock && $seaFields)
                    @if ($seaFields['region'] !== '')<div class="row"><span class="k">Region</span><span class="v">{{ $seaFields['region'] }}</span></div>@endif
                    <div class="row"><span class="k">Detailed address</span><span class="v">{{ $seaFields['address_with_mark'] }}</span></div>
                    <div class="row"><span class="k">Receiver</span><span class="v mono">{{ $seaFields['receiver_with_mark'] }}</span></div>
                    @if ($seaFields['contact'] !== '')<div class="row"><span class="k">Phone</span><span class="v mono">{{ $seaFields['contact'] }}</span></div>@endif
                    @if ($seaFields['zip'] !== '')<div class="row"><span class="k">Zip code</span><span class="v mono">{{ $seaFields['zip'] }}</span></div>@endif
                    <pre class="mono" style="white-space:pre-wrap;font-size:11.6px;line-height:1.55;margin-top:4mm;padding-top:3mm;border-top:1px dashed var(--line)">{{ $seaBlock }}</pre>
                @else
                    <div style="color:var(--muted);margin-top:4px">Sea warehouse address not published yet.</div>
                @endif
            </div>
        </div>
        <div class="panel" style="margin-bottom:8mm">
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
    @else
        <div class="panels">
            <div class="panel">
                <h2>
                    @if ($method === 'air' && $separateSea)
                        Send Air cargo here (China)
                    @elseif ($method === 'sea' && $separateSea)
                        Send Sea cargo here (China)
                    @else
                        Send the goods here (China)
                    @endif
                </h2>
                @if ($singleBlock && $singleFields)
                    @if ($singleFields['region'] !== '')<div class="row"><span class="k">Region</span><span class="v">{{ $singleFields['region'] }}</span></div>@endif
                    <div class="row"><span class="k">Detailed address</span><span class="v">{{ $singleFields['address_with_mark'] }}</span></div>
                    <div class="row"><span class="k">Receiver</span><span class="v mono">{{ $singleFields['receiver_with_mark'] }}</span></div>
                    @if ($singleFields['contact'] !== '')<div class="row"><span class="k">Phone</span><span class="v mono">{{ $singleFields['contact'] }}</span></div>@endif
                    @if ($singleFields['zip'] !== '')<div class="row"><span class="k">Zip code</span><span class="v mono">{{ $singleFields['zip'] }}</span></div>@endif
                    <pre class="mono" style="white-space:pre-wrap;font-size:11.8px;line-height:1.55;margin-top:4mm;padding-top:3mm;border-top:1px dashed var(--line)">{{ $singleBlock }}</pre>
                @else
                    <div style="color:var(--muted);margin-top:4px">Your shipping company has not published its China warehouse address yet. Please contact them before instructing a supplier.</div>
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
    @endif

    <div class="note">
        <b>What happens next.</b>
        Your supplier sends the goods to the matching China address above. When the warehouse receives them they scan the
        tracking number on each parcel and match it to you by this shipping mark — that is why the mark has to be on
        the carton, not only on the paperwork. Your portal then shows each parcel, its weight, its photos and its
        journey to Ghana, and you are told as it moves.
    </div>

    <div class="foot">
        <span>{{ $company->name }} · {{ strtolower($documentTitle ?? 'supplier card') }} for {{ $customer->name }} ({{ $customer->customer_code ?: 'no code' }})</span>
        <span>Prepared {{ $documentDate->format('d M Y, H:i') }}</span>
    </div>
</div>
@endsection
