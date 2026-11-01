<?php

use App\Services\Reports\PageSetup;
use App\Services\Reports\ReportDocument;
use App\Services\Reports\XlsxExporter;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

function colorTestDocument(): ReportDocument
{
    return new ReportDocument(
        title: 'Color Test Report',
        schoolYearLine: 'S.Y. 2026-2027, 1st Semester',
        rangeLine: 'Aug 1, 2026 to Aug 1, 2026  |  All Branches',
        compareLine: null,
        filterLines: [],
        columns: [
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'total', 'label' => 'Total', 'align' => 'right', 'total' => true],
        ],
        rows: [
            ['name' => 'Row One', 'total' => 3],
            ['name' => 'Row Two', 'total' => 5],
        ],
        totals: ['name' => 'Total', 'total' => 8],
        generatedAt: CarbonImmutable::now(),
        generatedBy: 'Test User',
        generatedByRole: 'Director',
        approvedBy: null,
    );
}

it('uses the v4 blue tints in the pdf html source, with no old grays left', function () {
    $html = view('reports.document', ['doc' => colorTestDocument()])->render();
    $lower = strtolower($html);

    expect($lower)->toContain('#d3dceb')
        ->toContain('#eef2f8')
        ->toContain('#c5d0e3')
        ->toContain('#5e7bab')
        ->not->toContain('#404040')
        ->not->toContain('#f2f2f2')
        ->not->toContain('#bfbfbf');
});

it('uses the v4 fills in the exported xlsx, and keeps the sheet protected', function () {
    $xlsx = (new XlsxExporter)->render(colorTestDocument(), new PageSetup);

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $xlsx->save($path);
    $sheet = IOFactory::load($path)->getActiveSheet();
    unlink($path);

    $headerFill = $sheet->getCell('A6')->getStyle()->getFill()->getStartColor()->getRGB();
    $altRowFill = $sheet->getCell('A8')->getStyle()->getFill()->getStartColor()->getRGB();

    expect($headerFill)->toBe('D3DCEB')
        ->and($altRowFill)->toBe('EEF2F8')
        ->and($sheet->getProtection()->getSheet())->toBeTrue();
});
