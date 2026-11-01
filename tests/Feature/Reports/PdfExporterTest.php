<?php

use App\Services\Reports\PageSetup;
use App\Services\Reports\PdfExporter;
use App\Services\Reports\ReportDocument;
use Carbon\CarbonImmutable;

function pdfExporterDoc(array $rows): ReportDocument
{
    return new ReportDocument(
        title: 'Test Report',
        schoolYearLine: '',
        rangeLine: 'Jul 1, 2026',
        compareLine: null,
        filterLines: [],
        columns: [['key' => 'name', 'label' => 'Name']],
        rows: $rows,
        totals: null,
        generatedAt: CarbonImmutable::parse('2026-07-01 09:00'),
        generatedBy: 'Tester',
        generatedByRole: 'Nurse',
        approvedBy: null,
    );
}

/** Decompressed content streams of a PDF, so drawn text can be searched. */
function pdfStreams(string $pdf): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);

    // Text is written as UTF-16, so drop the high bytes before searching.
    return str_replace("\0", '', implode("\n", array_map(fn ($s) => @gzuncompress($s) ?: $s, $m[1])));
}

it('renders report pdfs with php execution disabled', function () {
    $pdf = (new PdfExporter)->render(pdfExporterDoc([['name' => 'A']]), new PageSetup);

    expect($pdf->getDomPDF()->getOptions()->getIsPhpEnabled())->toBeFalse();
});

it('does not execute embedded php from report data', function () {
    $marker = sys_get_temp_dir().'/adumed-pdf-php-'.uniqid();
    $payload = '<script type="text/php">touch('.var_export($marker, true).');</script>';

    (new PdfExporter)->render(pdfExporterDoc([['name' => $payload]]), new PageSetup)->output();

    expect(file_exists($marker))->toBeFalse();
});

it('still stamps page numbers on every page', function () {
    $rows = array_map(fn ($i) => ['name' => "Row {$i}"], range(1, 120));

    $out = pdfStreams((new PdfExporter)->render(pdfExporterDoc($rows), new PageSetup)->output());

    expect(str_contains($out, 'Page 1 of'))->toBeTrue()
        ->and(str_contains($out, 'Page 2 of'))->toBeTrue();
});
