<?php

namespace App\Services\Analytics;

use App\Models\Clinic;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Analytics\AnalyticsTables as T;
use App\Support\Analytics\PatientIdMasker;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rebuilds analytics rows from the live tables. It runs inside Laravel so the
 * encrypted columns are read through the model casts. Only decrypted symptom
 * names, masked IDs and aggregates are written; never names, full IDs or raw
 * encrypted payloads. A row that cannot be read is skipped and logged by id.
 */
class AnalyticsRefreshService
{
    /** Same patient + same symptom within this many days counts as one case. */
    public const EPISODE_WINDOW_DAYS = 7;

    public const POPULATION_SOURCE = 'registered accounts';

    public const UNASSIGNED = 'Unassigned';

    /** @var array<string, int> */
    private array $cache = [];

    /**
     * Wipe the facts and dimensions and rebuild from scratch. dim_symptom is kept
     * (it is rebuilt lazily and may later carry admin choices such as is_tracked);
     * symptoms with no facts simply stop appearing in the filters.
     */
    public function rebuild(): int
    {
        foreach ([T::FACT_SYMPTOM, T::FACT_CONSULTATION, T::DIM_PATIENT, T::DIM_STAFF, T::DIM_BRANCH, T::DIM_AFFILIATION, T::DIM_DATE] as $name) {
            DB::table(T::table($name))->delete();
        }
        $this->cache = [];

        $this->syncAffiliations();

        $processed = 0;
        $this->completedQuery()
            ->select('student_number', 'employee_number')
            ->distinct()
            ->get()
            ->each(function (StudentAppointment $row) use (&$processed) {
                $processed += $this->refreshPatient(
                    $row->student_number !== null ? (int) $row->student_number : null,
                    $row->employee_number !== null ? (int) $row->employee_number : null,
                );
            });

        return $processed;
    }

    /** Incremental refresh: patients with a consultation touched in the last $days days. */
    public function refreshRecent(int $days = 2): int
    {
        $this->syncAffiliations();

        $touched = StudentAppointment::query()
            ->where('updated_at', '>=', now()->subDays($days))
            ->get(['id', 'student_number', 'employee_number', 'status']);

        $this->deleteNoLongerQualifying($touched);

        $processed = 0;
        $touched
            ->unique(fn (StudentAppointment $a) => $this->patientKey($a))
            ->each(function (StudentAppointment $a) use (&$processed) {
                $processed += $this->refreshPatient($a->student_number, $a->employee_number);
            });

        return $processed;
    }

    /** Recompute one patient's rows (the episode rule spans all of their visits). */
    public function refreshPatient(?int $studentNumber, ?int $employeeNumber): int
    {
        $query = $this->completedQuery();
        $studentNumber !== null
            ? $query->where('student_number', $studentNumber)
            : $query->where('employee_number', $employeeNumber);

        return $this->refreshPatientRows($query->orderBy('id')->get());
    }

    public function refreshAppointment(StudentAppointment $appointment): void
    {
        if (! $this->qualifies($appointment)) {
            $this->deleteConsultation($appointment->id);

            return;
        }

        $this->refreshPatient(
            $appointment->student_number !== null ? (int) $appointment->student_number : null,
            $appointment->employee_number !== null ? (int) $appointment->employee_number : null,
        );
    }

    public function deleteConsultation(int $id): void
    {
        DB::table(T::table(T::FACT_SYMPTOM))->where('consultation_id', $id)->delete();
        DB::table(T::table(T::FACT_CONSULTATION))->where('consultation_id', $id)->delete();
    }

    /** Only completed, non-dental consultations belong in outbreak analytics. */
    public function qualifies(StudentAppointment $appointment): bool
    {
        return $appointment->status === 'completed'
            && ! in_array($appointment->appointment_type, StudentAppointment::DENTAL_SERVICE_TYPES, true);
    }

    private function completedQuery()
    {
        return StudentAppointment::query()
            ->where('status', 'completed')
            ->where(function ($query) {
                $query->whereNull('appointment_type')
                    ->orWhereNotIn('appointment_type', StudentAppointment::DENTAL_SERVICE_TYPES);
            })
            ->with('dispensingRecord', 'completedBy.user');
    }

    private function patientKey(StudentAppointment $appointment): string
    {
        return $appointment->student_number !== null
            ? "s:{$appointment->student_number}"
            : "e:{$appointment->employee_number}";
    }

    private function deleteNoLongerQualifying(Collection $touched): void
    {
        $touched
            ->reject(fn (StudentAppointment $a) => $a->status === 'completed')
            ->each(fn (StudentAppointment $a) => $this->deleteConsultation($a->id));
    }

    /**
     * Process every completed visit of one patient, oldest first.
     *
     * @param  Collection<int, StudentAppointment>  $appointments
     */
    private function refreshPatientRows(Collection $appointments): int
    {
        if ($appointments->isEmpty()) {
            return 0;
        }

        $first = $appointments->first();
        $isStudent = $first->student_number !== null;
        $number = (string) ($isStudent ? $first->student_number : $first->employee_number);
        $patient = $isStudent
            ? Student::with('college')->find($first->student_number)
            : Employee::with('department')->find($first->employee_number);

        $affiliationKey = $this->affiliationKey($isStudent, $patient, $first->id);
        $patientKey = $this->patientDimKey($isStudent ? 'student' : 'employee', PatientIdMasker::mask($number));

        $rows = [];
        foreach ($appointments as $appointment) {
            try {
                $symptoms = SymptomNormalizer::fromAssessments($appointment->consultation_symptoms);
            } catch (\Throwable) {
                Log::warning('analytics: skipped consultation, symptoms unreadable', ['consultation_id' => $appointment->id]);

                continue;
            }

            $rows[] = [
                'appointment' => $appointment,
                'consulted_at' => $this->consultedAt($appointment),
                'symptoms' => $symptoms,
            ];
        }

        usort($rows, fn ($a, $b) => [$a['consulted_at'], $a['appointment']->id] <=> [$b['consulted_at'], $b['appointment']->id]);

        $episodeStart = []; // symptom => Carbon of the episode's first case
        $now = now();
        $processed = 0;

        foreach ($rows as $row) {
            /** @var StudentAppointment $appointment */
            $appointment = $row['appointment'];
            /** @var CarbonInterface $at */
            $at = $row['consulted_at'];
            $isFollowUp = $appointment->parent_appointment_id !== null;

            // symptom_key => [is_tracked, is_case]
            $symptomCases = [];
            foreach ($row['symptoms'] as $display) {
                [$symptomKey, $tracked] = $this->symptom($display);
                $isCase = false;
                // Only tracked symptoms make a case, once per illness episode, never on a follow-up.
                if ($tracked && ! $isFollowUp) {
                    $start = $episodeStart[$symptomKey] ?? null;
                    if ($start === null || $at->greaterThanOrEqualTo($start->copy()->addDays(self::EPISODE_WINDOW_DAYS))) {
                        $isCase = true;
                        $episodeStart[$symptomKey] = $at;
                    }
                }
                $symptomCases[$symptomKey] = [$tracked, $isCase];
            }

            $dateKey = $this->dateKey($at);

            DB::transaction(function () use ($appointment, $at, $dateKey, $patientKey, $affiliationKey, $isFollowUp, $symptomCases, $now) {
                DB::table(T::table(T::FACT_CONSULTATION))->upsert([[
                    'consultation_id' => $appointment->id,
                    'date_key' => $dateKey,
                    'consulted_at' => $at->toDateTimeString(),
                    'branch_key' => $this->branchKey($appointment),
                    'patient_key' => $patientKey,
                    'affiliation_key' => $affiliationKey,
                    'staff_key' => $this->staffKey($appointment),
                    'source' => $appointment->source === StudentAppointment::SOURCE_WALK_IN ? 'walk_in' : 'online',
                    'has_infectious_symptom' => in_array(true, array_column($symptomCases, 0), true),
                    'is_case' => in_array(true, array_column($symptomCases, 1), true),
                    'is_follow_up' => $isFollowUp,
                    'refreshed_at' => $now->toDateTimeString(),
                ]], ['consultation_id'], [
                    'date_key', 'consulted_at', 'branch_key', 'patient_key', 'affiliation_key', 'staff_key',
                    'source', 'has_infectious_symptom', 'is_case', 'is_follow_up', 'refreshed_at',
                ]);

                DB::table(T::table(T::FACT_SYMPTOM))->where('consultation_id', $appointment->id)->delete();

                foreach ($symptomCases as $symptomKey => [, $isCase]) {
                    DB::table(T::table(T::FACT_SYMPTOM))->insert([
                        'consultation_id' => $appointment->id,
                        'symptom_key' => $symptomKey,
                        'date_key' => $dateKey,
                        'is_case' => $isCase,
                    ]);
                }
            });

            $processed++;
        }

        return $processed;
    }

    private function consultedAt(StudentAppointment $appointment): CarbonInterface
    {
        return $appointment->appointment_date ?? $appointment->scheduled_at ?? $appointment->created_at ?? now();
    }

    public function dateKey(CarbonInterface $date): int
    {
        $key = (int) $date->format('Ymd');

        return $this->cache["d:$key"] ??= $this->ensure(T::DIM_DATE, 'date_key', ['date_key' => $key], [
            'date' => $date->toDateString(),
            'day_of_week' => $date->dayOfWeekIso,
            'week' => $date->isoWeek,
            'month' => $date->month,
            'year' => $date->year,
        ]);
    }

    /**
     * Find or create the dimension row for a symptom, matched on the normalized
     * name so "COUGH " and "cough" are one symptom. Nothing is guessed or merged
     * beyond case and spacing. New symptoms start untracked and unreviewed
     * (reviewed_at null) — contributing to case counts, and therefore to the
     * cluster table / epidemic curve, is something an administrator opts a
     * symptom into via the Outbreak Symptom Eligibility screen, not something
     * assumed just because a nurse was able to record it. A future
     * library_symptom_id column can point at the Clinical Triage symptom
     * library without changing how the dashboard reads this.
     *
     * @return array{0: int, 1: bool} symptom_key and is_tracked
     */
    private function symptom(string $display): array
    {
        $normalized = SymptomNormalizer::normalize($display);

        return $this->cache["sy:$normalized"] ??= (function () use ($display, $normalized) {
            $table = DB::table(T::table(T::DIM_SYMPTOM));
            $row = (clone $table)->where('normalized_name', $normalized)->first(['symptom_key', 'is_tracked']);
            if ($row === null) {
                $key = (int) $table->insertGetId([
                    'name' => $display,
                    'display_name' => $display,
                    'normalized_name' => $normalized,
                    'is_tracked' => false,
                ], 'symptom_key');

                return [$key, false];
            }

            return [(int) $row->symptom_key, (bool) $row->is_tracked];
        })();
    }

    private function branchKey(StudentAppointment $appointment): ?int
    {
        $clinicId = $appointment->clinic_id ?? Clinic::idForBranch($appointment->clinic_branch);

        return $this->cache['b:'.($clinicId ?? 'null')] ??= $this->ensure(T::DIM_BRANCH, 'branch_key', ['clinic_id' => $clinicId], [
            'name' => $clinicId !== null ? (Clinic::find($clinicId)?->name ?? 'Unknown clinic') : 'Unassigned branch',
        ]);
    }

    /**
     * Attending staff. Prefers the staff member who actually completed the
     * appointment (completed_by, added for the audit trail) and falls back
     * to the dispensing record's name string, so history before that column
     * existed is unaffected.
     */
    private function staffKey(StudentAppointment $appointment): ?int
    {
        $name = $appointment->completedBy?->user?->name ?? $appointment->dispensingRecord?->dispensed_by;
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        $name = trim($name);

        return $this->cache["st:$name"] ??= $this->ensure(T::DIM_STAFF, 'staff_key', ['name' => $name], [
            'role' => User::where('name', $name)->first()?->clinicStaff?->role,
        ]);
    }

    private function patientDimKey(string $type, string $masked): int
    {
        return $this->cache["p:$type:$masked"] ??= $this->ensure(T::DIM_PATIENT, 'patient_key', ['patient_type' => $type, 'masked_id' => $masked]);
    }

    private function affiliationKey(bool $isStudent, Student|Employee|null $patient, int $consultationId): int
    {
        if ($isStudent) {
            $name = $patient?->college?->name;
            if ($name === null && $patient !== null) {
                $legacy = trim((string) $patient->getAttribute('legacy_college'));
                if ($legacy !== '') {
                    Log::warning('analytics: student has no college_id, using legacy_college', ['consultation_id' => $consultationId]);
                    $name = $legacy;
                }
            }
            if ($name === null) {
                Log::warning('analytics: student has no college', ['consultation_id' => $consultationId]);
            }

            return $this->affiliationRow('student', 'college', $name ?? self::UNASSIGNED, $patient?->college_id);
        }

        $name = $patient?->department?->name;
        if ($name === null && $patient !== null) {
            $legacy = trim((string) $patient->getAttribute('legacy_department'));
            if ($legacy !== '') {
                Log::warning('analytics: employee has no department_id, using legacy_department', ['consultation_id' => $consultationId]);
                $name = $legacy;
            }
        }
        if ($name === null) {
            Log::warning('analytics: employee has no department', ['consultation_id' => $consultationId]);
        }

        return $this->affiliationRow('employee', 'office', $name ?? self::UNASSIGNED, null, $patient?->department_id);
    }

    private function affiliationRow(string $patientType, string $unitType, string $unitName, ?int $collegeId = null, ?int $departmentId = null): int
    {
        return $this->cache["a:$patientType:$unitName"] ??= $this->ensureAffiliation($patientType, $unitType, $unitName, $collegeId, $departmentId);
    }

    /** A unit first seen on a consultation gets its population straight away. */
    private function ensureAffiliation(string $patientType, string $unitType, string $unitName, ?int $collegeId, ?int $departmentId): int
    {
        $match = ['patient_type' => $patientType, 'unit_type' => $unitType, 'unit_name' => $unitName];
        $key = $this->ensure(T::DIM_AFFILIATION, 'affiliation_key', $match, ['population' => 0, 'population_source' => self::POPULATION_SOURCE]);

        // Filters use the live ids, not the text name, so a renamed unit keeps working.
        DB::table(T::table(T::DIM_AFFILIATION))->where('affiliation_key', $key)
            ->update(['college_id' => $collegeId, 'department_id' => $departmentId]);

        DB::table(T::table(T::DIM_AFFILIATION))
            ->where('affiliation_key', $key)
            ->whereNull('population_updated_at')
            ->where('population_source', self::POPULATION_SOURCE)
            ->update(['population' => $this->unitPopulation($patientType, $unitName), 'population_updated_at' => now()->toDateTimeString()]);

        return $key;
    }

    private function unitPopulation(string $patientType, string $unitName): int
    {
        if ($patientType === 'student') {
            $students = Student::query()->where('is_enrolled', true)->where('is_active', true);
            $collegeId = College::where('name', $unitName)->value('id');

            return match (true) {
                $collegeId !== null => (clone $students)->where('college_id', $collegeId)->count(),
                $unitName === self::UNASSIGNED => $students->whereNull('college_id')->where(fn ($q) => $q->whereNull('legacy_college')->orWhere('legacy_college', ''))->count(),
                default => $students->whereNull('college_id')->where('legacy_college', $unitName)->count(),
            };
        }

        $employees = Employee::query()->where('is_active', true);
        $departmentId = Department::where('name', $unitName)->value('id');

        return match (true) {
            $departmentId !== null => (clone $employees)->where('department_id', $departmentId)->count(),
            $unitName === self::UNASSIGNED => $employees->whereNull('department_id')->where(fn ($q) => $q->whereNull('legacy_department')->orWhere('legacy_department', ''))->count(),
            default => $employees->whereNull('department_id')->where('legacy_department', $unitName)->count(),
        };
    }

    private function ensure(string $dim, string $pk, array $match, array $extra = []): int
    {
        $table = DB::table(T::table($dim));
        $existing = (clone $table)->where($match)->value($pk);
        if ($existing !== null) {
            return (int) $existing;
        }

        if ($pk === 'date_key') {
            $table->insert($match + $extra);

            return (int) $match['date_key'];
        }

        return (int) $table->insertGetId($match + $extra, $pk);
    }

    /**
     * Create a row for every college and office, and refresh populations: a
     * college or department with an imported masterlist population (Phase 5)
     * always wins and is re-applied every call, so a re-import or an edited
     * value is picked up immediately; one with none falls back to the live
     * registered-account count exactly as before, guarded against being
     * clobbered by a manual change to population_source on the affiliation
     * row itself (the only thing the old guard ever protected, now that an
     * import's value lives on departments/colleges, immune to rebuild()).
     */
    public function syncAffiliations(): void
    {
        $now = now()->toDateTimeString();
        $students = Student::query()->where('is_enrolled', true)->where('is_active', true);
        $employees = Employee::query()->where('is_active', true);

        $units = collect();
        foreach (College::all(['id', 'name', 'population', 'population_source']) as $college) {
            $imported = $college->population !== null;
            $units->push([
                'student', 'college', $college->name,
                $imported ? $college->population : (clone $students)->where('college_id', $college->id)->count(),
                $college->id, null,
                $imported ? $college->population_source : self::POPULATION_SOURCE,
                $imported,
            ]);
        }
        (clone $students)->whereNull('college_id')->whereNotNull('legacy_college')->where('legacy_college', '!=', '')
            ->select('legacy_college', DB::raw('COUNT(*) as c'))->groupBy('legacy_college')->get()
            ->each(fn ($r) => $units->push(['student', 'college', trim($r->legacy_college), (int) $r->c, null, null, self::POPULATION_SOURCE, false]));
        $units->push(['student', 'college', self::UNASSIGNED, (clone $students)->whereNull('college_id')
            ->where(fn ($q) => $q->whereNull('legacy_college')->orWhere('legacy_college', ''))->count(), null, null, self::POPULATION_SOURCE, false]);

        foreach (Department::all(['id', 'name', 'population', 'population_source']) as $department) {
            $imported = $department->population !== null;
            $units->push([
                'employee', 'office', $department->name,
                $imported ? $department->population : (clone $employees)->where('department_id', $department->id)->count(),
                null, $department->id,
                $imported ? $department->population_source : self::POPULATION_SOURCE,
                $imported,
            ]);
        }
        (clone $employees)->whereNull('department_id')->whereNotNull('legacy_department')->where('legacy_department', '!=', '')
            ->select('legacy_department', DB::raw('COUNT(*) as c'))->groupBy('legacy_department')->get()
            ->each(fn ($r) => $units->push(['employee', 'office', trim($r->legacy_department), (int) $r->c, null, null, self::POPULATION_SOURCE, false]));
        $units->push(['employee', 'office', self::UNASSIGNED, (clone $employees)->whereNull('department_id')
            ->where(fn ($q) => $q->whereNull('legacy_department')->orWhere('legacy_department', ''))->count(), null, null, self::POPULATION_SOURCE, false]);

        foreach ($units as [$type, $unitType, $name, $population, $collegeId, $departmentId, $source, $imported]) {
            $key = $this->affiliationRow($type, $unitType, $name, $collegeId, $departmentId);
            $query = DB::table(T::table(T::DIM_AFFILIATION))->where('affiliation_key', $key);
            if (! $imported) {
                $query->where('population_source', self::POPULATION_SOURCE);
            }
            $query->update(['population' => $population, 'population_source' => $source, 'population_updated_at' => $now]);
        }
    }
}
