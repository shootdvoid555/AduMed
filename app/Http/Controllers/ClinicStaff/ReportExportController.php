<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Audit\Audit;
use App\Services\Reports\DocumentBuilder;
use App\Services\Reports\PageSetup;
use App\Services\Reports\PdfExporter;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\XlsxExporter;
use App\Support\Reports\ReportRange;
use App\Support\Reports\ReportScope;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportExportController extends Controller
{
    public function __invoke(Request $request, string $report, string $format, DocumentBuilder $builder): Response
    {
        $def = ReportRegistry::find($report);
        $filters = ReportController::validatedFilters($request);          // same rules as the page (task 3)
        $range = ReportRange::fromInput($filters['start_date'] ?? null, $filters['end_date'] ?? null);
        $clinicId = ReportScope::resolve($def, $filters['clinic_id'] ?? null);   // same rule as the page

        $setup = PageSetup::fromRequest($request);
        $doc = $builder->build(
            $def, $filters, $range, $clinicId,
            $request->integer('approved_by') ?: null,
            $request->boolean('show_approved', true),
            $format === 'pdf' ? DocumentBuilder::PDF_ROW_CAP : DocumentBuilder::XLSX_ROW_CAP,
        );

        Audit::record(AuditLog::REPORT_EXPORTED, null, ['report' => $report, 'format' => $format, 'paper' => $setup->paper, 'orientation' => $setup->orientation, 'rows' => count($doc->rows)] + array_diff_key($filters, ['clinic_id' => 0]), $clinicId);

        $name = $report.'-'.now()->format('Ymd-His');

        if ($format === 'pdf') {
            return (new PdfExporter)->render($doc, $setup)->stream("{$name}.pdf");   // inline, opens in a new tab
        }

        return response()->streamDownload(fn () => (new XlsxExporter)->render($doc, $setup)->save('php://output'), "{$name}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
