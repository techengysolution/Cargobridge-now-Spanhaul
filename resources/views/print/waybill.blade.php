@extends('print.layout', ['documentTitle' => 'Waybill'])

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
            <h1>Waybill</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                The transport document for this shipment: who sent it, who receives it, what carried it.
            </div>
        </div>
        <div class="ref">
            Waybill number
            <b>{{ $documentNumber }}</b>
            <span>{{ $consolidation->reference }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Shipper</h2>
            <div class="row"><span class="k">Name</span><span class="v">{{ $shipper['name'] }}</span></div>
            <div class="row"><span class="k">Address</span><span class="v">{{ $shipper['address'] ?: '—' }}</span></div>
            @if ($shipper['contact'])
                <div class="row"><span class="k">Contact</span><span class="v">{{ $shipper['contact'] }}</span></div>
            @endif
        </div>
        <div class="panel">
            <h2>Consignee</h2>
            <div class="row"><span class="k">Name</span><span class="v">{{ $consignee['name'] }}</span></div>
            <div class="row"><span class="k">Address</span><span class="v">{{ $consignee['address'] ?: '—' }}</span></div>
            @if ($consignee['contact'])
                <div class="row"><span class="k">Contact</span><span class="v">{{ $consignee['contact'] }}</span></div>
            @endif
        </div>
        <div class="panel">
            <h2>Carrier</h2>
            <div class="row"><span class="k">Mode</span><span class="v">{{ $carrier['method'] }}</span></div>
            @if ($carrier['reference'])
                <div class="row"><span class="k">Reference</span><span class="v mono">{{ $carrier['reference'] }}</span></div>
            @endif
            @if ($carrier['container'])
                <div class="row"><span class="k">Container</span><span class="v mono">{{ $carrier['container'] }}</span></div>
            @endif
            <div class="row"><span class="k">Handled by</span><span class="v">{{ $carrier['handled_by'] }}</span></div>
            {{-- The load the cargo was on. A waybill without it cannot be matched
                 against the manifest signed at loading. --}}
            @forelse ($batches as $batch)
                <div class="row"><span class="k">Movement</span><span class="v mono">{{ $batch->reference }}</span></div>
            @empty
            @endforelse
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>From</h2>
            <div class="big">{{ $origin ?: '—' }}</div>
        </div>
        <div class="panel">
            <h2>To</h2>
            <div class="big">{{ $destination ?: '—' }}</div>
        </div>
        @php
            /* Volume leads for sea, weight for air — the owner's rule of 29
               September 2026, read from one place so this waybill and the
               manifest for the same cargo cannot disagree. */
            $figures = \App\Support\CargoMeasure::ordered($cargoMethod ?? null, (float) $totals['weight'], (float) $totals['cbm']);
            $basis = \App\Support\CargoMeasure::chargeBasis($cargoMethod ?? null);
        @endphp
        <div class="panel">
            <h2>Load</h2>
            <div class="big">{{ $totals['packages'] }} package(s)</div>
            @foreach ($figures as $figure)
                <div class="row">
                    <span class="k">{{ $figure['label'] }}{{ $figure['primary'] ? ' (charged on)' : '' }}</span>
                    <span class="v" @if ($figure['primary']) style="font-weight:700" @endif>{{ number_format($figure['value'], $figure['key'] === 'cbm' ? 3 : 2) }} {{ $figure['unit'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    @if ($basis)
        <div class="note">{{ $basis }}</div>
    @endif

    <div class="note">
        <b>Goods.</b> {{ $description ?: 'General merchandise' }}@if ($descriptionRemainder > 0) — and {{ $descriptionRemainder }} more description(s) on the manifest.@endif
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:22%">Shipping mark</th>
                <th style="width:30%">Description</th>
                <th style="width:20%">Package</th>
                <th class="num" style="width:9%">Ctns</th>
                <th class="num" style="width:19%">Weight</th>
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
                <tr><td colspan="5" style="color:var(--muted)">No packages are attached to this shipment.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total</td>
                <td class="num">{{ $totals['cartons'] }}</td>
                <td class="num">{{ number_format($totals['weight'], 2) }} kg</td>
            </tr>
        </tfoot>
    </table>

    <div class="note">
        <b>Carriage.</b> The goods travel as consolidated freight under the shipment reference above. Weight
        and carton counts are as recorded at the origin warehouse; the manifest signed at loading is the
        record of what was placed on the movement. Collection of these goods releases the carrier.
    </div>

    <div class="sign">
        <div>Issued by — {{ $company->name }}</div>
        <div>Carrier / agent</div>
        <div>Collected by — signature</div>
    </div>

    <div class="foot">
        <span>{{ $company->name }} · {{ $documentNumber }}</span>
        <span>Generated by Spanhaul · {{ $documentDate->format('d M Y H:i') }}</span>
    </div>
</div>
@endsection
