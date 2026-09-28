{{--
    Shared layout for every PDF a customer or the office receives.

    Deliberately built from tables: the print views use flexbox and CSS grid,
    which a browser renders beautifully and a PDF library cannot. Same facts,
    same presenters — one document, two renderers. The font is the embedded
    Chinese-capable face (see App\Services\DocumentPdf), so a name typed in
    Chinese prints as itself and never as an empty box.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $documentTitle ?? 'Document' }} · {{ $company->name }}</title>
    <style>
        body { font-family: spanhaul, sans-serif; color: #101b21; font-size: 9.6pt; line-height: 1.42; }
        .muted { color: #6f767d; }
        .small { font-size: 8.4pt; }
        .mono { font-family: spanhaul, monospace; letter-spacing: .02em; }
        .brandbar { width: 100%; border-bottom: 2.2pt solid {{ $company->brand_color ?: '#16324F' }}; padding-bottom: 5pt; }
        .brandbar td { vertical-align: top; }
        .mark { width: 38pt; height: 38pt; background: {{ $company->brand_color ?: '#16324F' }}; color: #ffffff;
            text-align: center; font-weight: bold; font-size: 15pt; line-height: 38pt; }
        .mark img { width: 38pt; height: 38pt; }
        .coname { font-size: 14pt; font-weight: bold; letter-spacing: -.2pt; }
        .doctitle { font-size: 15pt; font-weight: bold; text-align: right; }
        .docref { font-size: 10.5pt; font-weight: bold; text-align: right; }
        h2 { font-size: 8.2pt; letter-spacing: 1.1pt; text-transform: uppercase; color: #6f767d; font-weight: bold; margin: 0 0 3pt; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid td { vertical-align: top; padding: 0; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 4pt; }
        table.items th { background: #faf8f4; text-align: left; font-size: 7.8pt; letter-spacing: .8pt;
            text-transform: uppercase; color: #6f767d; padding: 4pt 5pt; border-bottom: .6pt solid #dcd4c6; }
        table.items td { padding: 4pt 5pt; border-bottom: .5pt solid #f0ece3; vertical-align: top; }
        table.items tr.total td { border-top: 1.2pt solid #101b21; font-weight: bold; border-bottom: 0; }
        .num { text-align: right; white-space: nowrap; }
        .panel { border: .6pt solid #dcd4c6; border-radius: 4pt; padding: 6pt 8pt; }
        .panel p { margin: 1pt 0; }
        .panel b { font-weight: bold; }
        .sig { width: 100%; margin-top: 18pt; }
        .sig td { border-top: .7pt solid #101b21; padding-top: 3pt; font-size: 8.4pt; color: #6f767d;
            vertical-align: top; }
        .note { border-left: 2.4pt solid {{ $company->brand_color ?: '#16324F' }}; background: #faf8f4;
            padding: 5pt 7pt; font-size: 8.6pt; color: #6f767d; margin-top: 8pt; }
        .note b { color: #101b21; }
        .stamp { border: 1pt solid #dcd4c6; border-radius: 4pt; text-align: center; padding: 6pt; color: #6f767d; font-size: 8.4pt; }
        .stamp b { display: block; color: #101b21; font-size: 10pt; }
        .label { border: 1pt solid #101b21; border-radius: 4pt; padding: 8pt; }
        .label .top { border-bottom: .6pt solid #dcd4c6; padding-bottom: 4pt; }
        .label .co { font-weight: bold; font-size: 10pt; }
        .label .mark { background: none; color: #101b21; width: auto; height: auto; line-height: 1.2;
            font-size: 14pt; font-weight: bold; text-align: left; }
        .label .k { font-size: 7.4pt; letter-spacing: .8pt; text-transform: uppercase; color: #6f767d; }
        .label .bc { text-align: center; margin-top: 6pt; }
        .label .bc img { height: 34pt; }
        .label .bc .val { font-size: 9pt; letter-spacing: .5pt; }
    </style>
</head>
<body>

@php
    $documentDate = $documentDate ?? now();
    $docTitle = $documentTitle ?? 'Document';
    $docNumber = $documentNumber ?? null;
@endphp

<table class="brandbar">
    <tr>
        <td style="width: 42pt">
            <div class="mark">
                @if ($company->logo_data)
                    <img src="{{ $company->logo_data }}" alt="">
                @else
                    {{ strtoupper(substr((string) $company->name, 0, 2)) }}
                @endif
            </div>
        </td>
        <td style="padding-left: 7pt">
            <div class="coname">{{ $company->name }}</div>
            <div class="small muted">
                {{ $company->ghana_office_address ?: 'Ghana operations' }}
                @if ($company->support_phone) · {{ $company->support_phone }} @endif
                @if ($company->support_email) · {{ $company->support_email }} @endif
            </div>
        </td>
        <td style="width: 34%">
            <div class="doctitle">{{ $docTitle }}</div>
            @if ($docNumber)<div class="docref mono">{{ $docNumber }}</div>@endif
            <div class="small muted">{{ $documentDate->format('d M Y, H:i') }}</div>
        </td>
    </tr>
</table>

@yield('content')

</body>
</html>
