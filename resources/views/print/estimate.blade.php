@extends('print.layout', ['documentTitle' => $documentTitle ?? 'Cost estimate'])

{{--
    What a carton will cost to land, on paper.

    Owner's item G (26 September 2026): *"A duty-and-fee estimate before
    shipping, so an importer can work out what a carton will cost to land before
    they buy."*

    Every number is the shipping company's own published rate; anything the
    office has not published is printed as "not published yet" rather than
    guessed, and the sheet says plainly that customs assesses the real figure at
    the port. This is a planning sheet, not a quotation (rules approved by the
    owner: no invented numbers, and the office can always send a real quotation
    from the bills screen).
--}}
@php
    $money = fn ($value) => $value === null ? '—' : number_format((float) $value, 2);
    $methodLabel = $estimate['method'] === 'air' ? 'Air freight' : 'Sea freight';
    $missingLabels = [
        'sea_rate' => 'the sea rate per CBM',
        'air_rate' => 'the air rate per kg',
        'cedi_rate' => "the company's dollar-to-cedi rate",
        'duty_rates' => 'the duty and levy percentages',
    ];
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
            <b>Cost estimate</b><br>
            Prepared {{ $documentDate->format('d M Y, H:i') }}<br>
            <span style="font-size:9.6px">Plan what a carton costs to land. Not an invoice.</span>
        </div>
    </div>

    <div class="title">
        <div>
            <h1>What this will cost to land</h1>
            <div style="font-size:11.5px;color:var(--muted);margin-top:3px">
                {{ $methodLabel }} · {{ number_format($estimate['cbm'], 3) }} CBM{{ $estimate['weight_kg'] > 0 ? ' · '.number_format($estimate['weight_kg'], 2).' kg' : '' }} ·
                goods valued at {{ $estimate['currency'] }} {{ $money($estimate['goods_value']) }}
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
            <h2>How it is charged</h2>
            <div class="row"><span class="k">Method</span><span class="v">{{ $methodLabel }}</span></div>
            <div class="row"><span class="k">Volume</span><span class="v">{{ number_format($estimate['cbm'], 3) }} CBM</span></div>
            @if ($estimate['method'] === 'air')
                {{-- Air is billed on chargeable weight, so the two weights and the
                     basis are the whole point of the sheet. --}}
                <div class="row"><span class="k">Actual weight</span><span class="v">{{ number_format($estimate['weight_kg'], 2) }} kg</span></div>
                <div class="row"><span class="k">Volumetric weight</span><span class="v">{{ number_format($estimate['volumetric_kg'], 2) }} kg</span></div>
                <div class="row"><span class="k">Chargeable weight</span><span class="v"><b>{{ number_format($estimate['chargeable_kg'], 2) }} kg</b></span></div>
                <div class="row"><span class="k">Charged by</span><span class="v">{{ $estimate['charged_by'] === 'volume' ? 'volume (volumetric weight is higher)' : 'weight (actual weight is higher)' }}</span></div>
            @else
                {{-- Sea is priced by the cubic metre, exactly as this company's
                     bills are; a volumetric kilo would only confuse the reader. --}}
                <div class="row"><span class="k">Actual weight</span><span class="v">{{ number_format($estimate['weight_kg'], 2) }} kg (not charged on)</span></div>
                <div class="row"><span class="k">Charged by</span><span class="v">volume, priced per CBM</span></div>
            @endif
            <div class="row"><span class="k">Cedi rate used</span><span class="v">{{ $estimate['cedis_per_usd'] ? 'GHS '.number_format($estimate['cedis_per_usd'], 2).' = US$1' : 'not published yet' }}</span></div>
        </div>
        <div class="panel">
            <h2>Total to plan for</h2>
            @if ($estimate['landing_ghs'] !== null)
                <div class="big">GHS {{ $money($estimate['landing_ghs']) }}</div>
                <div class="row"><span class="k">Freight</span><span class="v">GHS {{ $money($estimate['freight']['ghs']) }}</span></div>
                <div class="row"><span class="k">Duties and levies</span><span class="v">GHS {{ $money($estimate['duty_ghs']) }}</span></div>
                <div class="row"><span class="k">On a CIF value of</span><span class="v">GHS {{ $money($estimate['cif_ghs']) }}</span></div>
            @else
                <div class="big">Not enough published rates</div>
                <div class="row"><span class="k">Freight</span><span class="v">{{ $estimate['freight']['usd'] !== null ? 'US$ '.$money($estimate['freight']['usd']) : 'not published yet' }}</span></div>
                <div class="row"><span class="k">Still needed</span><span class="v">{{ collect($estimate['missing'])->map(fn ($key) => $missingLabels[$key] ?? $key)->implode(', ') ?: '—' }}</span></div>
            @endif
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:40%">Line</th>
                <th class="num" style="width:20%">Rate</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $methodLabel }} — {{ $estimate['freight']['basis'] === 'cbm' ? 'per CBM' : 'per kg chargeable' }}</td>
                <td class="num">{{ $estimate['freight']['rate_usd'] ? 'US$ '.$money($estimate['freight']['rate_usd']) : '—' }}</td>
                <td class="num">{{ $estimate['freight']['ghs'] !== null ? 'GHS '.$money($estimate['freight']['ghs']) : 'US$ '.$money($estimate['freight']['usd']) }}</td>
            </tr>
            @foreach ($estimate['duty_lines'] as $line)
                <tr>
                    <td>{{ $line['label'] }}</td>
                    <td class="num">{{ $line['percent'] !== null ? number_format((float) $line['percent'], 2).'% of CIF' : 'not published' }}</td>
                    <td class="num">{{ $line['amount'] !== null ? 'GHS '.$money($line['amount']) : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Plan for, in cedis</td>
                <td class="num">{{ $estimate['landing_ghs'] !== null ? 'GHS '.$money($estimate['landing_ghs']) : 'rates missing' }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="note">
        <b>Read this before you buy.</b>
        This sheet uses the freight rates, the cedi rate and the duty percentages your shipping company has
        published — nothing has been guessed. Customs assesses the real duty at the port on the value it works
        out itself, which can differ from the value here, so treat the duty figures as a plan rather than a
        promise. The figures become final only on the bill your shipping company issues.
        @if ($estimate['rates_published_at'])
            Rates last published {{ \Illuminate\Support\Carbon::parse($estimate['rates_published_at'])->format('d M Y') }}.
        @endif
        @if (! empty($estimate['missing']))
            <br>Still needed from your shipping company: {{ collect($estimate['missing'])->map(fn ($key) => $missingLabels[$key] ?? $key)->implode(', ') }}.
        @endif
        Questions: {{ $company->support_phone ?: 'contact your shipping company' }}@if ($company->support_email), {{ $company->support_email }}@endif.
    </div>

    <div class="foot">
        <span>{{ $company->name }} · cost estimate for {{ $customer->name }} ({{ $customer->customer_code ?: 'no code' }})</span>
        <span>Prepared {{ $documentDate->format('d M Y, H:i') }}</span>
    </div>
</div>
@endsection
