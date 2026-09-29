@extends('print.layout', ['documentTitle' => 'Load manifest'])

@php
    $money = fn ($value) => number_format((float) $value, 2);
    $method = match (strtolower((string) $batch->shipping_method)) {
        'air' => 'Air freight',
        'sea' => 'Sea freight',
        default => ucfirst((string) $batch->shipping_method),
    };
    $fmt = fn ($date) => $date ? $date->format('d M Y') : '—';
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
            </div>
        </div>
        <div class="right">
            @if ($company->china_warehouse_address)
                <b>Origin warehouse</b><br>{{ $company->china_warehouse_address }}<br>
            @endif
            Printed {{ $documentDate->format('d M Y, H:i') }}
        </div>
    </div>

    <div class="title">
        <div>
            <h1>Load manifest</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                The packages carried on this {{ strtolower($method) }} movement, as recorded at loading.
            </div>
        </div>
        <div class="ref">
            Movement reference
            <b>{{ $batch->reference }}</b>
            <span>{{ ucfirst(str_replace('_', ' ', (string) $batch->status)) }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Movement</h2>
            <div class="row"><span class="k">Method</span><span class="v">{{ $method }}</span></div>
            <div class="row"><span class="k">Route</span><span class="v">{{ $batch->origin }} → {{ $batch->destination }}</span></div>
            @if ($batch->flight_reference)
                <div class="row"><span class="k">Flight</span><span class="v mono">{{ $batch->flight_reference }}</span></div>
            @endif
            @if ($batch->vessel_reference)
                <div class="row"><span class="k">Vessel / voyage</span><span class="v mono">{{ $batch->vessel_reference }}</span></div>
            @endif
            @if ($batch->container_reference)
                <div class="row"><span class="k">Container</span><span class="v mono">{{ $batch->container_reference }}</span></div>
            @endif
            @if ($batch->transit_days)
                <div class="row"><span class="k">Transit</span><span class="v">{{ $batch->transit_days }} days</span></div>
            @endif
        </div>
        <div class="panel">
            <h2>Dates</h2>
            <div class="row"><span class="k">Loading</span><span class="v">{{ $fmt($batch->actual_loading_at ?: $batch->estimated_loading_at) }}{{ $batch->actual_loading_at ? '' : ' (est.)' }}</span></div>
            <div class="row"><span class="k">Departure</span><span class="v">{{ $fmt($batch->actual_departure_at ?: $batch->estimated_departure_at) }}{{ $batch->actual_departure_at ? '' : ' (est.)' }}</span></div>
            <div class="row"><span class="k">Arrival</span><span class="v">{{ $fmt($batch->actual_arrival_at ?: $batch->estimated_arrival_at) }}{{ $batch->actual_arrival_at ? '' : ' (est.)' }}</span></div>
            <div class="row"><span class="k">Manifest issued</span><span class="v">{{ $documentDate->format('d M Y') }}</span></div>
        </div>
        @php
            /* The measure this cargo is read by leads: volume for sea, weight for
               air (the owner, 29 September 2026). Both are always printed —
               prioritised, not censored — and the leading one is marked, so the
               figure a person needs is the one they see first. */
            $figures = \App\Support\CargoMeasure::ordered($batch->shipping_method, (float) $totals['weight'], (float) $totals['cbm']);
            $basis = \App\Support\CargoMeasure::chargeBasis($batch->shipping_method);
        @endphp
        <div class="panel">
            <h2>Loaded</h2>
            <div class="big">{{ $totals['packages'] }} package(s)</div>
            <div class="row"><span class="k">Cartons</span><span class="v">{{ $totals['cartons'] }}</span></div>
            @foreach ($figures as $figure)
                <div class="row">
                    <span class="k">{{ $figure['label'] }}{{ $figure['primary'] ? ' (charged on)' : '' }}</span>
                    <span class="v" @if ($figure['primary']) style="font-weight:700" @endif>{{ number_format($figure['value'], $figure['key'] === 'cbm' ? 3 : 2) }} {{ $figure['unit'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:16%">Shipping mark</th>
                <th style="width:19%">Tracking number</th>
                <th style="width:18%">Package ID</th>
                <th style="width:22%">Importer</th>
                <th class="num" style="width:6%">Ctns</th>
                @if ($figures[0]['key'] === 'cbm')
                    <th class="num" style="width:9%">CBM (charged on)</th>
                    <th class="num" style="width:10%">Weight (kg)</th>
                @else
                    <th class="num" style="width:10%">Weight (kg, charged on)</th>
                    <th class="num" style="width:9%">CBM</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($packages as $package)
                @php $cartons = (int) ($package->received_quantity ?: $package->expected_quantity ?: 1); @endphp
                <tr>
                    <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                    <td class="mono">{{ $package->courier_tracking_number }}</td>
                    <td class="mono">{{ $package->internal_package_id }}</td>
                    <td>{{ $package->customer?->name ?: 'Unclaimed' }}@if ($package->customer?->customer_code) <span style="color:var(--muted);white-space:nowrap">({{ $package->customer->customer_code }})</span>@endif</td>
                    <td class="num">{{ $cartons }}</td>
                    @if ($figures[0]['key'] === 'cbm')
                        <td class="num"><b>{{ number_format((float) $package->cbm, 3) }}</b></td>
                        <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</td>
                    @else
                        <td class="num"><b>{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</b></td>
                        <td class="num">{{ number_format((float) $package->cbm, 3) }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="7" style="color:var(--muted)">No packages are attached to this movement yet.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">Total</td>
                <td class="num">{{ $totals['cartons'] }}</td>
                @if ($figures[0]['key'] === 'cbm')
                    <td class="num"><b>{{ number_format($totals['cbm'], 3) }}</b></td>
                    <td class="num">{{ number_format($totals['weight'], 2) }}</td>
                @else
                    <td class="num"><b>{{ number_format($totals['weight'], 2) }}</b></td>
                    <td class="num">{{ number_format($totals['cbm'], 3) }}</td>
                @endif
            </tr>
        </tfoot>
    </table>

    @if ($basis)
        <div class="note">{{ $basis }}</div>
    @endif

    @if ($batch->notes)
        <div class="note"><b>Notes.</b> {{ $batch->notes }}</div>
    @endif

    <div class="note">
        <b>Planned against loaded.</b> This manifest lists what is recorded as loaded. Any carton showing a
        status earlier than loaded was not confirmed onto this movement — compare it against the planned
        selection before departure.
    </div>

    <div class="sign">
        <div>Loaded by — China warehouse</div>
        <div>Checked by — operations</div>
        <div>Received by — Ghana office</div>
    </div>

    <div class="foot">
        <span>{{ $company->name }} · movement {{ $batch->reference }}</span>
        <span>Generated by Spanhaul · {{ $documentDate->format('d M Y H:i') }}</span>
    </div>
</div>
@endsection
