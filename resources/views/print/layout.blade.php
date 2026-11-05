{{--
    Base layout for every printable document.

    Deliberately self-contained: no external fonts, no CDN, no JavaScript. A
    document must print identically on the office printer, in the warehouse on
    a phone, and in a browser that has never seen the internet today. The
    browser's own print dialog is the PDF generator.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $documentTitle ?? 'Document' }} · {{ $company->name }}</title>
    @php $documentDate = $documentDate ?? now(); @endphp
    <style>
        /* House style v1. The faces are served from /fonts, so a printed document
           never depends on the front-end bundle: a bill printed from a warehouse
           phone on a poor connection waits on nothing but its own markup. */
        @font-face{font-family:'Plex';src:url('/fonts/IBMPlexSans-400.woff2') format('woff2');font-weight:400;font-display:swap}
        @font-face{font-family:'Plex';src:url('/fonts/IBMPlexSans-600.woff2') format('woff2');font-weight:600;font-display:swap}
        @font-face{font-family:'Plex';src:url('/fonts/IBMPlexSans-700.woff2') format('woff2');font-weight:700;font-display:swap}
        @font-face{font-family:'PlexMono';src:url('/fonts/IBMPlexMono-400.woff2') format('woff2');font-weight:400;font-display:swap}
        :root{
            --ink:#101B21; --muted:#6F767D; --line:#DCD4C6; --line-soft:#F0ECE3;
            --brand:{{ $company->brand_color ?: '#16324F' }};
            --paper:#FFFFFF; --tint:#FAF8F4;
        }
        *{box-sizing:border-box;margin:0;padding:0}
        body{
            font-family:'Plex','Helvetica Neue',Helvetica,Arial,"Noto Sans",system-ui,sans-serif;
            color:var(--ink); background:#F4F1EA; font-size:12.4px; line-height:1.5;
            -webkit-print-color-adjust:exact; print-color-adjust:exact;
        }
        .sheet{
            width:210mm; min-height:297mm; margin:0 auto; background:var(--paper);
            padding:14mm 15mm; display:flex; flex-direction:column;
        }
        .sheet + .sheet{margin-top:10mm}

        /* ---------- header ---------- */
        .head{display:flex; justify-content:space-between; gap:16px; align-items:flex-start;
            border-bottom:2.5px solid var(--brand); padding-bottom:11px}
        .brand{display:flex; gap:11px; align-items:center}
        .brand .mark{width:46px; height:46px; border-radius:9px; overflow:hidden; flex:0 0 46px;
            display:flex; align-items:center; justify-content:center; background:var(--brand); color:#fff;
            font-weight:700; font-size:17px; letter-spacing:.02em}
        .brand .mark img{width:100%; height:100%; object-fit:contain}
        .brand .name{font-size:19px; font-weight:700; letter-spacing:-.02em; line-height:1.15}
        .brand .line{font-size:10.6px; color:var(--muted); margin-top:2px}
        .head .right{text-align:right; font-size:10.8px; color:var(--muted); line-height:1.5; max-width:74mm}
        .head .right b{color:var(--ink)}

        /* ---------- title ---------- */
        .title{margin:16px 0 12px; display:flex; justify-content:space-between; align-items:flex-end; gap:14px}
        .title h1{font-size:21px; letter-spacing:-.02em; font-weight:700}
        .title .ref{font-size:11px; color:var(--muted); text-align:right}
        .title .ref b{display:block; font-size:14px; color:var(--ink); font-family:'PlexMono','SFMono-Regular',Menlo,Consolas,monospace}

        /* ---------- panels ---------- */
        .panels{display:flex; gap:10px; margin-bottom:13px}
        .panel{flex:1; border:1px solid var(--line); border-radius:7px; padding:9px 11px}
        .panel h2{font-size:9.4px; letter-spacing:.16em; text-transform:uppercase; color:var(--muted);
            font-weight:700; margin-bottom:5px}
        .panel .big{font-size:13.4px; font-weight:600}
        .panel .row{display:flex; justify-content:space-between; gap:10px; font-size:11.6px; padding:1.5px 0}
        .panel .row .k{color:var(--muted)}
        .panel .row .v{font-weight:600; text-align:right}

        /* ---------- tables ---------- */
        table{width:100%; border-collapse:collapse}
        thead th{background:var(--tint); text-align:left; font-size:9.2px; letter-spacing:.13em;
            text-transform:uppercase; color:var(--muted); font-weight:700; padding:7px 8px;
            border-bottom:1px solid var(--line)}
        tbody td{padding:7px 8px; border-bottom:1px solid var(--line-soft); vertical-align:top}
        tbody tr:last-child td{border-bottom:1px solid var(--line)}
        .num{text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums}
        .mono{font-family:'PlexMono','SFMono-Regular',Menlo,Consolas,monospace; font-size:11.4px}
        tfoot td{padding:8px; font-weight:600; border-top:2px solid var(--ink)}
        tfoot tr.sub td{border-top:0; font-weight:400; color:var(--muted)}

        /* ---------- totals ---------- */
        .totals{margin-top:12px; display:flex; justify-content:flex-end}
        .totals table{width:82mm}
        .totals td{padding:5px 8px; border-bottom:1px solid var(--line-soft)}
        .totals tr:last-child td{border-bottom:0; border-top:2px solid var(--ink); font-weight:700; font-size:13.4px}
        .totals .k{color:var(--muted)}
        .words{margin-top:9px; font-size:11.6px}
        .words b{font-weight:600}

        /* ---------- notes and signatures ---------- */
        .note{margin-top:12px; border-left:3px solid var(--brand); background:var(--tint);
            padding:8px 11px; font-size:11px; color:var(--muted)}
        .note b{color:var(--ink)}
        .sign{display:flex; gap:22px; margin-top:auto; padding-top:20px}
        .sign div{flex:1; border-top:1px solid var(--ink); padding-top:5px; font-size:10.4px; color:var(--muted)}
        .foot{margin-top:14px; border-top:1px solid var(--line); padding-top:7px;
            font-size:9.8px; color:var(--muted); display:flex; justify-content:space-between; gap:14px}
        .stamp{border:1.5px solid var(--line); border-radius:7px; padding:7px 10px; font-size:10.4px;
            color:var(--muted); text-align:center}
        .stamp b{display:block; color:var(--ink); font-size:12px}

        /* ---------- carton labels ---------- */
        .label-grid{display:grid; grid-template-columns:repeat(2,1fr); gap:6mm; margin-top:4mm}
        /* 88mm is the budget: four labels to a sheet. `height:auto` with a
           min-height means a label that ever outgrows its box grows instead of
           printing its address line through the border — which is what the
           group code briefly did. The tighter gap and padding buy back the room
           the chip needs. */
        .label{border:1.4px solid var(--ink); border-radius:6px; padding:4mm; display:flex;
            flex-direction:column; gap:1.8mm; height:auto; min-height:88mm; break-inside:avoid; page-break-inside:avoid}
        .label .top{display:flex; justify-content:space-between; align-items:center; gap:6px;
            border-bottom:1px solid var(--line); padding-bottom:2mm}
        .label .co{display:flex; align-items:center; gap:6px; font-weight:700; font-size:12px}
        .label .co .sq{width:18px; height:18px; border-radius:4px; background:var(--brand); color:#fff;
            display:flex; align-items:center; justify-content:center; font-size:9.2px}
        .label .co .sq img{width:100%; height:100%; object-fit:contain; border-radius:4px}
        .label .to{font-size:10px; color:var(--muted); text-align:right; line-height:1.35}
        .label .mark{font-family:'PlexMono','SFMono-Regular',Menlo,Consolas,monospace; font-size:17px; font-weight:700;
            letter-spacing:-.01em; word-break:break-word}
        .label .grid{display:grid; grid-template-columns:1fr 1fr; gap:1.4mm; font-size:10.2px}
        .label .grid .k{color:var(--muted); font-size:9.2px; letter-spacing:.1em; text-transform:uppercase}
        .label .grid .v{font-weight:600}
        .label .bc{margin-top:auto; text-align:center}
        /* The group code, on every carton label. Small and quiet: it is not
           the carton's identity, it is the shipment the carton belongs to. */
        .label .group-chip{display:inline-block; margin-bottom:.8mm; border:1px solid var(--ink);
            border-radius:999px; padding:.5mm 2.6mm; font-family:'PlexMono','SFMono-Regular',Menlo,Consolas,monospace;
            font-size:10.4px; font-weight:700; letter-spacing:.06em}
        /* Scale the barcode up to the full label width: a wider, bolder
           symbol is what a handheld scanner reads first time. */
        .label .bc svg{display:block; width:100%; height:auto; margin:0 auto}
        .label .bc .val{font-family:'PlexMono','SFMono-Regular',Menlo,Consolas,monospace; font-size:11.4px;
            letter-spacing:.06em; margin-top:1mm}
        .label .addr{font-size:9.4px; color:var(--muted); border-top:1px dashed var(--line); padding-top:1.6mm; line-height:1.3}

        @media print{
            body{background:#fff; font-size:11.9px}
            /* Fill the printable area so signature blocks sit at the foot of
               the sheet instead of floating in the middle of the page. */
            .sheet{width:auto; min-height:265mm; margin:0; padding:0; display:flex}
            .sheet + .sheet{margin:0; break-before:page; page-break-before:always}
            /* Print is denser than screen: paper is the point, not spacing. */
            thead th{padding:5px 8px}
            tbody td{padding:5px 8px}
            .note{padding:7px 10px}
            /* Keep the blocks that carry meaning together. A signature strip or
               a total split across two sheets is how disputes start. */
            .head, .title, .panels, .totals, .note, .sign, .foot{
                break-inside:avoid; page-break-inside:avoid;
            }
            tr{break-inside:avoid; page-break-inside:avoid}
            .no-print{display:none !important}
            @page{size:A4 portrait; margin:13mm 14mm}
        }
        .no-print{position:fixed; right:14px; bottom:14px; background:var(--ink); color:#fff;
            border-radius:999px; padding:9px 16px; font-size:12px; cursor:pointer; border:0;
            box-shadow:0 8px 24px rgba(11,31,51,.28); font-weight:600}
        @media print{.no-print{display:none}}
    .group-label { border: 2px solid #16324F; border-radius: 6px; padding: 12px 14px; margin-bottom: 12px; break-inside: avoid; }
    .group-label-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; }
    .group-label .k { font-size: 9.2px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
    .group-ref { font-size: 21px; font-weight: 800; letter-spacing: .5px; color: #16324F; margin-top: 2px; }
    .group-count { font-size: 10.5px; text-align: right; color: #374151; }
    .group-count b { font-size: 17px; }
    .group-bc { text-align: center; margin: 8px 0 6px; }
    .group-bc svg { width: 100%; height: auto; max-height: 82px; }
    .group-bc .val { font-size: 12.5px; letter-spacing: 3px; font-weight: 700; margin-top: 2px; }
    .group-members { display: flex; flex-wrap: wrap; gap: 3px 12px; font-size: 10.5px; color: #374151; margin-top: 4px; }
    .group-members span { font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>
@yield('content')
<script nonce="{{ $cspNonce ?? '' }}">
    // Staff can print from the page itself; the shortcut matches the browser's
    // own, and the button hides itself when printed.
    document.addEventListener('keydown', function (event) {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'p') { return; }
        if (event.key === 'Enter') { window.print(); }
    });
</script>
<button class="no-print" onclick="window.print()">Print this document (or press Enter)</button>
</body>
</html>
