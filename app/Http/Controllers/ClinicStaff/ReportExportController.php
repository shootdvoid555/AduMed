<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Audit\Audit;
use App\Services\Reports\Definitions\ApeCompliance;
use App\Services\Reports\Definitions\ProviderUtilization;
use App\Services\Reports\DocumentBuilder;
use App\Services\Reports\PageSetup;
use App\Services\Reports\PdfExporter;
use App\Services\Reports\ReportDefinition;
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
        if ($report === 'expiring-medicines') {
            ReportController::resolveExpiryWindow($filters);
        }
        $range = ReportRange::fromInput($filters['start_date'] ?? null, $filters['end_date'] ?? null);
        $clinicId = ReportScope::resolve($def, $filters['clinic_id'] ?? null);   // same rule as the page
        $filters['clinic_id'] = $clinicId;
        $compareRange = ReportController::resolveCompareRange($filters, $range);   // same rule and 422s as the page

        $setup = PageSetup::fromRequest($request);
        $doc = $builder->build(
            $def, $filters, $range, $compareRange, $clinicId,
            $request->integer('approved_by') ?: null,
            $request->boolean('show_approved', true),
            $format === 'pdf' ? DocumentBuilder::PDF_ROW_CAP : DocumentBuilder::XLSX_ROW_CAP,
            $this->sections($def, $filters, $range, $compareRange, $clinicId, $builder),
        );

        // A print request still generates a real PDF through the normal format=pdf
        // path; only the audit label differs, so Print is never a second export path.
        $auditFormat = $request->boolean('print') ? 'print' : $format;

        Audit::record(AuditLog::REPORT_EXPORTED, null, ['report' => $report, 'format' => $auditFormat, 'paper' => $setup->paper, 'orientation' => $setup->orientation, 'rows' => count($doc->rows), 'compare' => $filters['compare'] ?? 'none'] + array_diff_key($filters, ['clinic_id' => 0]), $clinicId);

        $name = $report.'-'.now()->format('Ymd-His');

        if ($format === 'pdf') {
            return (new PdfExporter)->render($doc, $setup)->stream("{$name}.pdf");   // inline, opens in a new tab
        }

        return response()->streamDownload(fn () => (new XlsxExporter)->render($doc, $setup)->save('php://output'), "{$name}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Extra tables the screen shows alongside a report's main table, so the
     * export prints exactly what the screen shows. Only Annual Physical Exam
     * Compliance (summary by unit) and Provider Utilization (by staff) have one today.
     *
     * @return list<array{title: string, columns: array, rows: array, position?: 'before'|'after'}>
     */
    private function sections(ReportDefinition $def, array $filters, ?ReportRange $range, ?ReportRange $compareRange, ?int $clinicId, DocumentBuilder $builder): array
    {
        if ($def instanceof ApeCompliance) {
            $personType = $filters['person_type'] ?? 'students';
            $summaryColumns = $def->summaryColumns($personType);

            return [[
                'title' => 'Totals by '.strtolower($summaryColumns[0]['label']),
                'columns' => $summaryColumns,
                'rows' => $def->summaryRows($filters)->all(),
                'position' => 'before',
            ]];
        }

        if ($def instanceof ProviderUtilization) {
            $current = $def->byStaff($filters, $range, $clinicId);

            if ($compareRange) {
                $compared = $def->byStaff($filters, $compareRange, $clinicId);
                $table = $builder->compareTable($current, $compared, $def->compareKey(), 'Staff', $def->compareValue());

                return [[
                    'title' => 'By staff',
                    'columns' => $table['columns'],
                    'rows' => $table['rows'],
                    'position' => 'after',
                ]];
            }

            return [[
                'title' => 'By staff',
                'columns' => $def->byStaffColumns(),
                'rows' => $current->all(),
                'position' => 'after',
            ]];
        }

        return [];
    }
}
