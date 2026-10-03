<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\ApeRecord;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\College;
use App\Models\Department;
use App\Models\DispensingRecord;
use App\Models\Employee;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\OutbreakAnalyticsService;
use App\Support\Rbac\Role;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ClinicStaff/Reports/ReportsIndex');
    }

    public function diseaseTrend(Request $request): Response
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        $rows = collect();

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();

            $rows = StudentAppointment::query()
                ->where('status', 'completed')
                ->whereBetween('scheduled_at', [$startDate, $endDate])
                ->when(
                    ! empty($filters['clinic_id']),
                    fn ($query) => $query->where('clinic_id', $filters['clinic_id']),
                )
                ->select('consultation_symptoms')
                ->get()
                ->flatMap(fn (StudentAppointment $appointment) => OutbreakAnalyticsService::extractSymptomLabels(
                    $appointment->consultation_symptoms,
                ))
                ->countBy()
                ->sortDesc()
                ->map(fn (int $total, string $disease) => ['disease' => $disease, 'total' => $total])
                ->values();
        }

        return Inertia::render('ClinicStaff/Reports/DiseaseTrendReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function inventoryStatus(Request $request): Response
    {
        $filters = $request->validate([
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
            'category' => ['nullable', 'string'],
            'stock_status' => ['nullable', 'string', 'in:all,in_stock,out_of_stock'],
        ]);

        $staff = auth()->user()?->clinicStaff;
        $isAdmin = ! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal();

        $query = InventoryItem::query();

        // For admin users only, apply explicit clinic filter. Regular staff rely on ClinicScope.
        if ($isAdmin && ! empty($filters['clinic_id'])) {
            $query->withoutGlobalScopes([ClinicScope::class])->where(function ($q) use ($filters) {
                $q->where('clinic_id', $filters['clinic_id'])
                    ->orWhereNull('clinic_id');
            });
        }

        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        $items = $query->orderBy('name')->get();

        $rows = $items->map(fn (InventoryItem $item) => [
            'item_name' => $item->name,
            'category' => $item->category,
            'critical_threshold' => $item->critical_threshold,
            'quantity' => $item->quantity,
            'status' => $item->statusLabel(),
        ])->filter(function ($row) use ($filters) {
            if (empty($filters['stock_status']) || $filters['stock_status'] === 'all') {
                return true;
            }
            if ($filters['stock_status'] === 'out_of_stock') {
                // Strictly zero/negative quantity — "critical" (low but > 0)
                // is a distinct status and should not appear in this bucket.
                return $row['status'] === 'out_of_stock';
            }
            return $row['status'] === 'in_stock' || $row['status'] === 'low_stock' || $row['status'] === 'critical';
        })->values();

        return Inertia::render('ClinicStaff/Reports/InventoryStatusReport', [
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'categories' => InventoryItem::distinct()->pluck('category'),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function outbreakMonitoring(Request $request): Response
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        $rows = collect();

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();

            $rows = StudentAppointment::query()
                ->where('status', 'completed')
                ->whereBetween('scheduled_at', [$startDate, $endDate])
                ->when(
                    ! empty($filters['clinic_id']),
                    fn ($query) => $query->where('clinic_id', $filters['clinic_id']),
                )
                ->select('consultation_symptoms')
                ->get()
                ->flatMap(fn (StudentAppointment $appointment) => OutbreakAnalyticsService::extractSymptomLabels(
                    $appointment->consultation_symptoms,
                ))
                ->countBy()
                ->sortDesc()
                ->map(fn (int $total, string $disease) => ['disease' => $disease, 'total' => $total])
                ->values();
        }

        return Inertia::render('ClinicStaff/Reports/OutbreakMonitoringReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function patientDemographics(Request $request): Response
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        $rows = collect();

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();

            $appointments = StudentAppointment::query()
                ->whereBetween('scheduled_at', [$startDate, $endDate])
                ->when(
                    ! empty($filters['clinic_id']),
                    fn ($query) => $query->where('clinic_id', $filters['clinic_id']),
                )
                ->with('student.college')
                ->get()
                ->groupBy(fn (StudentAppointment $apt) => $apt->student?->college?->name ?? 'Unknown');

            $total = $appointments->sum(fn ($group) => count($group));

            $rows = $appointments
                ->map(fn ($group, $college) => [
                    'college' => $college,
                    'total_patients' => count($group),
                    'percentage' => $total > 0 ? round((count($group) / $total) * 100, 2) : 0,
                ])
                ->sortByDesc('total_patients')
                ->values();
        }

        return Inertia::render('ClinicStaff/Reports/PatientDemographicsReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function dispensationSummary(Request $request): Response
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
            'category' => ['nullable', 'string'],
        ]);

        $rows = collect();

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();

            $records = DispensingRecord::query()
                ->whereBetween('created_at', [$startDate, $endDate])
                ->when(
                    ! empty($filters['clinic_id']),
                    fn ($query) => $query->where('clinic_id', $filters['clinic_id']),
                )
                ->select('dispensed_items')
                ->get();

            $categoryMap = InventoryItem::withoutGlobalScope(ClinicScope::class)->distinct()->pluck('category', 'name')->toArray();

            $summary = [];
            foreach ($records as $record) {
                if (is_array($record->dispensed_items)) {
                    foreach ($record->dispensed_items as $item) {
                        $name = $item['name'] ?? 'Unknown';
                        $category = $categoryMap[$name] ?? 'Unknown';

                        if (! empty($filters['category']) && $category !== $filters['category']) {
                            continue;
                        }

                        if (! isset($summary[$name])) {
                            $summary[$name] = [
                                'item_name' => $name,
                                'category' => $category,
                                'total_quantity' => 0,
                            ];
                        }

                        $summary[$name]['total_quantity'] += (int) ($item['quantity'] ?? 0);
                    }
                }
            }

            $rows = collect($summary)->sortByDesc('total_quantity')->values();
        }

        return Inertia::render('ClinicStaff/Reports/DispensationSummaryReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'categories' => InventoryItem::distinct()->pluck('category'),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function expiringMedicines(Request $request): Response
    {
        $filters = $request->validate([
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
            'months_window' => ['nullable', 'integer', 'in:3,6,12'],
        ]);

        $months_window = (int) ($filters['months_window'] ?? 3);

        $query = InventoryBatch::query()
            ->with(['item' => fn ($q) => $q->withoutGlobalScope(ClinicScope::class)])
            ->where('expiry_date', '<=', now()->addMonths($months_window));

        if (! empty($filters['clinic_id'])) {
            $query->whereHas('item', fn ($q) => $q->withoutGlobalScope(ClinicScope::class)->where('clinic_id', $filters['clinic_id']));
        }

        $batches = $query->orderBy('expiry_date')->get();

        $rows = $batches->map(fn (InventoryBatch $batch) => [
            'item_name' => $batch->item->name,
            'batch_number' => $batch->batch_number ?? 'N/A',
            'current_stock' => $batch->quantity_remaining,
            'expiry_date' => $batch->expiry_date->toDateString(),
            'status' => $batch->expiry_date->isPast() ? 'expired' : 'expiring',
        ])->values();

        return Inertia::render('ClinicStaff/Reports/ExpiringMedicinesReport', [
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function footTraffic(Request $request): Response
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        $rows = collect();

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();

            $appointments = StudentAppointment::query()
                ->whereBetween('scheduled_at', [$startDate, $endDate])
                ->when(
                    ! empty($filters['clinic_id']),
                    fn ($query) => $query->where('clinic_id', $filters['clinic_id']),
                )
                ->get()
                ->groupBy(fn (StudentAppointment $apt) => $apt->scheduled_at->toDateString());

            $rows = $appointments
                ->map(fn ($dayGroup, $date) => [
                    'date' => $date,
                    'total_appointments' => count($dayGroup),
                    'completed' => $dayGroup->where('status', 'completed')->count(),
                    'cancelled_no_show' => $dayGroup->whereIn('status', ['cancelled', 'rejected'])->count(),
                ])
                ->sortByDesc('date')
                ->values();
        }

        return Inertia::render('ClinicStaff/Reports/FootTrafficReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function apeCompliance(Request $request): Response
    {
        $filters = $request->validate([
            'academic_year' => ['nullable', 'string'],
            'college' => ['nullable', 'string'],
            'compliance_status' => ['nullable', 'string', 'in:pending,cleared'],
        ]);

        $academicYear = $filters['academic_year'] ?? now()->year . '-' . (now()->year + 1);

        $students = Student::where('is_student_assistant', true)
            ->leftJoin('colleges', 'colleges.id', '=', 'students.college_id')
            ->select('students.student_number', 'students.first_name', 'students.last_name', 'colleges.name as college');
        $employees = Employee::leftJoin('departments', 'departments.id', '=', 'employees.department_id')->select(
            DB::raw("employees.employee_number as student_number"),
            DB::raw("employees.first_name"),
            DB::raw("employees.last_name"),
            DB::raw("departments.name as college")
        );

        $population = $students->unionAll($employees)->get();

        if (! empty($filters['college'])) {
            $population = $population->filter(fn ($p) => $p->college === $filters['college']);
        }

        $apeRecords = ApeRecord::where('academic_year', $academicYear)
            ->with('requiredTests.document')
            ->get()
            ->keyBy(fn (ApeRecord $r) => ($r->student_number ?? $r->employee_number) . '-' . $r->academic_year);

        $rows = $population->map(function ($person) use ($apeRecords, $academicYear) {
            $key = $person->student_number . '-' . $academicYear;
            $record = $apeRecords->get($key);

            return [
                'name' => $person->first_name . ' ' . $person->last_name,
                'college' => $person->college,
                'status' => $record?->status ?? 'not_started',
                'passed' => $record && $record->status === 'cleared' ? 'Yes' : 'No',
            ];
        })->when(
            ! empty($filters['compliance_status']),
            // "not_started" counts as pending — the person simply hasn't cleared yet.
            fn ($rows) => $rows->filter(fn ($row) => $filters['compliance_status'] === 'cleared'
                ? $row['status'] === 'cleared'
                : $row['status'] !== 'cleared'),
        )->sortBy('college')->values();

        return Inertia::render('ClinicStaff/Reports/ApeComplianceReport', [
            'academic_years' => ApeRecord::distinct()->pluck('academic_year')->push(now()->year . '-' . (now()->year + 1))->unique()->sort(),
            'colleges' => College::pluck('name')->merge(
                Department::whereIn('id', Employee::whereNotNull('department_id')->select('department_id'))->pluck('name')
            )->unique()->sort(),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function providerUtilization(Request $request): Response
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        $rows = collect();

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();

            $physicianTypes = ['General'];
            $dentistTypes = ['Cleaning', 'Pasta'];

            $clinicStaffs = ClinicStaff::where('role', '!=', null)
                ->whereIn('role', ['physician', 'dentist'])
                ->where('is_active', true)
                ->get();

            foreach ($clinicStaffs as $staff) {
                $types = $staff->role === 'physician' ? $physicianTypes : $dentistTypes;

                $total = StudentAppointment::query()
                    ->where('clinic_id', $staff->clinic_id)
                    ->whereIn('appointment_type', $types)
                    ->whereBetween('scheduled_at', [$startDate, $endDate])
                    ->count();

                $completed = StudentAppointment::query()
                    ->where('clinic_id', $staff->clinic_id)
                    ->whereIn('appointment_type', $types)
                    ->where('status', 'completed')
                    ->whereBetween('scheduled_at', [$startDate, $endDate])
                    ->count();

                $completionRate = $total > 0 ? round(($completed / $total) * 100, 2) : 0;

                $rows->push([
                    'provider_name' => $staff->user->name ?? 'Unknown',
                    'role' => ucfirst($staff->role),
                    'total_appointments' => $total,
                    'completion_rate' => $completionRate,
                ]);
            }

            $rows = $rows->sortByDesc('total_appointments')->values();
        }

        return Inertia::render('ClinicStaff/Reports/ProviderUtilizationReport', [
            'academicTerms' => AcademicTerm::with('periods')->orderByDesc('start_date')->get(),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }
}
