@extends('print.layout', ['documentTitle' => 'Delivery note'])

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
        <div class="right">Printed {{ $documentDate->format('d M Y, H:i') }}</div>
    </div>

    <div class="title">
        <div>
            <h1>Delivery note</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                The packages handed over, listed so they can be counted at the counter.
            </div>
        </div>
        <div class="ref">
            Note number
            <b>{{ $documentNumber }}</b>
            <span>{{ $consolidation->reference }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Deliver to</h2>
            <div class="row"><span class="k">Importer</span><span class="v">{{ $customer?->name ?: 'Unclaimed cargo' }}</span></div>
            <div class="row"><span class="k">Address</span><span class="v">{{ $deliveryAddress ?: '—' }}</span></div>
            @if ($deliveryPhone)
                <div class="row"><span class="k">Phone</span><span class="v">{{ $deliveryPhone }}</span></div>
            @endif
            <div class="row"><span class="k">Shipping mark</span><span class="v mono">{{ $customer?->shipping_mark ?: '—' }}</span></div>
        </div>
        <div class="panel">
            <h2>Shipment</h2>
            <div class="row"><span class="k">Consolidation</span><span class="v mono">{{ $consolidation->reference }}</span></div>
            @forelse ($batches as $batch)
                <div class="row"><span class="k">{{ ucfirst((string) $batch->shipping_method) }}</span><span class="v mono">{{ $batch->reference }}</span></div>
            @empty
                <div class="row"><span class="k">Movement</span><span class="v">Not assigned</span></div>
            @endforelse
        </div>
        <div class="panel">
            <h2>Load</h2>
            <div class="big">{{ $totals['packages'] }} package(s)</div>
            <div class="row"><span class="k">Cartons</span><span class="v">{{ $totals['cartons'] }}</span></div>
            @php $figures = \App\Support\CargoMeasure::ordered($cargoMethod ?? null, (float) $totals['weight'], (float) $totals['cbm']); @endphp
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
                <th style="width:24%">Shipping mark</th>
                <th style="width:34%">Description</th>
                <th class="num" style="width:10%">Quantity</th>
                <th class="num" style="width:12%">Weight</th>
                <th style="width:20%">Package</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($packages as $package)
                <tr>
                    <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                    <td>{{ $package->description ?: '—' }}</td>
                    <td class="num">{{ (int) ($package->received_quantity ?: $package->expected_quantity ?: 1) }}</td>
                    <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2).' kg' : '—' }}</td>
                    <td class="mono">{{ $package->internal_package_id }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="color:var(--muted)">No packages are attached to this shipment.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td class="num">{{ $totals['cartons'] }}</td>
                <td class="num">{{ number_format($totals['weight'], 2) }} kg</td>
                <td>{{ number_format($totals['cbm'], 3) }} CBM</td>
            </tr>
        </tfoot>
    </table>

    <div class="note">
        <b>Received in good order.</b> Signing this note confirms the cartons were received, counted against
        this list and accepted in the condition seen at the counter. Anything missing must be marked here
        before signing — a signed note with no remark is a complete delivery.
    </div>

    <div class="sign">
        <div>Received by — name</div>
        <div>Signature</div>
        <div>Date</div>
    </div>

    <div class="foot">
        <span>{{ $company->name }} · {{ $documentNumber }}</span>
        <span>Generated by Spanhaul · {{ $documentDate->format('d M Y H:i') }}</span>
    </div>
</div>
@endsection
