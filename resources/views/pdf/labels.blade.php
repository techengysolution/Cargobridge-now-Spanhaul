@extends('pdf.layout', ['documentTitle' => 'Carton labels'])

{{--
    Carton labels as a PDF: 88mm each, four to a sheet, same as the print view.

    A label is what a warehouse phone has to read and a warehouse hand has to
    trust, so the barcode is the carton's own tracking number and the mark
    prints exactly as recorded — that mark is already written on the physical
    box, and a label that disagrees with the box is worse than no label.
--}}
@section('content')

<table style="width: 100%; border-collapse: separate; border-spacing: 0 0">
    @foreach ($labels->chunk(2) as $row)
        <tr>
            @foreach ($row as $label)
                <td style="width: 50%; padding: 0 3mm 3mm 0; vertical-align: top">
                    <div class="label">
                        <table class="grid top">
                            <tr>
                                <td>
                                    <div class="co">{{ $company->name }}</div>
                                </td>
                                <td style="text-align: right" class="small muted">
                                    @if ($label['destination']){{ $label['destination'] }}<br>@endif
                                    @if ($label['customerCode']){{ $label['customerCode'] }}@endif
                                </td>
                            </tr>
                        </table>

                        <div class="k" style="margin-top: 5pt">Shipping mark</div>
                        <div class="mark">{{ $label['mark'] ?: '—' }}</div>

                        <table class="grid" style="margin-top: 4pt">
                            <tr>
                                <td style="width: 50%">
                                    <div class="k">Package</div>
                                    <div class="mono">{{ $label['packageId'] }}</div>
                                </td>
                                <td style="width: 50%">
                                    <div class="k">Cartons / weight</div>
                                    <div class="mono">{{ $label['cartons'] }}@if ($label['weight']) · {{ number_format((float) $label['weight'], 2) }} kg @endif</div>
                                </td>
                            </tr>
                        </table>

                        <div class="bc">
                            {!! $label['barcode'] !!}
                            <div class="mono val">{{ $label['tracking'] }}</div>
                            @if ($label['groupReference'])
                                <div class="small mono">Group {{ $label['groupReference'] }}</div>
                            @endif
                        </div>
                    </div>
                </td>
            @endforeach
            @if ($row->count() === 1)
                <td style="width: 50%"></td>
            @endif
        </tr>
    @endforeach
</table>

<div class="note small">
    <b>88mm labels, four to a sheet.</b> Print at 100% — "fit to page" shrinks the barcode and a handheld
    scanner will refuse it. The mark on the label matches the mark on the carton; where they disagree, the
    carton is right.
</div>

@endsection
