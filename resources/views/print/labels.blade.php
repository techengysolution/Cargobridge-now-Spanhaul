@extends('print.layout', ['documentTitle' => 'Carton labels'])

{{--
    Carton labels for the China warehouse.

    Two labels fit per row on A4, and each label is self-contained so a page
    break can never split one. The shipping mark is printed exactly as
    recorded: that mark is already written on the physical carton and is the
    identifier the warehouse and the importer's supplier both work with.
--}}
@section('content')
{{-- Compact sheet: three labels across, twelve to a sheet (also the first sheet without a group label). The first sheet
     also carries the company header (and the group label when there is one),
     so it takes fewer rows. Every sheet fills top to bottom before the next
     begins, so no sheet holds a single stray label. --}}
@php
    // Sheets hold at most twelve labels. The first sheet also carries the company header,
    // so with a group label it holds six. Labels are then split evenly across the sheets
    // needed (13 becomes 7 + 6, not 12 + 1), so no sheet is left nearly empty.
    $allLabels = collect($labels)->values();
    $firstCapacity = ($groupLabel ?? null) ? 6 : 12;
    $total = $allLabels->count();
    $sheetCount = $total <= $firstCapacity ? 1 : 1 + (int) ceil(($total - $firstCapacity) / 12);
    $sizes = [];
    if ($sheetCount === 1) {
        $sizes = [$total];
    } else {
        // Even split of everything across sheets, with the first sheet capped at its capacity.
        $perSheet = (int) ceil($total / $sheetCount);
        $perSheet = min($perSheet, 12);
        $first = min($firstCapacity, $perSheet);
        $rest = $total - $first;
        $others = $sheetCount - 1;
        $sizes = [$first];
        for ($i = 0; $i < $others; $i++) {
            $left = $others - $i;
            $take = (int) ceil($rest / $left);
            $sizes[] = $take;
            $rest -= $take;
        }
    }
    $chunks = collect();
    $offset = 0;
    foreach ($sizes as $size) {
        if ($size > 0) {
            $chunks->push($allLabels->slice($offset, $size)->values());
        }
        $offset += $size;
    }
@endphp
<style>
    .label-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 3mm; margin-top: 3mm; }
    .label { min-height: 57mm; padding: 2.6mm 3mm; gap: 1mm; border-width: 1px; border-radius: 4px; }
    .label .top { padding-bottom: 1mm; }
    .label .co { font-size: 9px; gap: 4px; }
    .label .co .sq { width: 13px; height: 13px; }
    .label .to { font-size: 8px; line-height: 1.25; }
    .label .mark { font-size: 13px; line-height: 1.15; }
    .label .grid { font-size: 8.6px; gap: .6mm 2mm; }
    .label .grid .k { font-size: 7.4px; }
    .label .bc { margin-top: auto; }
    .label .bc svg { width: 40mm; height: 11mm; margin: 0 auto; }
    .label .bc .val { font-size: 9px; }
    .label .group-chip { font-size: 7.6px; margin-bottom: .5mm; }
    .label .addr { font-size: 7.6px; padding-top: .8mm; line-height: 1.25; }
    @media print { .label-grid { gap: 2.5mm; } }
</style>

@foreach ($chunks as $pageIndex => $pageLabels)
    <div class="sheet">
        @if ($pageIndex === 0)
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
                        <div class="line">{{ $sheetTitle }}</div>
                    </div>
                </div>
                <div class="right">
                    <b>{{ collect($labels)->count() }} label(s)</b><br>
                    Printed {{ $documentDate->format('d M Y, H:i') }}<br>
                    <span style="font-size:9.6px">Cut along the borders. Each label covers one recorded
                    package — attach it to the cartons listed on it.</span>
                </div>
            </div>
        @else
            <div style="font-size:10.6px;color:var(--muted);border-bottom:1px solid var(--line);padding-bottom:6px">
                {{ $company->name }} · {{ $sheetTitle }} (continued)
            </div>
        @endif

        @if (($groupLabel ?? null) && $pageIndex === 0)
            {{-- One barcode for the whole group.
                 The owner, looking at a three-carton sheet: "what happens if
                 there are 200 packages in the consolidation? Are we going to
                 have 200 barcodes? I guess it should be one barcode with all
                 package and detail in it when scanned."
                 He is right about the desk's job: the cartons arrive together
                 and are booked in together, so the group needs one code that
                 can be scanned once. This is that code — the consolidation
                 reference, which the receiving screen resolves to every carton
                 in the group. The per-carton labels below are still printed,
                 because a box travelling alone still has to be identifiable;
                 what changes is that nobody has to scan 200 of them. --}}
            <div class="group-label">
                <div class="group-label-head">
                    <div>
                        <div class="k">Group label · scan to receive every carton below</div>
                        <div class="group-ref">{{ $groupLabel['reference'] }}</div>
                    </div>
                    <div class="group-count">
                        <b>{{ $groupLabel['cartons'] }}</b> carton(s)<br>
                        {{ $groupLabel['packageCount'] }} package record(s)
                    </div>
                </div>
                <div class="group-bc">
                    {!! $groupLabel['barcode'] !!}
                    <div class="val">{{ $groupLabel['reference'] }}</div>
                </div>
                <div class="group-members">
                    @foreach ($groupLabel['trackings'] as $tracking)
                        <span>{{ $tracking }}</span>
                    @endforeach
                </div>
                <div class="addr">
                    {{ $groupLabel['mark'] ?: '— no shipping mark —' }}
                    @if ($groupLabel['destination']) · {{ $groupLabel['destination'] }} @endif
                    @if ($company->china_warehouse_address) · {{ $company->china_warehouse_address }} @endif
                </div>
            </div>
        @endif

        <div class="label-grid">
            @foreach ($pageLabels as $label)
                <div class="label">
                    <div class="top">
                        <div class="co">
                            <span class="sq">
                                @if ($company->logo_data)
                                    <img src="{{ $company->logo_data }}" alt="">
                                @else
                                    {{ strtoupper(substr($company->name, 0, 2)) }}
                                @endif
                            </span>
                            <span>{{ $company->name }}</span>
                        </div>
                        <div class="to">
                            @if ($label['destination'])To: {{ $label['destination'] }}<br>@endif
                            @if ($label['customerCode'])Importer {{ $label['customerCode'] }}@endif
                        </div>
                    </div>

                    <div>
                        <div class="k" style="font-size:9.2px;letter-spacing:.1em;text-transform:uppercase;color:var(--muted)">Shipping mark</div>
                        <div class="mark">{{ $label['mark'] ?: '— no mark —' }}</div>
                    </div>

                    <div class="grid">
                        <div>
                            <div class="k">Package ID</div>
                            <div class="v">{{ $label['packageId'] }}</div>
                        </div>
                        <div>
                            <div class="k">Cartons</div>
                            <div class="v">{{ $label['cartons'] }}</div>
                        </div>
                        <div>
                            {{-- The measure the shipment is read by: CBM for sea
                                 cargo, weight for air cargo. --}}
                            <div class="k">{{ $label['measureKey'] === 'cbm' ? 'Volume' : 'Weight' }}</div>
                            <div class="v">
                                @if ($label['measureKey'] === 'cbm')
                                    {{ $label['cbm'] > 0 ? number_format((float) $label['cbm'], 3).' CBM' : '—' }}
                                @else
                                    {{ $label['weight'] !== null ? number_format((float) $label['weight'], 2).' kg' : '—' }}
                                @endif
                            </div>
                        </div>
                        <div>
                            <div class="k">Destination</div>
                            <div class="v">{{ $label['destination'] ?: 'Ghana' }}</div>
                        </div>
                    </div>

                    <div class="bc">
                        @if (!empty($label['groupReference']))
                            {{-- The owner: "Each carton should carry it group code."
                                 A box that travels alone, or gets separated on the
                                 pallet, still has to say which shipment it belongs
                                 to — and the desk can type this code to pull up the
                                 whole group. Text, not a second barcode: the label
                                 already has one symbol to read, and the code has to
                                 survive a scuff. --}}
                            <div class="group-chip">Group {{ $label['groupReference'] }}</div>
                        @endif
                        {!! $label['barcode'] !!}
                        <div class="val">{{ $label['tracking'] }}</div>
                    </div>

                    <div class="addr">
                        @if ($company->china_warehouse_address){{ $company->china_warehouse_address }}@endif
                        @if ($company->china_warehouse_contact) · {{ $company->china_warehouse_contact }}@endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="foot">
            <span>{{ $company->name }} · {{ $sheetTitle }}</span>
            <span>Page {{ $pageIndex + 1 }} of {{ $chunks->count() }} · Generated by Spanhaul</span>
        </div>
    </div>
@endforeach
@endsection
