<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\ApeRecord;
use App\Models\InventoryItem;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Reports\Definitions\ApeCompliance;
use App\Services\Reports\Definitions\DispensationSummary;
use App\Services\Reports\Definitions\FootTraffic;
use App\Services\Reports\Definitions\ProviderUtilization;
use App\Services\Reports\DocumentBuilder;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportRegistry;
use App\Support\AcademicYear;
use App\Support\Reports\ReportRange;
use App\Support\Reports\ReportScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(private DocumentBuilder $documentBuilder) {}

    public function index(): Response
    {
        return Inertia::render('ClinicStaff/Reports/ReportsIndex');
    }

    public function diseaseTrend(Request $request): Response
    {
        [$filters, $range, $clinicId, $compareRange] = $this->prepare($request, selectableClinic: true);
        $def = ReportRegistry::find('disease-trend');
        $table = $this->documentBuilder->tableData($def, $filters, $range, $compareRange, $clinicId);

        return Inertia::render('ClinicStaff/Reports/DiseaseTrendReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinicOptions' => ReportScope::selectableOptions(),
            'filters' => $filters,
            'columns' => $table['columns'],
            'rows' => $table['rows'],
            'totals' => $table['totals'],
            'provenance' => app(AnalyticsQueryService::class)->provenance(),
            'scopeLabel' => ReportScope::label($clinicId),
            'approvers' => DocumentBuilder::approvers($clinicId),
            'supportsCompare' => $def->supportsCompare(),
            'availableCompare' => $this->compareOptions($def, $range),
            'preview' => $this->documentBuilder->meta($filters, $range, $compareRange, $clinicId, null, true),
        ]);
    }

    public function outbreakMonitoring(Request $request): Response
    {
        [$filters, $range, $clinicId, $compareRange] = $this->prepare($request);
        $def = ReportRegistry::find('outbreak-monitoring');
        $table = $this->documentBuilder->tableData($def, $filters, $range, $compareRange, $clinicId);

        return Inertia::render('ClinicStaff/Reports/OutbreakMonitoringReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => ReportScope::lockedOptions(),
            'filters' => $filters,
            'columns' => $table['columns'],
            'rows' => $table['rows'],
            'totals' => $table['totals'],
            'approvers' => DocumentBuilder::approvers($clinicId),
            'supportsCompare' => $def->supportsCompare(),
            'availableCompare' => $this->compareOptions($def, $range),
            'preview' => $this->documentBuilder->meta($filters, $range, $compareRange, $clinicId, null, true),
        ]);
    }

    public function patientDemographics(Request $request): Response
    {
        [$filters, $range, $clinicId, $compareRange] = $this->prepare($request);
        $def = ReportRegistry::find('patient-demographics');
        $table = $this->documentBuilder->tableData($def, $filters, $range, $compareRange, $clinicId);

        return Inertia::render('ClinicStaff/Reports/PatientDemographicsReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => ReportScope::lockedOptions(),
            'filters' => $filters,
            'columns' => $table['columns'],
            'rows' => $table['rows'],
            'totals' => $table['totals'],
            'approvers' => DocumentBuilder::approvers($clinicId),
            'supportsCompare' => $def->supportsCompare(),
            'availableCompare' => $this->compareOptions($def, $range),
            'preview' => $this->documentBuilder->meta($filters, $range, $compareRange, $clinicId, null, true),
        ]);
    }

    public function inventoryStatus(Request $request): Response
    {
        [$filters, , $clinicId] = $this->prepare($request);

        return Inertia::render('ClinicStaff/Reports/InventoryStatusReport', [
            'clinics' => ReportScope::lockedOptions(),
            'categories' => InventoryItem::distinct()->pluck('category'),
            'filters' => $filters,
            'columns' => ReportRegistry::find('inventory-status')->columns($filters),
            'rows' => ReportRegistry::find('inventory-status')->rows($filters, null, $clinicId),
            'approvers' => DocumentBuilder::approvers($clinicId),
            'preview' => $this->documentBuilder->meta($filters, null, null, $clinicId, null, true),
        ]);
    }

    public function dispensationSummary(Request $request): Response
    {
        [$filters, $range, $clinicId, $compareRange] = $this->prepare($request);

        $definition = app(DispensationSummary::class);
        $table = $this->documentBuilder->tableData($definition, $filters, $range, $compareRange, $clinicId);
        $warnings = $definition->unreadableCount
            ? ["{$definition->unreadableCount} dispensing record(s) could not be read and are not counted."]
            : [];

        return Inertia::render('ClinicStaff/Reports/DispensationSummaryReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => ReportScope::lockedOptions(),
            'categories' => InventoryItem::distinct()->pluck('category'),
            'filters' => $filters,
            'columns' => $table['columns'],
            'rows' => $table['rows'],
            'totals' => $table['totals'],
            'warnings' => $warnings,
            'approvers' => DocumentBuilder::approvers($clinicId),
            'supportsCompare' => $definition->supportsCompare(),
            'availableCompare' => $this->compareOptions($definition, $range),
            'preview' => $this->documentBuilder->meta($filters, $range, $compareRange, $clinicId, null, true),
        ]);
    }

    public function expiringMedicines(Request $request): Response
    {
        [$filters, , $clinicId] = $this->prepare($request);
        self::resolveExpiryWindow($filters);

        return Inertia::render('ClinicStaff/Reports/ExpiringMedicinesReport', [
            'clinics' => ReportScope::lockedOptions(),
            'filters' => $filters,
            'columns' => ReportRegistry::find('expiring-medicines')->columns($filters),
            'rows' => ReportRegistry::find('expiring-medicines')->rows($filters, null, $clinicId),
            'approvers' => DocumentBuilder::approvers($clinicId),
            'preview' => $this->documentBuilder->meta($filters, null, null, $clinicId, null, true),
        ]);
    }

    public function footTraffic(Request $request): Response
    {
        [$filters, $range, $clinicId, $compareRange] = $this->prepare($request);
        $definition = app(FootTraffic::class);
        $table = $this->documentBuilder->tableData($definition, $filters, $range, $compareRange, $clinicId);

        return Inertia::render('ClinicStaff/Reports/FootTrafficReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => ReportScope::lockedOptions(),
            'filters' => $filters,
            'columns' => $table['columns'],
            'rows' => $table['rows'],
            'totals' => $table['totals'],
            'approvers' => DocumentBuilder::approvers($clinicId),
            'supportsCompare' => $definition->supportsCompare(),
            'availableCompare' => $this->compareOptions($definition, $range),
            'preview' => $this->documentBuilder->meta($filters, $range, $compareRange, $clinicId, null, true),
        ]);
    }

    public function apeCompliance(Request $request): Response
    {
        // APE Compliance has no clinic/branch dimension in its data model
        // (ApeRecord/Student/Employee are university-wide); every role sees
        // the full population, by design. See the PR description.
        [$filters] = $this->prepare($request);

        $definition = app(ApeCompliance::class);
        $personType = $filters['person_type'] ?? 'students';

        return Inertia::render('ClinicStaff/Reports/ApeComplianceReport', [
            'academic_years' => ApeRecord::distinct()->pluck('academic_year')->push(AcademicYear::current())->unique()->sort(),
            'unitOptions' => $definition->unitOptions($personType),
            'filters' => $filters,
            'columns' => $definition->columns(),
            'rows' => $definition->rows($filters, null, null),
            'summaryColumns' => $definition->summaryColumns($personType),
            'summaryRows' => $definition->summaryRows($filters),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, null, null, null, null, true),
        ]);
    }

    public function providerUtilization(Request $request): Response
    {
        [$filters, $range, $clinicId, $compareRange] = $this->prepare($request);
        $definition = app(ProviderUtilization::class);

        $byStaffCurrent = $definition->byStaff($filters, $range, $clinicId);

        if ($compareRange) {
            $byStaffCompared = $definition->byStaff($filters, $compareRange, $clinicId);
            $byStaffTable = $this->documentBuilder->compareTable(
                $byStaffCurrent, $byStaffCompared, $definition->compareKey(), 'Staff', $definition->compareValue(),
            );
            $byStaffColumns = $byStaffTable['columns'];
            $byStaffRows = $byStaffTable['rows'];
        } else {
            $byStaffColumns = $definition->byStaffColumns();
            $byStaffRows = $byStaffCurrent->values()->all();
        }

        return Inertia::render('ClinicStaff/Reports/ProviderUtilizationReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => ReportScope::lockedOptions(),
            'filters' => $filters,
            'rows' => ReportRegistry::find('provider-utilization')->rows($filters, $range, $clinicId),
            'byStaffColumns' => $byStaffColumns,
            'byStaffRows' => $byStaffRows,
            'approvers' => DocumentBuilder::approvers($clinicId),
            'supportsCompare' => $definition->supportsCompare(),
            'availableCompare' => $this->compareOptions($definition, $range),
            'preview' => $this->documentBuilder->meta($filters, $range, $compareRange, $clinicId, null, true),
        ]);
    }

    /**
     * Shared validation, date-range parsing, compare-range resolution and
     * clinic scoping for every report.
     *
     * selectableClinic: true uses ReportScope::selectable() (university-wide
     * reports, where null is always allowed) instead of ReportScope::clinicLock()
     * (every other clinic-filtered report, which locks branch staff to their own clinic).
     *
     * @return array{0: array<string, mixed>, 1: ?ReportRange, 2: ?int, 3: ?ReportRange}
     */
    private function prepare(Request $request, bool $selectableClinic = false): array
    {
        $filters = self::validatedFilters($request);
        $range = ReportRange::fromInput($filters['start_date'] ?? null, $filters['end_date'] ?? null);

        if ($range) {
            $filters = array_merge($filters, $range->toQuery());
        }

        $clinicId = $selectableClinic
            ? ReportScope::selectable($filters['clinic_id'] ?? null)
            : ReportScope::clinicLock($filters['clinic_id'] ?? null);
        $filters['clinic_id'] = $clinicId;

        $compareRange = self::resolveCompareRange($filters, $range);

        return [$filters, $range, $clinicId, $compareRange];
    }

    /**
     * Shared validation rules, reused as-is by the export endpoint
     * (ReportExportController) so a report page and its exports always
     * accept the same query string.
     *
     * @return array<string, mixed>
     */
    public static function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
            'category' => ['nullable', 'string'],
            'stock_status' => ['nullable', 'string', 'in:all,in_stock,out_of_stock'],
            'expiry_window' => ['nullable', 'string', 'in:next_week,next_month,3_months,6_months,12_months,custom'],
            'expiry_from' => ['nullable', 'date', 'required_if:expiry_window,custom'],
            'expiry_to' => ['nullable', 'date', 'required_if:expiry_window,custom', 'after_or_equal:expiry_from'],
            'academic_year' => ['nullable', 'string'],
            'compliance_status' => ['nullable', 'string', 'in:pending,cleared'],
            'source' => ['nullable', 'string', 'in:all,online,walk_in'],
            'person_type' => ['nullable', 'string', 'in:students,student_assistants,employees'],
            'unit' => ['nullable', 'string'],
            'compare' => ['nullable', 'string', 'in:none,previous_period,previous_month,last_year,same_semester_last_year,custom'],
            'compare_start' => ['nullable', 'date', 'required_if:compare,custom'],
            'compare_end' => ['nullable', 'date', 'required_if:compare,custom', 'after_or_equal:compare_start'],
        ]);
    }

    /**
     * Resolves the validated compare filters into a second ReportRange, or
     * null when comparison is off. Shared by every report page (via
     * prepare()) and ReportExportController, so the screen and the exports
     * always resolve the same compared range, with the same 422s.
     */
    public static function resolveCompareRange(array $filters, ?ReportRange $range): ?ReportRange
    {
        $mode = $filters['compare'] ?? 'none';

        if ($mode === 'none' || ! $range) {
            return null;
        }

        if ($mode === 'custom') {
            return ReportRange::fromInput($filters['compare_start'] ?? null, $filters['compare_end'] ?? null);
        }

        $compareRange = match ($mode) {
            // 'previous_period' was retired (no period selector to anchor
            // it); an old link carrying it simply shows no comparison.
            'previous_month' => $range->previousMonth(),
            'last_year' => $range->sameDatesLastYear(),
            'same_semester_last_year' => $range->sameSemesterLastSchoolYear(),
            default => null,
        };

        if ($mode === 'same_semester_last_year' && ! $compareRange) {
            throw ValidationException::withMessages([
                'compare' => 'No matching semester found for the previous school year.',
            ]);
        }

        return $compareRange;
    }

    /**
     * Resolves Expiring Medicines' expiry_window filter into concrete
     * expiry_from/expiry_to (Y-m-d) values merged back into $filters,
     * mirroring how prepare() merges the main date range. Shared by the
     * report page and ReportExportController so both resolve the same
     * window. A no-op for every other report (the filter keys are absent).
     */
    public static function resolveExpiryWindow(array &$filters): void
    {
        $window = $filters['expiry_window'] ?? 'next_month';
        $filters['expiry_window'] = $window;

        if ($window === 'custom') {
            $range = ReportRange::fromInput($filters['expiry_from'] ?? null, $filters['expiry_to'] ?? null);
        } elseif ($window === 'next_week') {
            $range = ReportRange::fromToday(7);
        } else {
            $start = CarbonImmutable::now(config('app.timezone'))->startOfDay();
            $end = match ($window) {
                '3_months' => $start->addMonthsNoOverflow(3),
                '6_months' => $start->addMonthsNoOverflow(6),
                '12_months' => $start->addMonthsNoOverflow(12),
                default => $start->addMonthNoOverflow(),
            };
            $range = new ReportRange($start, $end->endOfDay());
        }

        if ($range) {
            $filters['expiry_from'] = $range->start->toDateString();
            $filters['expiry_to'] = $range->end->toDateString();
        }
    }

    /**
     * The "Compare to" options to offer the client for this report and
     * range, so the client never has to guess what is available.
     *
     * @return list<array{value: string, label: string}>
     */
    private function compareOptions(ReportDefinition $def, ?ReportRange $range): array
    {
        if (! $def->supportsCompare()) {
            return [];
        }

        $options = [
            ['value' => 'previous_month', 'label' => 'Previous month (whole month)'],
            ['value' => 'last_year', 'label' => 'Same dates last year'],
            ['value' => 'same_semester_last_year', 'label' => 'Same semester, previous school year'],
            ['value' => 'custom', 'label' => 'Custom range'],
        ];

        if (! $range || ! $range->sameSemesterLastSchoolYear()) {
            $options = array_values(array_filter($options, fn ($o) => $o['value'] !== 'same_semester_last_year'));
        }

        return $options;
    }
}
