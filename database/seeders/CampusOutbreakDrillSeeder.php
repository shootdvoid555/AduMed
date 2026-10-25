<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\College;
use App\Models\Department;
use App\Models\DispensingRecord;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Services\Analytics\SymptomNormalizer;
use App\Support\Analytics\AnalyticsTables;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds realistic walk-in consultations so every dashboard card, chart point
 * and cluster row has real drill-through rows behind it. Draws its patients
 * from the reserved roster ranges created by UniversityRosterSeeder.
 */
class CampusOutbreakDrillSeeder extends Seeder
{
    use WithoutModelEvents;

    private const BODY_REGIONS = [
        'fever' => 'Other', 'body aches' => 'Other', 'muscle aches' => 'Other',
        'cough' => 'Chest', 'sore throat' => 'Neck', 'headache' => 'Head', 'colds' => 'Head',
        'diarrhea' => 'Abdomen', 'stomach ache' => 'Abdomen', 'nausea' => 'Abdomen', 'vomiting' => 'Abdomen',
        'dysmenorrhea' => 'Abdomen',
        'red eyes' => 'Head', 'eye itching' => 'Head', 'eye discharge' => 'Head', 'watery eyes' => 'Head',
    ];

    private const LIMB_REGIONS = ['Left Arm', 'Right Arm', 'Left Hand', 'Right Hand', 'Left Leg', 'Right Leg', 'Left Foot', 'Right Foot'];

    private const BASELINE_SYMPTOMS = ['headache', 'colds', 'minor wound', 'muscle strain'];

    private const REMARKS = [
        'ili' => [
            'Febrile on arrival, advised rest and fluids, paracetamol given.',
            'Reports similar symptoms among classmates, advised to avoid classes for 2 days.',
            'Mild fever and cough, advised to return if symptoms worsen or persist beyond 3 days.',
            'Sore throat and body aches, counseled on hydration and rest.',
        ],
        'gi' => [
            'Onset after the Foundation Week food bazaar, advised oral rehydration and bland diet.',
            'Reports loose stools and stomach cramps since yesterday, given advice on hydration.',
            'Nausea and vomiting, advised to avoid solid food for a few hours and monitor for dehydration.',
            'Several classmates report similar stomach upset after the bazaar.',
        ],
        'eye' => [
            'Red and itchy eyes, advised to avoid touching the face and to wash hands frequently.',
            'Watery discharge from both eyes, advised compress and to avoid sharing towels.',
            'Coworker in the same office reported similar eye irritation this week.',
            'Mild conjunctivitis, advised to limit screen time and return if vision is affected.',
        ],
        'control' => [
            'Mild cough and colds, advised rest and fluids.',
            'Occasional cough, no fever, advised over the counter remedy.',
        ],
        'baseline' => [
            'Advised rest and over the counter pain relief.',
            'Mild discomfort, vital signs stable, advised to monitor at home.',
            'Minor complaint, reassured and advised to return if it worsens.',
            'Advised appropriate self care and follow up if symptoms persist.',
        ],
        'followup' => [
            'Follow-up visit, patient reports improvement since last consultation.',
            'Returned for follow-up, symptoms have largely resolved.',
            'Follow-up check, advised to complete rest period before returning to class.',
        ],
    ];

    /** @var array<int, array<int, object>> clinic_id => inventory items */
    private array $inventoryCache = [];

    /** @var array<string, string> branch => dispenser name */
    private array $dispenserCache = [];

    public function run(): void
    {
        mt_srand(2026);

        $today = Carbon::now()->startOfMinute();
        $this->cleanup();

        $summary = [];

        $summary['baseline'] = $this->seedBaseline($today);
        $summary['A (ILI, Engineering)'] = $this->seedScenarioA($today);
        $summary['B (GI, Business Admin)'] = $this->seedScenarioB($today);
        $summary['D (Conjunctivitis, Registrar/Cashier)'] = $this->seedScenarioD($today);
        $summary['F (Near-miss, Pharmacy)'] = $this->seedScenarioF($today);

        $processed = app(AnalyticsRefreshService::class)->rebuild();
        $this->markSymptomsReviewed();

        $this->command?->info('Campus outbreak drill seeded.');
        $this->command?->table(['Scenario', 'Consultations'], collect($summary)->map(fn ($c, $k) => [$k, $c])->values()->all());
        $this->command?->info("Analytics rebuild processed {$processed} patients.");
    }

    private function cleanup(): void
    {
        $studentNumbers = Student::query()
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', UniversityRosterSeeder::STUDENT_SEQ_START, UniversityRosterSeeder::STUDENT_SEQ_END))
            ->pluck('student_number');
        $employeeNumbers = Employee::query()
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'employee_number', UniversityRosterSeeder::EMPLOYEE_SEQ_START, UniversityRosterSeeder::EMPLOYEE_SEQ_END))
            ->pluck('employee_number');

        DispensingRecord::query()->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)->delete();
        StudentAppointment::query()->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)->delete();
    }

    /**
     * analytics_dim_symptom now starts every newly discovered symptom as
     * is_tracked=false (unreviewed) — an admin has to approve it in Settings
     * before it counts toward outbreak detection. Since every symptom name
     * this seeder writes is new from that table's point of view, nothing
     * seeded here would ever flag as an outbreak without this step. It only
     * touches the exact symptom names this seeder itself introduces, same
     * normalization SymptomNormalizer uses, mirroring what an admin would
     * approve via OutbreakSymptomEligibilityController::update() anyway for
     * these common symptom names.
     */
    private function markSymptomsReviewed(): void
    {
        $names = array_merge(array_keys(self::BODY_REGIONS), self::BASELINE_SYMPTOMS);
        $normalized = array_values(array_unique(array_map(fn ($n) => SymptomNormalizer::normalize($n), $names)));

        DB::table(AnalyticsTables::table(AnalyticsTables::DIM_SYMPTOM))
            ->whereIn('normalized_name', $normalized)
            ->update(['is_tracked' => true, 'reviewed_at' => now()]);
    }

    private function whereInReservedRanges($query, string $column, int $seqStart, int $seqEnd)
    {
        foreach (UniversityRosterSeeder::YEARS as $year) {
            $query->orWhereBetween($column, [(int) ($year.$seqStart), (int) ($year.$seqEnd)]);
        }

        return $query;
    }

    // ---- scenarios ------------------------------------------------------

    private function seedBaseline(Carbon $today): int
    {
        $students = Student::query()->where('is_enrolled', true)->where('is_active', true)
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', UniversityRosterSeeder::STUDENT_SEQ_START, UniversityRosterSeeder::STUDENT_SEQ_END))
            ->get(['student_number']);
        $employees = Employee::query()->where('is_active', true)
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'employee_number', UniversityRosterSeeder::EMPLOYEE_SEQ_START, UniversityRosterSeeder::EMPLOYEE_SEQ_END))
            ->get(['employee_number']);

        if ($students->isEmpty() && $employees->isEmpty()) {
            $this->command?->warn('No roster found. Run UniversityRosterSeeder first.');

            return 0;
        }

        $count = 0;
        foreach ($this->weekdaysBetween($today->copy()->subDays(2), $today) as $day) {
            $visits = random_int(3, 6);
            for ($i = 0; $i < $visits; $i++) {
                $isStudent = $employees->isEmpty() || ($students->isNotEmpty() && self::chance(70));
                $symptom = self::pickOne(self::BASELINE_SYMPTOMS);

                if ($isStudent && $students->isNotEmpty()) {
                    $this->visit(
                        patientNumber: $students->random()->student_number,
                        isStudent: true,
                        at: $this->randomBusinessTime($day, $today),
                        symptoms: [$symptom],
                        remarkPool: 'baseline',
                    );
                    $count++;
                } elseif ($employees->isNotEmpty()) {
                    $this->visit(
                        patientNumber: $employees->random()->employee_number,
                        isStudent: false,
                        at: $this->randomBusinessTime($day, $today),
                        symptoms: [self::pickOne(['headache', 'muscle strain'])],
                        remarkPool: 'baseline',
                    );
                    $count++;
                }
            }
        }

        return $count;
    }

    private function seedScenarioA(Carbon $today): int
    {
        $collegeId = College::where('name', 'College of Engineering')->value('id');
        $students = Student::query()->where('is_enrolled', true)->where('is_active', true)
            ->where('college_id', $collegeId)
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', UniversityRosterSeeder::STUDENT_SEQ_START, UniversityRosterSeeder::STUDENT_SEQ_END))
            ->pluck('student_number');

        if ($students->isEmpty()) {
            $this->command?->warn('Scenario A skipped: no Engineering students found.');

            return 0;
        }

        $target = max(6, (int) round($students->count() * 0.07));
        $weights = [-2 => 2, -1 => 4, 0 => 6];
        $symptomPool = ['fever', 'cough', 'sore throat', 'body aches', 'headache', 'colds'];

        return $this->seedCluster($today, $students, true, $weights, $target, $symptomPool, 'ili', feverRate: 70);
    }

    private function seedScenarioB(Carbon $today): int
    {
        $collegeId = College::where('name', 'College of Business Administration')->value('id');
        $students = Student::query()->where('is_enrolled', true)->where('is_active', true)
            ->where('college_id', $collegeId)
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', UniversityRosterSeeder::STUDENT_SEQ_START, UniversityRosterSeeder::STUDENT_SEQ_END))
            ->pluck('student_number');

        if ($students->isEmpty()) {
            $this->command?->warn('Scenario B skipped: no Business Administration students found.');

            return 0;
        }

        $target = max(5, (int) round($students->count() * 0.05));
        $weights = [-2 => 5, -1 => 3, 0 => 1];
        $symptomPool = ['diarrhea', 'stomach ache', 'nausea', 'vomiting', 'fever'];

        return $this->seedCluster($today, $students, true, $weights, $target, $symptomPool, 'gi', feverRate: 30);
    }

    private function seedScenarioD(Carbon $today): int
    {
        $departmentIds = Department::query()
            ->where(fn ($q) => $q->where('name', 'like', '%Registrar%')->orWhere('name', 'like', '%Cashier%'))
            ->pluck('id');
        $employees = Employee::query()->where('is_active', true)
            ->whereIn('department_id', $departmentIds)
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'employee_number', UniversityRosterSeeder::EMPLOYEE_SEQ_START, UniversityRosterSeeder::EMPLOYEE_SEQ_END))
            ->pluck('employee_number');

        if ($employees->isEmpty()) {
            $this->command?->warn('Scenario D skipped: no Registrar/Cashier employees found.');

            return 0;
        }

        $target = max(4, (int) round($employees->count() * 0.5));
        $weights = [-2 => 3, -1 => 4, 0 => 4];
        $symptomPool = ['red eyes', 'eye itching', 'eye discharge', 'watery eyes'];

        return $this->seedCluster($today, $employees, false, $weights, $target, $symptomPool, 'eye', feverRate: 0);
    }

    private function seedScenarioF(Carbon $today): int
    {
        $collegeId = College::where('name', 'College of Pharmacy')->value('id');
        $students = Student::query()->where('is_enrolled', true)->where('is_active', true)
            ->where('college_id', $collegeId)
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', UniversityRosterSeeder::STUDENT_SEQ_START, UniversityRosterSeeder::STUDENT_SEQ_END))
            ->pluck('student_number');

        if ($students->isEmpty()) {
            $this->command?->warn('Scenario F skipped: no Pharmacy students found.');

            return 0;
        }

        $count = 0;
        $used = [];
        foreach ([-2, -1, 0] as $daysAgo) {
            $day = $today->copy()->subDays(abs($daysAgo));
            if (! $day->isWeekday()) {
                $day = $day->copy()->next(Carbon::MONDAY);
            }

            for ($i = 0; $i < 2; $i++) {
                $patient = $students->random();
                while (in_array($patient, $used, true) && count($used) < $students->count()) {
                    $patient = $students->random();
                }
                $used[] = $patient;

                $this->visit(
                    patientNumber: $patient,
                    isStudent: true,
                    at: $this->randomBusinessTime($day, $today),
                    symptoms: [self::pickOne(['cough', 'colds'])],
                    remarkPool: 'control',
                );
                $count++;
            }
        }

        return $count;
    }

    /** @param \Illuminate\Support\Collection<int, int> $patientNumbers */
    private function seedCluster(Carbon $today, $patientNumbers, bool $isStudent, array $weights, int $target, array $symptomPool, string $remarkPool, int $feverRate): int
    {
        $totalWeight = array_sum($weights);
        $days = [];
        foreach ($weights as $offset => $weight) {
            $day = $today->copy()->addDays($offset);
            if ($day->isWeekday()) {
                $days[$offset] = $weight;
            }
        }
        $totalWeight = array_sum($days) ?: 1;

        $assigned = 0;
        $count = 0;
        $followUpCandidates = [];
        $offsets = array_keys($days);
        $last = end($offsets);

        foreach ($days as $offset => $weight) {
            $isLast = $offset === $last;
            $dayCount = $isLast ? max(0, $target - $assigned) : (int) round($target * $weight / $totalWeight);
            $assigned += $dayCount;
            $day = $today->copy()->addDays($offset);

            for ($i = 0; $i < $dayCount; $i++) {
                $patientNumber = $patientNumbers->random();
                $symptoms = $this->randomSubset($symptomPool, 2, min(4, count($symptomPool)));
                $isFever = self::chance($feverRate);

                $appointment = $this->visit(
                    patientNumber: $patientNumber,
                    isStudent: $isStudent,
                    at: $this->randomBusinessTime($day, $today),
                    symptoms: $symptoms,
                    remarkPool: $remarkPool,
                    feverish: $isFever,
                );
                $count++;

                if (self::chance(27)) {
                    $followUpCandidates[] = [$patientNumber, $appointment->id, $day->copy()];
                }
            }
        }

        foreach ($followUpCandidates as [$patientNumber, $parentId, $visitDay]) {
            $followUpDay = $visitDay->copy()->addDays(random_int(1, 3));
            if ($followUpDay->greaterThan($today)) {
                continue;
            }
            if (! $followUpDay->isWeekday()) {
                continue;
            }

            $this->visit(
                patientNumber: $patientNumber,
                isStudent: $isStudent,
                at: $this->randomBusinessTime($followUpDay, $today),
                symptoms: [],
                remarkPool: 'followup',
                parentAppointmentId: $parentId,
                isFollowUp: true,
            );
            $count++;
        }

        return $count;
    }

    // ---- visit builder ----------------------------------------------------

    private function visit(
        int $patientNumber,
        bool $isStudent,
        Carbon $at,
        array $symptoms,
        string $remarkPool,
        bool $feverish = false,
        ?int $parentAppointmentId = null,
        bool $isFollowUp = false,
    ): StudentAppointment {
        $branch = self::pickBranch();
        $clinicId = Clinic::idForBranch($branch);

        $consultationSymptoms = $isFollowUp ? null : $this->buildSymptomPayload($symptoms);
        $chiefComplaint = $isFollowUp
            ? 'Follow-up Visit'
            : implode(', ', array_unique(array_column($consultationSymptoms, 'body_region')));

        $vitals = $this->vitals($feverish, $isStudent, $patientNumber);

        $appointment = StudentAppointment::create([
            'student_number' => $isStudent ? $patientNumber : null,
            'employee_number' => $isStudent ? null : $patientNumber,
            'parent_appointment_id' => $parentAppointmentId,
            'appointment_date' => $at,
            'reason' => null,
            'chief_complaint' => $chiefComplaint,
            'additional_notes' => self::pickOne(self::REMARKS[$remarkPool]),
            'appointment_type' => null,
            'source' => StudentAppointment::SOURCE_WALK_IN,
            'consultation_type' => 'General Consultation',
            'clinic_branch' => $branch,
            'clinic_id' => $clinicId,
            'scheduled_at' => null,
            'status' => 'completed',
            'consultation_vitals' => $vitals,
            'consultation_symptoms' => $consultationSymptoms,
            'follow_up_plan' => null,
        ]);

        if (self::chance(75)) {
            $this->dispense($appointment, $clinicId, $branch, $symptoms);
        }

        return $appointment;
    }

    private function dispense(StudentAppointment $appointment, ?int $clinicId, string $branch, array $symptoms): void
    {
        $items = $this->inventoryFor($clinicId);
        if (empty($items)) {
            return;
        }

        $preferredNames = $this->preferredItemNames($symptoms);
        $item = null;
        foreach ($preferredNames as $name) {
            foreach ($items as $candidate) {
                if (str_contains(strtolower($candidate->name), strtolower($name))) {
                    $item = $candidate;
                    break 2;
                }
            }
        }
        $item ??= $items[array_rand($items)];

        DispensingRecord::create([
            'student_number' => $appointment->student_number,
            'employee_number' => $appointment->employee_number,
            'appointment_id' => $appointment->id,
            'clinic_branch' => $branch,
            'clinic_id' => $clinicId,
            'dispensed_by' => $this->dispenserFor($branch),
            'dispensed_items' => [[
                'id' => $item->id,
                'name' => $item->name,
                'quantity' => random_int(1, 2),
                'unit' => $item->unit ?? 'pc',
            ]],
            'notes' => null,
        ]);
    }

    private function preferredItemNames(array $symptoms): array
    {
        $names = [];
        foreach ($symptoms as $symptom) {
            $names[] = match (true) {
                in_array($symptom, ['fever', 'headache', 'body aches', 'muscle aches'], true) => 'Paracetamol',
                in_array($symptom, ['diarrhea', 'stomach ache', 'nausea', 'vomiting'], true) => 'Oral Rehydration',
                in_array($symptom, ['cough', 'colds', 'sore throat'], true) => 'Paracetamol',
                default => 'Paracetamol',
            };
        }

        return array_unique($names) ?: ['Paracetamol'];
    }

    /** @return array<int, object> */
    private function inventoryFor(?int $clinicId): array
    {
        if ($clinicId === null) {
            return [];
        }

        return $this->inventoryCache[$clinicId] ??= InventoryItem::query()
            ->where(fn ($q) => $q->where('clinic_id', $clinicId)->orWhereNull('clinic_id'))
            ->get(['id', 'name', 'unit'])
            ->all();
    }

    private function dispenserFor(string $branch): string
    {
        return $this->dispenserCache[$branch] ??= match ($branch) {
            'ST' => $this->staffName('Sarah Johnson'),
            'SV' => $this->staffName('Dr. Michael Chen'),
            default => $this->staffName('Dr. Robert Williams'),
        };
    }

    private function staffName(string $preferred): string
    {
        $exists = User::where('name', $preferred)->exists();

        return $exists ? $preferred : 'Dr. Robert Williams';
    }

    // ---- helpers -----------------------------------------------------

    private function buildSymptomPayload(array $symptoms): array
    {
        $grouped = [];
        foreach ($symptoms as $symptom) {
            $region = self::BODY_REGIONS[$symptom] ?? self::pickOne(self::LIMB_REGIONS);
            $grouped[$region][] = self::chance(15) ? ucfirst($symptom) : $symptom;
        }

        $payload = [];
        foreach ($grouped as $region => $names) {
            $payload[] = ['body_region' => $region, 'symptoms' => array_values(array_unique($names))];
        }

        return $payload;
    }

    private function vitals(bool $feverish, bool $isStudent, int $patientNumber): array
    {
        $temperature = $feverish
            ? round(38.0 + (mt_rand(0, 160) / 100), 1)
            : round(36.2 + (mt_rand(0, 120) / 100), 1);

        $systolicBase = random_int(100, 125);
        $diastolicBase = random_int(60, 80);

        if (! $isStudent) {
            $age = Employee::find($patientNumber)?->age ?? 30;
            if ($age > 45 && self::chance(40)) {
                $systolicBase += random_int(5, 15);
                $diastolicBase += random_int(3, 8);
            }
        }

        return [
            'blood_pressure' => "{$systolicBase}/{$diastolicBase}",
            'temperature' => $temperature,
        ];
    }

    private function weekdaysBetween(Carbon $start, Carbon $end): array
    {
        $days = [];
        $cursor = $start->copy();
        while ($cursor->lessThanOrEqualTo($end)) {
            if ($cursor->isWeekday()) {
                $days[] = $cursor->copy();
            }
            $cursor->addDay();
        }

        return $days;
    }

    private function randomBusinessTime(Carbon $day, Carbon $now): Carbon
    {
        $bucket = self::weightedPick([0 => 55, 1 => 30, 2 => 15]);
        [$startHour, $startMin, $endHour, $endMin] = match ($bucket) {
            0 => [7, 30, 11, 30],
            1 => [13, 0, 15, 0],
            default => [15, 0, 17, 30],
        };

        $startMinutes = $startHour * 60 + $startMin;
        $endMinutes = $endHour * 60 + $endMin;
        $minutes = random_int($startMinutes, $endMinutes);

        $time = $day->copy()->startOfDay()->addMinutes($minutes);

        return $time->greaterThan($now) ? $now->copy()->subMinutes(random_int(1, 30)) : $time;
    }

    private function randomSubset(array $pool, int $min, int $max): array
    {
        $count = random_int($min, max($min, min($max, count($pool))));
        $keys = array_rand($pool, $count);
        $keys = is_array($keys) ? $keys : [$keys];

        return array_map(fn ($k) => $pool[$k], $keys);
    }

    private static function pickOne(array $items)
    {
        return $items[array_rand($items)];
    }

    private static function pickBranch(): string
    {
        return self::weightedPick(['ST' => 65, 'SV' => 25, 'CS' => 10]);
    }

    private static function chance(int $percent): bool
    {
        if ($percent <= 0) {
            return false;
        }

        return random_int(1, 100) <= $percent;
    }

    private static function weightedPick(array $weights): int|string
    {
        $total = array_sum($weights);
        $roll = random_int(1, $total);
        $cumulative = 0;

        foreach ($weights as $key => $weight) {
            $cumulative += $weight;
            if ($roll <= $cumulative) {
                return $key;
            }
        }

        return array_key_first($weights);
    }
}
