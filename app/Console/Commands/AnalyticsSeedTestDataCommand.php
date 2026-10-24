<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Services\Analytics\SymptomNormalizer;
use App\Support\Analytics\AnalyticsTables as T;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Seeds 50 test patients and about 250 consultations so every Outbreak
 * Analytics widget and drill-through path can be demonstrated and tested.
 *
 * There is no test flag column (and none may be added), so seeded rows are
 * recognised by reserved identifiers only: student numbers 2099000001-2099000050
 * (ten digits; real student numbers are exactly nine) and employee numbers
 * 9900000001-9900000050. `--remove` deletes by those ranges and nothing else.
 *
 * Everything is created through the Eloquent models, so encrypted fields are
 * encrypted exactly like real data and passwords are hashed. It never runs on
 * deploy or migrate and needs an explicit --confirm. No staff or login
 * accounts are created.
 */
class AnalyticsSeedTestDataCommand extends Command
{
    protected $signature = 'analytics:seed-test-data
        {--confirm : Actually create the records (without it only the plan is printed)}
        {--remove : Remove the seeded patients and their consultations instead}
        {--allow-production : Allow running when APP_ENV is production}';

    protected $description = 'Seed (or remove) 50 test patients and about 250 consultations for the analytics dashboard';

    public const STUDENT_FIRST = 2099000001;

    public const STUDENT_LAST = 2099000050;

    public const EMPLOYEE_FIRST = 9900000001;

    public const EMPLOYEE_LAST = 9900000050;

    private const STUDENTS = 35;

    private const EMPLOYEES = 15;

    private const TARGET_CONSULTATIONS = 250;

    /** Symptoms a visit may report: the usual five plus new ones that prove dynamic handling. */
    private const SYMPTOM_POOL = [
        'Fever', 'Muscle aches', 'Cough', 'Colds', 'Headache',
        'Sore throat', 'Diarrhea', 'Skin rash', 'Stomach ache', 'Fatigue',
    ];

    private const REGIONS = [
        'fever' => 'Whole body', 'muscle aches' => 'Whole body', 'fatigue' => 'Whole body',
        'cough' => 'Respiratory', 'colds' => 'Respiratory', 'sore throat' => 'Throat',
        'headache' => 'Head', 'diarrhea' => 'Abdomen', 'stomach ache' => 'Abdomen', 'skin rash' => 'Skin',
    ];

    /** A quiet baseline never puts more than this many same-symptom visits in one unit and day. */
    private const BASELINE_DAILY_CAP = 2;

    /** @var array<string, int> unit|symptom|day => visits */
    private array $dayCounts = [];

    /** @var array<string, true> branch|datetime slots already used by an online booking */
    private array $slots = [];

    public function handle(AnalyticsRefreshService $analytics): int
    {
        if (app()->environment('production') && ! $this->option('allow-production')) {
            $this->error('Refusing to run in production. Add --allow-production only if you are sure.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            return $this->remove($analytics);
        }

        return $this->seed($analytics);
    }

    // ─── Seeding ───────────────────────────────────────────────────────────

    private function seed(AnalyticsRefreshService $analytics): int
    {
        if ($this->seededPatientCount() > 0) {
            $this->warn('Seed patients already exist. Run with --remove first.');

            return self::FAILURE;
        }

        $colleges = College::query()->active()->orderBy('id')->get();
        $departments = Department::query()->active()->orderBy('id')->get();
        if ($colleges->isEmpty() || $departments->isEmpty()) {
            $this->error('Needs at least one active college and one active department.');

            return self::FAILURE;
        }

        $clinics = Clinic::query()->where('is_active', true)->orderBy('id')->get();
        if ($clinics->isEmpty()) {
            $this->error('Needs at least one active clinic.');

            return self::FAILURE;
        }

        [$studentUnits, $cough] = $this->allocate($colleges->pluck('id')->all(), self::STUDENTS, 6);
        [$employeeUnits, $fever] = $this->allocate($departments->pluck('id')->all(), self::EMPLOYEES, 4);

        $this->line('Plan');
        $this->line('  Students: '.self::STUDENTS.' across '.count(array_unique($studentUnits)).' of '.$colleges->count().' active colleges');
        $this->line('  Employees: '.self::EMPLOYEES.' across '.count(array_unique($employeeUnits)).' of '.$departments->count().' active departments');
        $this->line('  Consultations: about '.self::TARGET_CONSULTATIONS.' over the last 30 days, '.$clinics->count().' branch(es)');
        if ($colleges->count() > self::STUDENTS || $departments->count() > self::EMPLOYEES) {
            $this->warn('  Not every college or department can be covered with this many patients.');
        }

        if (! $this->option('confirm')) {
            $this->warn('Nothing was created. Re-run with --confirm to seed.');

            return self::FAILURE;
        }

        mt_srand(2099);
        $now = CarbonImmutable::now();

        // The designed outbreak clusters below only mean something on the
        // dashboard if their symptoms are eligible. A newly-discovered
        // symptom now defaults to untracked/unreviewed pending admin review
        // (see AnalyticsRefreshService::symptom()), and that discovery
        // happens as soon as a completed consultation is saved (the
        // StudentAppointmentAnalyticsObserver runs inline, not only at
        // rebuild() below) — so this fixed demo pool must be marked tracked
        // and reviewed before any consultation is created, not just before
        // rebuild(). This is a deliberate stand-in for the review a real
        // admin would do — these are demo symptoms chosen specifically to
        // produce the clusters this command advertises, not an unreviewed
        // historical import.
        $this->preApproveSeedSymptoms();

        $patients = $this->createPatients($studentUnits, $employeeUnits);
        $this->dayCounts = [];
        $this->slots = [];

        $specs = $this->buildSpecs($patients, $clinics, $now, $cough, $fever, $colleges);
        $created = $this->createConsultations($specs);

        $analytics->rebuild();

        $this->report($patients, $created, $colleges, $departments, $clinics);

        return self::SUCCESS;
    }

    /**
     * Pre-register SYMPTOM_POOL in the analytics dimension as tracked, so
     * AnalyticsRefreshService::symptom() finds an existing row for each of
     * them during rebuild() instead of discovering them fresh (which would
     * now default them to untracked/unreviewed). reviewed_at/reviewed_by
     * are left null, since no admin actually reviewed these demo rows. A
     * no-op for any name already present, so a second seed run after
     * --remove stays safe.
     */
    private function preApproveSeedSymptoms(): void
    {
        foreach (self::SYMPTOM_POOL as $name) {
            $normalized = SymptomNormalizer::normalize($name);

            if (DB::table(T::table(T::DIM_SYMPTOM))->where('normalized_name', $normalized)->exists()) {
                continue;
            }

            DB::table(T::table(T::DIM_SYMPTOM))->insert([
                'name' => $name,
                'display_name' => $name,
                'normalized_name' => $normalized,
                'is_tracked' => true,
            ]);
        }
    }

    /**
     * Round robin over the units, then make sure the unit chosen for the
     * outbreak cluster has enough patients to reach it.
     *
     * @param  array<int, int>  $unitIds
     * @return array{0: array<int, int>, 1: int} unit id per patient and the cluster unit id
     */
    private function allocate(array $unitIds, int $count, int $clusterMinimum): array
    {
        $alloc = [];
        for ($i = 0; $i < $count; $i++) {
            $alloc[] = $unitIds[$i % count($unitIds)];
        }

        $clusterUnit = $unitIds[0];
        while (count(array_keys($alloc, $clusterUnit, true)) < $clusterMinimum) {
            // Take from the unit with the most patients. When every unit has just one,
            // a unit loses its only patient so the cluster can exist; coverage drops by one.
            $counts = array_count_values($alloc);
            unset($counts[$clusterUnit]);
            if ($counts === []) {
                break;
            }
            arsort($counts);
            $donor = array_key_first($counts);
            $last = array_keys($alloc, $donor, true);
            $alloc[end($last)] = $clusterUnit;
        }

        return [$alloc, $clusterUnit];
    }

    /**
     * @param  array<int, int>  $studentUnits
     * @param  array<int, int>  $employeeUnits
     * @return array<int, array{type: string, number: int, unit: string, unit_id: int}>
     */
    private function createPatients(array $studentUnits, array $employeeUnits): array
    {
        $patients = [];
        $athletes = ['Basketball', 'Volleyball', 'Swimming', 'Track and field'];
        $programs = ['BS Seed Program A', 'BS Seed Program B', 'BA Seed Program C'];

        foreach ($studentUnits as $i => $collegeId) {
            $n = $i + 1;
            $number = self::STUDENT_FIRST + $i;
            $isAthlete = $i % 9 === 0;
            Student::create([
                'student_number' => $number,
                'first_name' => 'Seed',
                'last_name' => sprintf('Student %02d', $n),
                'email' => sprintf('seed.student%02d@seed.test', $n),
                'phone' => sprintf('0999000%04d', $n),
                'password' => Str::random(40),
                'college_id' => $collegeId,
                'department' => 'Seed',
                'program' => $programs[$i % count($programs)],
                'birthdate' => now()->subYears(mt_rand(17, 25))->subDays(mt_rand(0, 364))->toDateString(),
                'must_change_password' => true,
                'is_enrolled' => true,
                'is_active' => true,
                'is_athlete' => $isAthlete,
                'sport' => $isAthlete ? $athletes[$i % count($athletes)] : null,
            ]);
            $patients[] = ['type' => 'student', 'number' => $number, 'unit' => 'c'.$collegeId, 'unit_id' => $collegeId];
        }

        foreach ($employeeUnits as $i => $departmentId) {
            $n = $i + 1;
            $number = self::EMPLOYEE_FIRST + $i;
            Employee::create([
                'employee_number' => $number,
                'first_name' => 'Seed',
                'last_name' => sprintf('Employee %02d', $n),
                'email' => sprintf('seed.employee%02d@seed.test', $n),
                'phone' => sprintf('0998000%04d', $n),
                'password' => Str::random(40),
                'department_id' => $departmentId,
                'birthdate' => now()->subYears(mt_rand(25, 55))->subDays(mt_rand(0, 364))->toDateString(),
                'must_change_password' => true,
                'is_active' => true,
            ]);
            $patients[] = ['type' => 'employee', 'number' => $number, 'unit' => 'd'.$departmentId, 'unit_id' => $departmentId];
        }

        return $patients;
    }

    // ─── Consultation plan ─────────────────────────────────────────────────

    /**
     * @param  array<int, array<string, mixed>>  $patients
     * @return array<int, array<string, mixed>> consultation specs in creation order
     */
    private function buildSpecs(array $patients, Collection $clinics, CarbonImmutable $now, int $coughCollege, int $feverDepartment, Collection $colleges): array
    {
        $students = array_values(array_filter($patients, fn ($p) => $p['type'] === 'student'));
        $employees = array_values(array_filter($patients, fn ($p) => $p['type'] === 'employee'));
        $main = Clinic::mainBranchId();

        $coldsCollege = (int) ($colleges->pluck('id')->first(fn ($id) => $id !== $coughCollege) ?? $coughCollege);

        // The designed clusters keep their symptom quiet elsewhere in the baseline.
        $quiet = [
            'c'.$coughCollege => ['cough'],
            'd'.$feverDepartment => ['fever'],
            'c'.$coldsCollege => ['colds'],
        ];

        $specs = [];
        $baseline = [];

        // Baseline: spread over 30 days, mostly weekdays, three of them today.
        $target = self::TARGET_CONSULTATIONS - 12 - 12; // minus clusters, repeats and follow-ups
        for ($i = 0; $i < $target; $i++) {
            $patient = mt_rand(1, 100) <= 70 ? $students[array_rand($students)] : $employees[array_rand($employees)];
            $offset = $i < 3 ? 0 : $this->randomOffset($now);
            $at = $this->timeOn($now, $offset);
            $status = $this->randomStatus();
            $symptoms = $status === 'completed'
                ? $this->pickSymptoms($patient['unit'], $at, $quiet[$patient['unit']] ?? [])
                : $this->pickSymptoms($patient['unit'], $at, [], false);

            $spec = $this->spec($patient, $at, $status, $this->randomClinic($clinics, $main), $symptoms);
            $specs[] = $spec;
            if ($status === 'completed' && $symptoms !== []) {
                $baseline[] = count($specs) - 1;
            }
        }

        // Same patient, same symptom again within 7 days: still one case.
        $repeats = 0;
        foreach ($baseline as $index) {
            $parent = $specs[$index];
            if ($repeats >= 6 || $parent['at']->diffInDays($now) < 5) {
                continue;
            }
            $at = $this->clampToPast($parent['at']->addDays(mt_rand(2, 4))->setTime(mt_rand(8, 16), mt_rand(0, 59), mt_rand(0, 59)), $now);
            $first = $parent['symptoms'][0];
            if (! $this->fits($parent['patient']['unit'], $at, [$first], $quiet[$parent['patient']['unit']] ?? [])) {
                continue;
            }
            $this->bump($parent['patient']['unit'], $at, [$first]);
            $specs[] = $this->spec($parent['patient'], $at, 'completed', $parent['clinic'], [$first]);
            $repeats++;
        }

        // Follow-up visits: linked to their parent, never counted as a new case.
        $followUps = 0;
        foreach ($baseline as $index) {
            if ($followUps >= 6 || $specs[$index]['at']->diffInDays($now) < 4) {
                continue;
            }
            $parent = $specs[$index];
            $at = $this->clampToPast($parent['at']->addDays(mt_rand(1, 2))->setTime(mt_rand(8, 16), mt_rand(0, 59), mt_rand(0, 59)), $now);
            $spec = $this->spec($parent['patient'], $at, 'completed', $parent['clinic'], [$parent['symptoms'][0]]);
            $spec['parent_index'] = $index;
            $spec['source'] = 'walk_in';
            $specs[] = $spec;
            $followUps++;
        }

        // Designed clusters.
        $coughPatients = array_values(array_filter($students, fn ($p) => $p['unit_id'] === $coughCollege));
        for ($i = 0; $i < min(6, count($coughPatients)); $i++) {
            $specs[] = $this->clusterSpec($coughPatients[$i], $now, $i < 4 ? 0 : 1, $i, ['Cough'], $main, $clinics);
        }
        $feverPatients = array_values(array_filter($employees, fn ($p) => $p['unit_id'] === $feverDepartment));
        for ($i = 0; $i < min(4, count($feverPatients)); $i++) {
            $specs[] = $this->clusterSpec($feverPatients[$i], $now, $i < 3 ? 0 : 1, $i + 10, ['Fever'], $main, $clinics);
        }
        $coldsPatients = array_values(array_filter($students, fn ($p) => $p['unit_id'] === $coldsCollege && ! in_array($p, $coughPatients, true)));
        $coldsPatients = $coldsPatients !== [] ? $coldsPatients : $coughPatients;
        for ($i = 0; $i < min(2, count($coldsPatients)); $i++) {
            $specs[] = $this->clusterSpec($coldsPatients[count($coldsPatients) - 1 - $i], $now, 0, $i + 20, ['Colds'], $main, $clinics);
        }

        return $specs;
    }

    private function spec(array $patient, CarbonImmutable $at, string $status, Clinic $clinic, array $symptoms): array
    {
        return [
            'patient' => $patient,
            'at' => $at,
            'status' => $status,
            'clinic' => $clinic,
            'source' => mt_rand(0, 1) ? 'online' : 'walk_in',
            'symptoms' => $symptoms,
            'parent_index' => null,
        ];
    }

    private function clusterSpec(array $patient, CarbonImmutable $now, int $daysAgo, int $n, array $symptoms, ?int $main, Collection $clinics): array
    {
        $at = $daysAgo === 0 ? $this->todayAt($now, $n) : $this->timeOn($now, $daysAgo);
        $clinic = $clinics->firstWhere('id', $main) ?? $clinics->first();

        return $this->spec($patient, $at, 'completed', $clinic, $symptoms);
    }

    /** A weekday offset between 1 and 30 days ago (weekends only rarely). */
    private function randomOffset(CarbonImmutable $now): int
    {
        for ($try = 0; $try < 20; $try++) {
            $offset = mt_rand(1, 30);
            if (! $now->subDays($offset)->isWeekend() || mt_rand(1, 100) <= 10) {
                return $offset;
            }
        }

        return mt_rand(1, 30);
    }

    /** A time between 08:00 and 17:00 on a past day, or earlier than now when the day is today. */
    private function timeOn(CarbonImmutable $now, int $offset): CarbonImmutable
    {
        if ($offset === 0) {
            return $this->todayAt($now, mt_rand(0, 40));
        }

        return $now->subDays($offset)->setTime(mt_rand(8, 16), mt_rand(0, 59), mt_rand(0, 59));
    }

    /**
     * A time today that is never in the future: between 08:00 and now, or
     * between midnight and now when it is still early.
     */
    private function todayAt(CarbonImmutable $now, int $n): CarbonImmutable
    {
        $start = $now->setTime(8, 0);
        if ($now->lessThan($start->addMinutes(30))) {
            $start = $now->startOfDay();
        }
        $span = max(60, $start->diffInSeconds($now, false) - 60);

        return $start->addSeconds((int) ($span * (($n % 41) + 1) / 42));
    }

    private function clampToPast(CarbonImmutable $at, CarbonImmutable $now): CarbonImmutable
    {
        return $at->greaterThan($now) ? $now->subDay()->setTime(mt_rand(8, 16), mt_rand(0, 59), mt_rand(0, 59)) : $at;
    }

    private function randomStatus(): string
    {
        // About 85 percent completed; the rest use the real status values.
        $roll = mt_rand(1, 100);

        return match (true) {
            $roll <= 85 => 'completed',
            $roll <= 90 => 'pending',
            $roll <= 94 => 'approved',
            $roll <= 97 => 'cancelled',
            $roll <= 99 => 'rejected',
            default => 'rescheduled',
        };
    }

    private function randomClinic(Collection $clinics, ?int $main): Clinic
    {
        // Weighted toward the main branch.
        if ($main !== null && mt_rand(1, 100) <= 55) {
            return $clinics->firstWhere('id', $main) ?? $clinics->first();
        }

        return $clinics[mt_rand(0, $clinics->count() - 1)];
    }

    /**
     * 0 to 3 symptoms, a few written with odd casing or spacing to prove
     * normalization. On a completed baseline visit the picks keep each unit,
     * symptom and day under the quiet cap so no accidental outbreak appears.
     *
     * @param  array<int, string>  $excluded  normalized symptoms kept out of this unit's baseline
     * @return array<int, string>
     */
    private function pickSymptoms(string $unit, CarbonImmutable $at, array $excluded, bool $capped = true): array
    {
        $roll = mt_rand(1, 100);
        $count = $roll <= 15 ? 0 : ($roll <= 65 ? 1 : ($roll <= 90 ? 2 : 3));

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $picked = [];
            while (count($picked) < $count) {
                $symptom = self::SYMPTOM_POOL[mt_rand(0, count(self::SYMPTOM_POOL) - 1)];
                if (! in_array($symptom, $picked, true)) {
                    $picked[] = $symptom;
                }
            }
            $picked = array_map(fn ($s) => $this->messy($s), $picked);

            if (! $capped) {
                return $picked;
            }
            if ($this->fits($unit, $at, $picked, $excluded)) {
                $this->bump($unit, $at, $picked);

                return $picked;
            }
        }

        return [];
    }

    /** Occasionally "COUGH ", " cough" or double spaces, as typed by hand. */
    private function messy(string $symptom): string
    {
        return match (mt_rand(1, 14)) {
            1 => mb_strtoupper($symptom).' ',
            2 => mb_strtolower($symptom),
            3 => ' '.str_replace(' ', '  ', $symptom),
            default => $symptom,
        };
    }

    private function fits(string $unit, CarbonImmutable $at, array $symptoms, array $excluded): bool
    {
        foreach ($symptoms as $symptom) {
            $normalized = SymptomNormalizer::normalize($symptom);
            if (in_array($normalized, $excluded, true)
                || ($this->dayCounts[$unit.'|'.$normalized.'|'.$at->toDateString()] ?? 0) >= self::BASELINE_DAILY_CAP) {
                return false;
            }
        }

        return true;
    }

    private function bump(string $unit, CarbonImmutable $at, array $symptoms): void
    {
        foreach ($symptoms as $symptom) {
            $key = $unit.'|'.SymptomNormalizer::normalize($symptom).'|'.$at->toDateString();
            $this->dayCounts[$key] = ($this->dayCounts[$key] ?? 0) + 1;
        }
    }

    // ─── Creating the consultations ────────────────────────────────────────

    /**
     * @param  array<int, array<string, mixed>>  $specs
     * @return array<int, StudentAppointment> by spec index
     */
    private function createConsultations(array $specs): array
    {
        $created = [];

        // Parents first so follow-ups can point at them.
        $order = array_keys($specs);
        usort($order, fn ($a, $b) => [$specs[$a]['parent_index'] !== null, $specs[$a]['at']] <=> [$specs[$b]['parent_index'] !== null, $specs[$b]['at']]);

        foreach ($order as $index) {
            $spec = $specs[$index];
            $patient = $spec['patient'];
            $at = $spec['at'];
            $online = $spec['source'] === 'online';
            $symptoms = $spec['symptoms'];

            $created[$index] = StudentAppointment::create([
                $patient['type'] === 'student' ? 'student_number' : 'employee_number' => $patient['number'],
                'parent_appointment_id' => $spec['parent_index'] !== null ? ($created[$spec['parent_index']]->id ?? null) : null,
                'appointment_date' => $at,
                // Walk-ins have no booked slot; online bookings keep one slot per branch.
                'scheduled_at' => $online ? $this->freeSlot($spec['clinic']->name, $at) : null,
                'reason' => 'Seed consultation',
                'chief_complaint' => $symptoms === [] ? 'Routine check' : trim(implode(', ', $symptoms)),
                'appointment_type' => 'General',
                'source' => $spec['source'],
                'consultation_type' => 'general',
                'clinic_branch' => $spec['clinic']->name,
                'clinic_id' => $spec['clinic']->id,
                'status' => $spec['status'],
                'consultation_vitals' => $spec['status'] === 'completed' ? $this->vitals($symptoms) : null,
                'consultation_symptoms' => $spec['status'] === 'completed' || $symptoms !== [] ? $this->payload($symptoms) : null,
            ]);
        }

        return $created;
    }

    private function freeSlot(string $branch, CarbonImmutable $at): CarbonImmutable
    {
        while (isset($this->slots[$branch.'|'.$at->toDateTimeString()])) {
            $at = $at->addSecond();
        }
        $this->slots[$branch.'|'.$at->toDateTimeString()] = true;

        return $at;
    }

    /** @return array<int, array{body_region: string, symptoms: array<int, string>}>|null */
    private function payload(array $symptoms): ?array
    {
        if ($symptoms === []) {
            return null;
        }

        $byRegion = [];
        foreach ($symptoms as $symptom) {
            $region = self::REGIONS[SymptomNormalizer::normalize($symptom)] ?? 'General';
            $byRegion[$region][] = $symptom;
        }

        return collect($byRegion)->map(fn ($list, $region) => ['body_region' => $region, 'symptoms' => $list])->values()->all();
    }

    /** @return array{blood_pressure: string, temperature: float} */
    private function vitals(array $symptoms): array
    {
        $hasFever = collect($symptoms)->contains(fn ($s) => SymptomNormalizer::normalize($s) === 'fever');

        return [
            'blood_pressure' => mt_rand(100, 128).'/'.mt_rand(64, 84),
            'temperature' => $hasFever ? round(37.9 + mt_rand(0, 14) / 10, 1) : round(36.3 + mt_rand(0, 6) / 10, 1),
        ];
    }

    // ─── Removal ───────────────────────────────────────────────────────────

    private function remove(AnalyticsRefreshService $analytics): int
    {
        $students = Student::query()->whereBetween('student_number', [self::STUDENT_FIRST, self::STUDENT_LAST])->count();
        $employees = Employee::query()->whereBetween('employee_number', [self::EMPLOYEE_FIRST, self::EMPLOYEE_LAST])->count();
        $appointments = $this->appointmentsQuery()->count();

        $this->line("Found {$students} seed students, {$employees} seed employees and {$appointments} seed consultations.");

        if (! $this->option('confirm')) {
            $this->warn('Nothing was removed. Re-run with --remove --confirm to delete them.');

            return self::FAILURE;
        }

        DB::transaction(function () {
            // Follow-ups reference their parents, so remove those first.
            $this->appointmentsQuery()->whereNotNull('parent_appointment_id')->delete();
            $this->appointmentsQuery()->delete();

            // Related rows are matched by the same reserved number ranges only.
            foreach (['dispensing_records', 'patient_medical_infos', 'dental_records', 'ape_records'] as $table) {
                if (Schema::hasTable($table)) {
                    $this->deleteByRange($table);
                }
            }

            Student::query()->whereBetween('student_number', [self::STUDENT_FIRST, self::STUDENT_LAST])->delete();
            Employee::query()->whereBetween('employee_number', [self::EMPLOYEE_FIRST, self::EMPLOYEE_LAST])->delete();
        });

        $analytics->rebuild();
        $this->info('Seed data removed and analytics rebuilt.');

        return self::SUCCESS;
    }

    private function appointmentsQuery()
    {
        return StudentAppointment::query()->where(function ($q) {
            $q->whereBetween('student_number', [self::STUDENT_FIRST, self::STUDENT_LAST])
                ->orWhereBetween('employee_number', [self::EMPLOYEE_FIRST, self::EMPLOYEE_LAST]);
        });
    }

    private function deleteByRange(string $table): void
    {
        $query = DB::table($table);
        $has = false;
        $query->where(function ($q) use ($table, &$has) {
            if (Schema::hasColumn($table, 'student_number')) {
                $q->orWhereBetween('student_number', [self::STUDENT_FIRST, self::STUDENT_LAST]);
                $has = true;
            }
            if (Schema::hasColumn($table, 'employee_number')) {
                $q->orWhereBetween('employee_number', [self::EMPLOYEE_FIRST, self::EMPLOYEE_LAST]);
                $has = true;
            }
        });

        if ($has) {
            $query->delete();
        }
    }

    private function seededPatientCount(): int
    {
        return Student::query()->whereBetween('student_number', [self::STUDENT_FIRST, self::STUDENT_LAST])->count()
            + Employee::query()->whereBetween('employee_number', [self::EMPLOYEE_FIRST, self::EMPLOYEE_LAST])->count();
    }

    // ─── Summary ───────────────────────────────────────────────────────────

    private function report(array $patients, array $created, Collection $colleges, Collection $departments, Collection $clinics): void
    {
        $appointments = $this->appointmentsQuery();

        $this->newLine();
        $this->info('Seeded '.count($patients).' patients ('
            .count(array_filter($patients, fn ($p) => $p['type'] === 'student')).' students, '
            .count(array_filter($patients, fn ($p) => $p['type'] === 'employee')).' employees) and '
            .count($created).' consultations.');

        $this->line('Patients per college:');
        foreach (collect($patients)->where('type', 'student')->groupBy('unit_id') as $id => $group) {
            $this->line('  '.($colleges->firstWhere('id', $id)?->name ?? "College {$id}").': '.$group->count());
        }
        $this->line('Patients per department:');
        foreach (collect($patients)->where('type', 'employee')->groupBy('unit_id') as $id => $group) {
            $this->line('  '.($departments->firstWhere('id', $id)?->name ?? "Department {$id}").': '.$group->count());
        }

        $this->line('Consultations by status: '.$this->tally((clone $appointments)->get(), 'status'));
        $this->line('By source: '.$this->tally((clone $appointments)->get(), 'source'));
        $this->line('By branch: '.$this->tally((clone $appointments)->get(), 'clinic_branch'));

        $this->line('Designed clusters (check the dashboard, last 7 days):');
        foreach ($this->clusterSummary() as $line) {
            $this->line('  '.$line);
        }

        $this->newLine();
        $this->line('Remove everything with: php artisan analytics:seed-test-data --remove --confirm');
    }

    /** @return array<int, string> */
    private function clusterSummary(): array
    {
        $filters = \App\Services\Analytics\AnalyticsFilters::fromRequest(\Illuminate\Http\Request::create('/', 'GET', ['days' => 7]));

        return app(\App\Services\Analytics\AnalyticsQueryService::class)->clusters($filters)
            ->filter(fn ($c) => $c['status'] === 'Outbreak' || $c['cases'] >= 2)
            ->take(6)
            ->map(fn ($c) => "{$c['status']}: {$c['symptom']} in {$c['unit_name']}, {$c['cases']} cases")
            ->values()->all();
    }

    private function tally(Collection $rows, string $column): string
    {
        return $rows->countBy($column)->map(fn ($n, $k) => "{$k} {$n}")->implode(', ');
    }
}
