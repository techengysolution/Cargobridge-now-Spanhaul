@extends('pdf.layout', ['documentTitle' => 'Load manifest'])

@php
    $method = match (strtolower((string) $batch->shipping_method)) {
        'air' => 'Air freight',
        'sea' => 'Sea freight',
        default => ucfirst((string) $batch->shipping_method),
    };
    $fmt = fn ($date) => $date ? $date->format('d M Y') : '—';
@endphp

@section('content')

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 33%">
            <div class="panel">
                <h2>Movement</h2>
                <p><b>{{ $method }}</b></p>
                <p class="small">{{ $batch->origin }} → {{ $batch->destination }}</p>
                @if ($batch->flight_reference)<p class="small mono">Flight {{ $batch->flight_reference }}</p>@endif
                @if ($batch->vessel_reference)<p class="small mono">Vessel {{ $batch->vessel_reference }}</p>@endif
                @if ($batch->container_reference)<p class="small mono">Container {{ $batch->container_reference }}</p>@endif
            </div>
        </td>
        <td style="width: 33%; padding: 0 5pt">
            <div class="panel">
                <h2>Dates</h2>
                <p class="small">Loading · <b>{{ $fmt($batch->actual_loading_at ?: $batch->estimated_loading_at) }}</b>{{ $batch->actual_loading_at ? '' : ' (est.)' }}</p>
                <p class="small">Departure · <b>{{ $fmt($batch->actual_departure_at ?: $batch->estimated_departure_at) }}</b>{{ $batch->actual_departure_at ? '' : ' (est.)' }}</p>
                <p class="small">Arrival · <b>{{ $fmt($batch->actual_arrival_at ?: $batch->estimated_arrival_at) }}</b>{{ $batch->actual_arrival_at ? '' : ' (est.)' }}</p>
            </div>
        </td>
        <td style="width: 33%">
            <div class="panel">
                <h2>Loaded</h2>
                <p><b>{{ $totals['packages'] }} package(s)</b></p>
                <p class="small">{{ $totals['cartons'] }} carton(s)</p>
                <p class="small">{{ number_format($totals['weight'], 2) }} kg · {{ number_format($totals['cbm'], 3) }} CBM</p>
            </div>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th style="width: 17%">Shipping mark</th>
            <th style="width: 20%">Tracking number</th>
            <th style="width: 18%">Package ID</th>
            <th style="width: 21%">Importer</th>
            <th class="num" style="width: 7%">Ctns</th>
            <th class="num" style="width: 9%">Weight</th>
            <th class="num" style="width: 8%">CBM</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($packages as $package)
            <tr>
                <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                <td class="mono">{{ $package->courier_tracking_number }}</td>
                <td class="mono">{{ $package->internal_package_id }}</td>
                <td>{{ $package->customer?->name ?: 'Unclaimed' }}@if ($package->customer?->customer_code) <span class="muted small">({{ $package->customer->customer_code }})</span>@endif</td>
                <td class="num">{{ (int) ($package->received_quantity ?: $package->expected_quantity ?: 1) }}</td>
                <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</td>
                <td class="num">{{ number_format((float) $package->cbm, 3) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">No packages are attached to this movement yet.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="4">Total</td>
            <td class="num">{{ $totals['cartons'] }}</td>
            <td class="num">{{ number_format($totals['weight'], 2) }}</td>
            <td class="num">{{ number_format($totals['cbm'], 3) }}</td>
        </tr>
    </tbody>
</table>

@if ($batch->notes)
    <div class="note"><b>Notes.</b> {{ $batch->notes }}</div>
@endif

<div class="note">
    <b>Planned against loaded.</b> This manifest lists what is recorded as loaded. Any carton showing a
    status earlier than loaded was not confirmed onto this movement — compare it against the planned
    selection before departure.
</div>

<table class="sig">
    <tr>
        <td style="width: 31%">Loaded by — China warehouse</td>
        <td style="width: 3%"></td>
        <td style="width: 31%">Checked by — operations</td>
        <td style="width: 3%"></td>
        <td style="width: 32%">Received by — Ghana office</td>
    </tr>
</table>

@endsection
