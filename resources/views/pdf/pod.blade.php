@extends('pdf.layout', ['documentTitle' => 'Proof of delivery'])

@php
    $fmt = fn ($date) => $date ? $date->format('d M Y') : '—';
    $stamp = fn ($date) => $date ? $date->format('d M Y, H:i') : '—';
@endphp

@section('content')

<table class="grid" style="margin-top: 8pt">
    <tr>
        <td style="width: 33%">
            <div class="panel">
                <h2>Importer</h2>
                <p><b>{{ $customer?->name ?: 'Unclaimed cargo' }}</b></p>
                @if ($customer?->customer_code)<p class="mono small">{{ $customer->customer_code }}</p>@endif
                @if ($customer?->phone)<p class="small">{{ $customer->phone }}</p>@endif
                @if ($customer?->location)<p class="small muted">{{ $customer->location }}</p>@endif
            </div>
        </td>
        <td style="width: 33%; padding: 0 5pt">
            <div class="panel">
                <h2>Shipment</h2>
                <p class="mono"><b>{{ $consolidation->reference }}</b></p>
                @forelse ($batches as $batch)
                    <p class="small mono">{{ $batch->reference }} · {{ ucfirst((string) $batch->shipping_method) }}</p>
                @empty
                    <p class="small muted">Not on a movement yet</p>
                @endforelse
                <p class="small">Shipping mark <span class="mono">{{ $customer?->shipping_mark ?: '—' }}</span></p>
            </div>
        </td>
        <td style="width: 33%">
            <div class="panel">
                <h2>Collected</h2>
                @if ($singleCollector)
                    <p><b>{{ $stamp($collectedFrom) }}</b></p>
                    <p class="small">{{ $packageCount }} package(s), {{ $totals['cartons'] }} carton(s)</p>
                @else
                    <p><b>{{ $collectedCount }} of {{ $packageCount }} package(s)</b></p>
                    <p class="small">Collected at the times on each line</p>
                @endif
                <p class="small muted">{{ number_format($totals['weight'], 2) }} kg · {{ number_format($totals['cbm'], 3) }} CBM</p>
            </div>
        </td>
    </tr>
</table>

@if ($singleCollector)
    @php $who = $collectors->first(); @endphp
    <table class="grid" style="margin-top: 8pt">
        <tr>
            <td>
                <div class="panel">
                    <h2>Collected by</h2>
                    <p><b>{{ $who['name'] }}</b>@if ($who['relation']) <span class="small muted">· {{ $who['relation'] }}</span>@endif</p>
                    <p class="small">{{ $who['phone'] }}</p>
                </div>
            </td>
        </tr>
    </table>
@elseif ($collectors->isNotEmpty())
    <div class="note">
        <b>Collected in more than one visit.</b> Each line below carries the person who took that carton
        and the time they took it. The names are the ones recorded at the counter, not typed afterwards.
    </div>
@else
    <div class="note">
        <b>Not collected yet.</b> No handover has been recorded for this shipment, so there is nobody to name.
        Print this once the goods have been taken.
    </div>
@endif

<table class="items">
    <thead>
        <tr>
            <th style="width: 22%">Shipping mark</th>
            <th style="width: 20%">Package</th>
            <th style="width: 18%">Tracking</th>
            <th class="num" style="width: 8%">Ctns</th>
            <th class="num" style="width: 10%">Weight</th>
            <th style="width: 22%">Collected by</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($packages as $package)
            <tr>
                <td class="mono">{{ $package->shipping_mark ?: '—' }}</td>
                <td class="mono">{{ $package->internal_package_id }}</td>
                <td class="mono">{{ $package->courier_tracking_number }}</td>
                <td class="num">{{ (int) ($package->received_quantity ?: $package->expected_quantity ?: 1) }}</td>
                <td class="num">{{ $package->actual_weight !== null ? number_format((float) $package->actual_weight, 2) : '—' }}</td>
                <td>
                    @if ($package->collected_by_name)
                        {{ $package->collected_by_name }}@if ($package->collected_by_relation) <span class="small muted">({{ $package->collected_by_relation }})</span>@endif
                        <span class="small muted" style="display:block">{{ $stamp($package->collected_at) }}</span>
                    @else
                        <span class="muted">Not collected</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">No packages are attached to this shipment.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="3">Total</td>
            <td class="num">{{ $totals['cartons'] }}</td>
            <td class="num">{{ number_format($totals['weight'], 2) }} kg</td>
            <td></td>
        </tr>
    </tbody>
</table>

<div class="note">
    <b>What this certifies.</b> The packages listed above were handed over to the person named against each
    line, at the time recorded. The weight, carton count and condition were accepted at the point of
    collection. Any later claim about the contents of a closed carton is a claim about what was packed,
    not about what was handed over.
</div>

<table class="sig">
    <tr>
        <td style="width: 48%">Collected by — signature</td>
        <td style="width: 4%"></td>
        <td style="width: 48%">Handed over by — {{ $company->name }}</td>
    </tr>
</table>

<table class="grid" style="margin-top: 10pt">
    <tr>
        <td style="width: 46%"></td>
        <td style="width: 8%"></td>
        <td style="width: 46%">
            <div class="stamp">
                <b>{{ $company->name }}</b>
                Official stamp
            </div>
        </td>
    </tr>
</table>

@endsection
