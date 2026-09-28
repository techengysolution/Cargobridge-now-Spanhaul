@extends('pdf.layout', ['documentTitle' => 'Delivery note'])

@section('content')

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 50%">
            <div class="panel">
                <h2>Deliver to</h2>
                <p><b>{{ $customer?->name ?: 'Unclaimed cargo' }}</b></p>
                @if ($deliveryAddress)<p class="small">{{ $deliveryAddress }}</p>@endif
                @if ($deliveryPhone)<p class="small">{{ $deliveryPhone }}</p>@endif
                @if ($customer?->shipping_mark)<p class="small mono">{{ $customer->shipping_mark }}</p>@endif
            </div>
        </td>
        <td style="width: 50%; padding-left: 5pt">
            <div class="panel">
                <h2>Shipment</h2>
                <p class="mono"><b>{{ $consolidation->reference }}</b></p>
                @forelse ($batches as $batch)
                    <p class="small mono">{{ $batch->reference }} · {{ ucfirst((string) $batch->shipping_method) }}</p>
                @empty
                    <p class="small muted">Not on a movement yet</p>
                @endforelse
                <p class="small">{{ $totals['packages'] }} package(s) · {{ $totals['cartons'] }} carton(s) ·
                    {{ number_format($totals['weight'], 2) }} kg</p>
            </div>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th style="width: 24%">Shipping mark</th>
            <th style="width: 34%">Description</th>
            <th class="num" style="width: 10%">Quantity</th>
            <th class="num" style="width: 12%">Weight</th>
            <th style="width: 20%">Package</th>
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
            <tr><td colspan="5" class="muted">No packages are attached to this shipment.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="2">Total</td>
            <td class="num">{{ $totals['cartons'] }}</td>
            <td class="num">{{ number_format($totals['weight'], 2) }} kg</td>
            <td>{{ number_format($totals['cbm'], 3) }} CBM</td>
        </tr>
    </tbody>
</table>

<div class="note">
    <b>Received in good order.</b> The packages above are delivered as listed. Signing this note confirms
    the cartons were received, counted against this list and accepted in the condition seen at the counter.
    Anything missing must be marked here before signing — a signed note with no remark is a complete delivery.
</div>

<table class="sig">
    <tr>
        <td style="width: 31%">Received by — name</td>
        <td style="width: 3%"></td>
        <td style="width: 31%">Signature</td>
        <td style="width: 3%"></td>
        <td style="width: 32%">Date</td>
    </tr>
</table>

<div class="small muted" style="margin-top: 8pt">
    {{ $company->name }} · {{ $company->ghana_office_address ?: 'Ghana office' }}
    @if ($company->support_phone) · {{ $company->support_phone }} @endif
</div>

@endsection
