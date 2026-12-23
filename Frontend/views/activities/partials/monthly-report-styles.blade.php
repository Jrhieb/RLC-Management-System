{{-- Print styles shared by the monthly attendance and assistance reports. --}}
    <style>
        @page { size: {{ $paper }} landscape; margin: {{ $marginMm }}mm; }
        body { margin: 0; color: #232124; font: 9pt DejaVu Sans, sans-serif; }
        .report { border-top: 4pt solid #861629; padding-top: 8pt; }
        .sheet + .sheet { page-break-before: always; }
        h1 { font-size: 23pt; margin: 2pt 0 9pt; }
        p { margin: 0; }
        .brand { color: #861629; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .metadata { margin-bottom: 10pt; }
        .metadata td, .signatures td { padding: 0 8pt 3pt 0; vertical-align: top; overflow-wrap: break-word; }
        .metadata strong, .signatures strong { display: block; font-size: 7pt; text-transform: uppercase; }
        .roster { font-size: 7pt; }
        .roster td, .roster th { border: 0.5pt solid #aaa1a3; padding: 1pt; text-align: center; overflow-wrap: break-word; }
        .roster td { height: 10pt; }
        .roster .column-widths td { height: 0; padding: 0; border: 0; line-height: 0; }
        .roster thead, .roster tfoot { background-color: #f2edef; }
        .roster .section-label th { background-color: #861629; color: white; padding: 3pt 0; }
        .roster tbody tr:nth-child(even) { background-color: #f8f6f7; }
        .roster .name, .roster tfoot th { text-align: left; padding-left: 3pt; }
        .legend { margin-top: 7pt; font-size: 7pt; }
        .signatures { margin-top: 18pt; }
        .signatures span { display: block; height: 11pt; border-bottom: 0.5pt solid #aaa1a3; }
        .report-running-text { font-size: 7pt; margin: 0 0 4pt; }
        .report-page-number { text-align: right; margin: 5pt 0 0; }
        .two-up > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 3pt; }
        .two-up .report { padding-top: 4pt; }
        .two-up h1 { font-size: 12pt; margin-bottom: 5pt; }
        .two-up .roster, .two-up .metadata, .two-up .legend, .two-up .brand,
        .two-up .metadata strong, .two-up .signatures strong, .two-up .report-running-text { font-size: 4.5pt; }
        .two-up .roster td, .two-up .roster th { padding: .25pt; }
        .two-up .roster td { height: 6pt; }
        .two-up .signatures { margin-top: 8pt; }
        .roster thead th { overflow-wrap: normal; white-space: nowrap; }
        @if ($grayscale)
            .report { border-color: #353535; }
            .brand { color: #353535; }
            .roster .section-label th { background-color: #353535; }
            .roster thead, .roster tfoot { background-color: #eee; }
            .roster tbody tr:nth-child(even) { background-color: #f6f6f6; }
        @endif
        @unless ($showBackgrounds)
            .roster .section-label th, .roster thead, .roster tfoot, .roster tbody tr:nth-child(even) { background-color: transparent; color: #232124; }
        @endunless
        @if ($print || $preview)
            .sheet { zoom: {{ $scale }}%; }
            @media screen { body { padding: {{ $marginMm }}mm; } .sheet + .sheet { margin-top: 16mm; } }
        @endif
        @media print {
            * { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .print-button { display: none; }
        }
    </style>
