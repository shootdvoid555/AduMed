<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
    @font-face { font-family: 'Inter'; font-weight: normal; font-style: normal; src: url('{{ resource_path('fonts/Inter-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: bold;   font-style: normal; src: url('{{ resource_path('fonts/Inter-Bold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: normal; font-style: italic; src: url('{{ resource_path('fonts/Inter-Italic.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: bold;   font-style: italic; src: url('{{ resource_path('fonts/Inter-BoldItalic.ttf') }}') format('truetype'); }
    @page { margin: 150px 36px 60px 36px; }
    body { font-family: 'Inter', sans-serif; font-size: 9pt; color: #000; }
    header { position: fixed; top: -130px; left: 0; right: 0; height: 120px; }
    footer { position: fixed; bottom: -40px; left: 0; right: 0; height: 30px; text-align: center; font-size: 8pt; border-top: 0.5pt solid #000; padding-top: 4px; }
    .head td { vertical-align: top; }
    .sys { font-size: 10pt; font-weight: bold; }
    .title { font-size: 15pt; font-weight: bold; margin: 2px 0; }
    .meta { font-size: 9pt; }
    .small { font-size: 7.5pt; }
    .right { text-align: right; }
    .lbl { font-size: 7.5pt; }
    .val { font-size: 9.5pt; font-weight: bold; margin-bottom: 4px; }
    .rule { border-top: 1.5pt solid #5E7BAB; margin-top: 6px; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { background: #D3DCEB; color: #000; font-weight: bold; padding: 6px 7px; text-align: left; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    table.data td { padding: 5px 7px; border-bottom: 0.5pt solid #C5D0E3; }
    table.data tr.zebra td { background: #EEF2F8; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    table.data tr.total td { border-top: 1pt solid #000; border-bottom: none; font-weight: bold; }
    .r { text-align: right !important; } .c { text-align: center !important; }
    .end { text-align: center; font-style: italic; margin: 14px 0 6px; }
    .note { text-align: center; font-size: 8pt; margin-top: 8px; }
    table.sig { width: 100%; margin-top: 26px; page-break-inside: avoid; }
    table.sig td { width: 46%; vertical-align: bottom; }
    .sigline { border-top: 0.75pt solid #000; padding-top: 3px; }
    .signame { font-weight: bold; }
    .siglabel { font-style: italic; }
</style>
</head>
<body>
<header>
    <table class="head" width="100%"><tr>
        <td width="68%">
            <div class="sys">Adamson University Clinic Management System</div>
            <div class="title">{{ $doc->title }}</div>
            @if($doc->schoolYearLine)<div class="meta">{{ $doc->schoolYearLine }}</div>@endif
            <div class="meta small">{{ $doc->rangeLine }}</div>
            @if($doc->compareLine)<div class="meta small">{{ $doc->compareLine }}</div>@endif
            @if($doc->filterLines)<div class="small">{{ implode('  |  ', $doc->filterLines) }}</div>@endif
        </td>
        <td width="32%" class="right">
            <div class="lbl">Date generated</div><div class="val">{{ $doc->dateLabel() }}</div>
            <div class="lbl">Time generated</div><div class="val">{{ $doc->timeLabel() }}</div>
        </td>
    </tr></table>
    <div class="rule"></div>
</header>

<footer>
    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont('Inter');
            $text = 'Page {PAGE_NUM} of {PAGE_COUNT}';
            $size = 8;
            $w = $fontMetrics->getTextWidth($text, $font, $size);
            $pdf->page_text(($pdf->get_width() - $w) / 2, $pdf->get_height() - 30, $text, $font, $size);
        }
    </script>
</footer>

@foreach($doc->sections as $section)
    @if(($section['position'] ?? 'after') === 'before')
        @include('reports.partials.table', ['title' => $section['title'] ?? null, 'columns' => $section['columns'], 'rows' => $section['rows'], 'note' => $section['note'] ?? null])
    @endif
@endforeach

<table class="data">
    <thead><tr>
        @foreach($doc->columns as $c)
            <th class="{{ ($c['align'] ?? '') === 'right' ? 'r' : (($c['align'] ?? '') === 'center' ? 'c' : '') }}">{{ $c['label'] }}</th>
        @endforeach
    </tr></thead>
    <tbody>
        @forelse($doc->rows as $i => $row)
            <tr class="{{ $i % 2 ? 'zebra' : '' }}">
                @foreach($doc->columns as $c)
                    <td class="{{ ($c['align'] ?? '') === 'right' ? 'r' : (($c['align'] ?? '') === 'center' ? 'c' : '') }}">{{ $row[$c['key']] ?? '' }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($doc->columns) }}" class="c">No data available for the selected filters.</td></tr>
        @endforelse
        @if($doc->totals)
            <tr class="total">
                @foreach($doc->columns as $c)
                    <td class="{{ ($c['align'] ?? '') === 'right' ? 'r' : '' }}">{{ $doc->totals[$c['key']] ?? '' }}</td>
                @endforeach
            </tr>
        @endif
    </tbody>
</table>

@foreach($doc->sections as $section)
    @if(($section['position'] ?? 'after') === 'after')
        @include('reports.partials.table', ['title' => $section['title'] ?? null, 'columns' => $section['columns'], 'rows' => $section['rows'], 'note' => $section['note'] ?? null])
    @endif
@endforeach

@if($doc->truncated)
    <div class="note">Showing the first {{ count($doc->rows) }} of {{ $doc->totalRows }} rows. Narrow the filters or export to Excel.</div>
@endif
<div class="end">*** End of Report ***</div>

<table class="sig"><tr>
    <td>
        <div style="height:34px"></div>
        <div class="sigline"><div class="signame">{{ $doc->generatedBy }}</div>
        @if($doc->generatedByRole)<div>{{ $doc->generatedByRole }}</div>@endif
        <div class="siglabel">Generated by</div></div>
    </td>
    <td width="8%"></td>
    <td>
        @if($doc->approvedBy)
            <div style="height:34px"></div>
            <div class="sigline"><div class="signame">{{ $doc->approvedBy['name'] }}</div>
            @if($doc->approvedBy['role'])<div>{{ $doc->approvedBy['role'] }}</div>@endif
            <div class="siglabel">Approved by</div></div>
        @endif
    </td>
</tr></table>
</body>
</html>
