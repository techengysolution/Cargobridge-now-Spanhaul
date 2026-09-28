@extends('pdf.layout', ['documentTitle' => 'Waybill'])

@section('content')

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 33%">
            <div class="panel">
                <h2>Shipper</h2>
                <p><b>{{ $shipper['name'] }}</b></p>
                @if ($shipper['address'])<p class="small">{{ $shipper['address'] }}</p>@endif
                @if ($shipper['contact'])<p class="small muted">{{ $shipper['contact'] }}</p>@endif
            </div>
        </td>
        <td style="width: 33%; padding: 0 5pt">
            <div class="panel">
                <h2>Consignee</h2>
                <p><b>{{ $consignee['name'] }}</b></p>
                @if ($consignee['address'])<p class="small">{{ $consignee['address'] }}</p>@endif
                @if ($consignee['contact'])<p class="small muted">{{ $consignee['contact'] }}</p>@endif
            </div>
        </td>
        <td style="width: 33%">
            <div class="panel">
                <h2>Carrier</h2>
                <p><b>{{ $carrier['method'] }}</b></p>
                @if ($carrier['reference'])<p class="small mono">{{ $carrier['reference'] }}</p>@endif
                @if ($carrier['container'])<p class="small mono">{{ $carrier['container'] }}</p>@endif
                <p class="small muted">{{ $carrier['handled_by'] }}</p>
            </div>
        </td>
    </tr>
</table>

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 50%">
            <div class="panel">
                <h2>From</h2>
                <p><b>{{ $origin ?: '—' }}</b></p>
                @if ($company->china_warehouse_address)<p class="small muted">{{ $company->china_warehouse_address }}</p>@endif
            </div>
        </td>
        <td style="width: 50%; padding-left: 5pt">
            <div class="panel">
                <h2>To</h2>
                <p><b>{{ $destination ?: '—' }}</b></p>
                <p class="small muted">{{ $company->ghana_office_address ?: 'Ghana office' }}</p>
            </div>
        </td>
    </tr>
</table>

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 50%">
            <div class="panel">
                <h2>Shipment</h2>
                <p class="mono"><b>{{ $consolidation->reference }}</b></p>
                @forelse ($batches as $batch)
                    <p class="small mono">{{ $batch->reference }}</p>
                @empty
                    <p class="small muted">Not on a movement yet</p>
                @endforelse
            </div>
        </td>
        <td style="width: 50%; padding-left: 5pt">
            <div class="panel">
                <h2>Load</h2>
                <p><b>{{ $totals['packages'] }} package(s)</b></p>
                <p class="small">{{ $totals['cartons'] }} carton(s) · {{ number_format($totals['weight'], 2) }} kg · {{ number_format($totals['cbm'], 3) }} CBM</p>
            </div>
        </td>
    </tr>
</table>

<div class="panel" style="margin-top: 8pt">
    <h2>Goods description</h2>
    <p>{{ $description ?: 'General merchandise' }}@if ($descriptionRemainder > 0) <span class="muted">— and {{ $descriptionRemainder }} more description(s) on the manifest</span>@endif</p>
</div>

<table class="items">
    <thead>
        <tr>
            <th style="width: 22%">Shipping mark</th>
            <th style="width: 30%">Description</th>
            <th style="width: 20%">Package</th>
            <th class="num" style="width: 9%">Ctns</th>
            <th class="num" style="width: 19%">Weight</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($packages as $package)
            <tr>
                <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                <td>{{ $package->description ?: '—' }}</td>
                <td class="mono">{{ $package->internal_package_id }}</td>
                <td class="num">{{ (int) ($package->received_quantity ?: $package->expected_quantity ?: 1) }}</td>
                <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No packages are attached to this shipment.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="3">Total</td>
            <td class="num">{{ $totals['cartons'] }}</td>
            <td class="num">{{ number_format($totals['weight'], 2) }} kg</td>
        </tr>
    </tbody>
</table>

<div class="note">
    <b>Carriage.</b> The goods travel as consolidated freight under the shipment reference above. Weight and
    carton counts are as recorded at the origin warehouse; the manifest signed at loading is the record of
    what was placed on the movement. Collection of these goods releases the carrier.
</div>

<table class="sig">
    <tr>
        <td style="width: 31%">Issued by — {{ $company->name }}</td>
        <td style="width: 3%"></td>
        <td style="width: 31%">Carrier / agent</td>
        <td style="width: 3%"></td>
        <td style="width: 32%">Collected by — signature</td>
    </tr>
</table>

@endsection
