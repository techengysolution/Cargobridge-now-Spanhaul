@extends('print.layout', ['documentTitle' => 'Proof of delivery'])

@php
    $stamp = fn ($date) => $date ? $date->format('d M Y, H:i') : '—';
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
            Printed {{ $documentDate->format('d M Y, H:i') }}
        </div>
    </div>

    <div class="title">
        <div>
            <h1>Proof of delivery</h1>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
                What was handed over, to whom, and when it left the counter.
            </div>
        </div>
        <div class="ref">
            Document
            <b>{{ $documentNumber }}</b>
            <span>{{ $consolidation->reference }}</span>
        </div>
    </div>

    <div class="panels">
        <div class="panel">
            <h2>Importer</h2>
            <div class="row"><span class="k">Name</span><span class="v">{{ $customer?->name ?: 'Unclaimed cargo' }}</span></div>
            @if ($customer?->customer_code)
                <div class="row"><span class="k">Code</span><span class="v mono">{{ $customer->customer_code }}</span></div>
            @endif
            @if ($customer?->phone)
                <div class="row"><span class="k">Phone</span><span class="v">{{ $customer->phone }}</span></div>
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
            <h2>Collection</h2>
            @if ($singleCollector)
                <div class="row"><span class="k">Date and time</span><span class="v">{{ $stamp($collectedFrom) }}</span></div>
                <div class="row"><span class="k">Packages</span><span class="v">{{ $packageCount }} · {{ $totals['cartons'] }} carton(s)</span></div>
            @else
                <div class="row"><span class="k">Collected</span><span class="v">{{ $collectedCount }} of {{ $packageCount }} package(s)</span></div>
                <div class="row"><span class="k">Times</span><span class="v">Per line below</span></div>
            @endif
            @php $figures = \App\Support\CargoMeasure::ordered($cargoMethod ?? null, (float) $totals['weight'], (float) $totals['cbm']); @endphp
            @foreach ($figures as $figure)
                <div class="row">
                    <span class="k">{{ $figure['label'] }}{{ $figure['primary'] ? ' (charged on)' : '' }}</span>
                    <span class="v" @if ($figure['primary']) style="font-weight:700" @endif>{{ number_format($figure['value'], $figure['key'] === 'cbm' ? 3 : 2) }} {{ $figure['unit'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    @if ($singleCollector)
        @php $who = $collectors->first(); @endphp
        <div class="note">
            <b>Collected by.</b> {{ $who['name'] }}@if ($who['relation']) ({{ $who['relation'] }})@endif · {{ $who['phone'] }}
        </div>
    @elseif ($collectors->isNotEmpty())
        <div class="note">
            <b>Collected in more than one visit.</b> Each line carries the person who took that carton and the time they took it.
        </div>
    @else
        <div class="note">
            <b>Not collected yet.</b> No handover is recorded for this shipment, so there is nobody to name.
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width:22%">Shipping mark</th>
                <th style="width:18%">Package</th>
                <th style="width:18%">Tracking</th>
                <th class="num" style="width:8%">Ctns</th>
                <th class="num" style="width:11%">Weight</th>
                <th style="width:23%">Collected by</th>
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
                            {{ $package->collected_by_name }}@if ($package->collected_by_relation) ({{ $package->collected_by_relation }})@endif
                            <span style="display:block;color:var(--muted);font-size:10.4px">{{ $stamp($package->collected_at) }}</span>
                        @else
                            <span style="color:var(--muted)">Not collected</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" style="color:var(--muted)">No packages are attached to this shipment.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total</td>
                <td class="num">{{ $totals['cartons'] }}</td>
                <td class="num">{{ number_format($totals['weight'], 2) }} kg</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <div class="note">
        <b>What this certifies.</b> The packages above were handed over to the person named against each line,
        at the time recorded. Weight, carton count and condition were accepted at the counter. A later claim
        about the contents of a closed carton is a claim about what was packed, not about what was handed over.
    </div>

    <div class="sign">
        <div>Collected by — signature</div>
        <div>Handed over by — {{ $company->name }}</div>
        <div>Official stamp</div>
    </div>

    <div class="foot">
        <span>{{ $company->name }} · {{ $documentNumber }}</span>
        <span>Generated by Spanhaul · {{ $documentDate->format('d M Y H:i') }}</span>
    </div>
</div>
@endsection
