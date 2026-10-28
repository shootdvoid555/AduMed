<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\ApeRecord;
use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Reports\Definitions\ApeCompliance;
use App\Services\Reports\Definitions\DispensationSummary;
use App\Services\Reports\Definitions\FootTraffic;
use App\Services\Reports\Definitions\ProviderUtilization;
use App\Services\Reports\DocumentBuilder;
use App\Services\Reports\ReportRegistry;
use App\Support\AcademicYear;
use App\Support\Reports\ReportRange;
use App\Support\Reports\ReportScope;
use Illuminate\Http\Request;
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
        [$filters, $range, $clinicId] = $this->prepare($request, selectableClinic: true);

        return Inertia::render('ClinicStaff/Reports/DiseaseTrendReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinicOptions' => ReportScope::selectableOptions(),
            'filters' => $filters,
            'rows' => ReportRegistry::find('disease-trend')->rows($filters, $range, $clinicId),
            'provenance' => app(AnalyticsQueryService::class)->provenance(),
            'scopeLabel' => ReportScope::label($clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, $range, $clinicId, null, true),
        ]);
    }

    public function outbreakMonitoring(Request $request): Response
    {
        [$filters, $range, $clinicId] = $this->prepare($request);

        return Inertia::render('ClinicStaff/Reports/OutbreakMonitoringReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => ReportRegistry::find('outbreak-monitoring')->rows($filters, $range, $clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, $range, $clinicId, null, true),
        ]);
    }

    public function patientDemographics(Request $request): Response
    {
        [$filters, $range, $clinicId] = $this->prepare($request);

        return Inertia::render('ClinicStaff/Reports/PatientDemographicsReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => ReportRegistry::find('patient-demographics')->rows($filters, $range, $clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, $range, $clinicId, null, true),
        ]);
    }

    public function inventoryStatus(Request $request): Response
    {
        [$filters, , $clinicId] = $this->prepare($request);

        return Inertia::render('ClinicStaff/Reports/InventoryStatusReport', [
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'categories' => InventoryItem::distinct()->pluck('category'),
            'filters' => $filters,
            'rows' => ReportRegistry::find('inventory-status')->rows($filters, null, $clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, null, $clinicId, null, true),
        ]);
    }

    public function dispensationSummary(Request $request): Response
    {
        [$filters, $range, $clinicId] = $this->prepare($request);

        $definition = app(DispensationSummary::class);
        $rows = $definition->rows($filters, $range, $clinicId);
        $warnings = $definition->unreadableCount
            ? ["{$definition->unreadableCount} dispensing record(s) could not be read and are not counted."]
            : [];

        return Inertia::render('ClinicStaff/Reports/DispensationSummaryReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'categories' => InventoryItem::distinct()->pluck('category'),
            'filters' => $filters,
            'rows' => $rows,
            'warnings' => $warnings,
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, $range, $clinicId, null, true),
        ]);
    }

    public function expiringMedicines(Request $request): Response
    {
        [$filters, , $clinicId] = $this->prepare($request);

        return Inertia::render('ClinicStaff/Reports/ExpiringMedicinesReport', [
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => ReportRegistry::find('expiring-medicines')->rows($filters, null, $clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, null, $clinicId, null, true),
        ]);
    }

    public function footTraffic(Request $request): Response
    {
        [$filters, $range, $clinicId] = $this->prepare($request);
        $definition = app(FootTraffic::class);

        return Inertia::render('ClinicStaff/Reports/FootTrafficReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'columns' => $definition->columns($filters),
            'rows' => $definition->rows($filters, $range, $clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, $range, $clinicId, null, true),
        ]);
    }

    public function apeCompliance(Request $request): Response
    {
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
            'preview' => $this->documentBuilder->meta($filters, null, null, null, true),
        ]);
    }

    public function providerUtilization(Request $request): Response
    {
        [$filters, $range, $clinicId] = $this->prepare($request);
        $definition = app(ProviderUtilization::class);

        return Inertia::render('ClinicStaff/Reports/ProviderUtilizationReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => ReportRegistry::find('provider-utilization')->rows($filters, $range, $clinicId),
            'byStaffColumns' => $definition->byStaffColumns(),
            'byStaffRows' => $definition->byStaff($filters, $range, $clinicId),
            'approvers' => DocumentBuilder::approvers(),
            'preview' => $this->documentBuilder->meta($filters, $range, $clinicId, null, true),
        ]);
    }

    /**
     * Shared validation, date-range parsing and clinic scoping for every report.
     *
     * selectableClinic: true uses ReportScope::selectable() (university-wide
     * reports, where null is always allowed) instead of ReportScope::clinicLock()
     * (every other clinic-filtered report, which locks branch staff to their own clinic).
     *
     * @return array{0: array<string, mixed>, 1: ?ReportRange, 2: ?int}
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

        return [$filters, $range, $clinicId];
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
            'months_window' => ['nullable', 'integer', 'in:3,6,12'],
            'academic_year' => ['nullable', 'string'],
            'compliance_status' => ['nullable', 'string', 'in:pending,cleared'],
            'source' => ['nullable', 'string', 'in:all,online,walk_in'],
            'person_type' => ['nullable', 'string', 'in:students,student_assistants,employees'],
            'unit' => ['nullable', 'string'],
        ]);
    }
}
