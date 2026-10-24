<?php

namespace Database\Seeders;

use App\Models\ClinicAvailability;
use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Additive, idempotent seed data for k6 load testing. Never truncates,
 * never deletes — every insert is either updateOrCreate/firstOrCreate keyed
 * on a stable identifier, or explicitly checked for existing count before
 * topping up. Safe to run repeatedly (e.g. once per DB_SCHEMA) without
 * duplicating logical records or invalidating an already-written pool.json.
 *
 * Assumes ClinicStaffSeeder has already run in this schema (nurse@clinic.com
 * / director@clinic.com must exist) — it does not create staff accounts.
 *
 * Pool sizes are derived from named workload constants below, not picked
 * arbitrarily. They assume the mandatory tiers (1 + 30 patient VUs) will
 * run, and the nurse/clinical workloads are sized to their own realistic
 * (single-digit) concurrency, independent of whether the 50/100 patient
 * stress tiers end up being achievable on the Render free tier.
 */
class LoadTestSeeder extends Seeder
{
    /** Student numbers reserved for load testing — distinct from StudentSeeder's 202699901-950 and DevTestUsersSeeder's 202600001. */
    public const PATIENT_NUMBER_START = 209000001;

    /** Highest patient-workload tier we might run (the 100-VU stress tier), plus headroom for repeated baseline runs and VU reuse across separate test days. */
    public const PATIENT_COUNT = 150;

    public const PATIENT_PASSWORD = 'loadtest-password';

    /** Nurse Master Schedule workload: assume up to 8 concurrent nurse VUs (see load-tests/README.md), each completing ~15 iterations over a short sustained run. */
    private const NURSE_VUS = 8;

    private const NURSE_ITERATIONS_PER_VU = 15;

    /** Total actions across approve+reject+reschedule combined, split evenly three ways below. */
    private const NURSE_ACTION_POOL = self::NURSE_VUS * self::NURSE_ITERATIONS_PER_VU; // 120

    private const PENDING_PER_ACTION = self::NURSE_ACTION_POOL; // one dedicated pool per action, not a shared 120 split 3 ways, so nurse concurrency never starves one action type

    /** Reschedule needs a valid open target slot per attempt; one open day covers many time slots, so far fewer days are needed than PENDING_PER_ACTION. */
    private const AVAILABILITY_DAYS = 30;

    private const AVAILABILITY_TIMES = ['09:00', '11:00', '13:00', '15:00'];

    /** Clinical triage submission workload: director-only, single VU realistically, generous iteration count for a sustained run. */
    private const CONSULTATION_COUNT = 150;

    private const NURSE_BRANCH = 'ST Clinic';

    /** Monotonically increasing minute offset for timestampGenerator(), shared across every call within one run() so no two seeded rows ever collide with each other. */
    private int $timestampCursor = 0;

    public function run(): void
    {
        // Test data with a shared, known password and must_change_password
        // off — never in production. Mirrors AnalyticsSeedTestDataCommand's
        // refusal, but with no override: a seeder takes no options. Throwing
        // (rather than returning) makes `db:seed` exit non-zero and stops any
        // seeder that calls this one.
        if (app()->environment('production')) {
            throw new \RuntimeException(static::class.' refuses to run in production.');
        }

        $patients = $this->ensurePatients();
        $availabilityDates = $this->ensureAvailability();
        $usedTimestamps = $this->existingTimestamps();
        $pendingPools = $this->ensurePendingAppointments($patients, $usedTimestamps);
        $consultationAppointments = $this->ensureConsultationAppointments($patients, $usedTimestamps);

        $this->writePool($patients, $availabilityDates, $pendingPools, $consultationAppointments);

        $this->command?->info('Load-test data ready: '.count($patients).' patients, '
            .array_sum(array_map('count', $pendingPools)).' pending appointments, '
            .count($consultationAppointments).' consultation-ready appointments.');
    }

    /**
     * @return array<int, array{number:int}>
     */
    private function ensurePatients(): array
    {
        $patients = [];

        for ($i = 0; $i < self::PATIENT_COUNT; $i++) {
            $number = self::PATIENT_NUMBER_START + $i;

            Student::query()->updateOrCreate(
                ['student_number' => $number],
                [
                    'first_name' => 'LoadTest',
                    'last_name' => 'Patient'.$i,
                    'email' => "loadtest.patient{$number}@example.test",
                    'phone' => '09170000000',
                    'password' => Hash::make(self::PATIENT_PASSWORD),
                    'birthdate' => '2000-01-01',
                    'is_enrolled' => true,
                    'must_change_password' => false,
                ]
            );

            $patients[] = ['number' => $number];
        }

        return $patients;
    }

    /**
     * @return array<int, string> Y-m-d dates opened on the nurse's branch.
     */
    private function ensureAvailability(): array
    {
        $dates = [];
        $slots = array_fill_keys(self::AVAILABILITY_TIMES, true);

        for ($i = 1; $i <= self::AVAILABILITY_DAYS; $i++) {
            $date = now()->addDays($i)->toDateString();
            $dates[] = $date;

            ClinicAvailability::query()->updateOrCreate(
                ['date' => $date, 'clinic_branch' => self::NURSE_BRANCH],
                ['is_open' => true, 'slots' => $slots]
            );
        }

        return $dates;
    }

    /**
     * Every scheduled_at already in use for NURSE_BRANCH by a non-slot-releasing
     * appointment — the partial unique index applies across ALL such rows,
     * not just this seeder's own, so top-up runs must avoid colliding with
     * both prior seeder runs and anything else already in the schema.
     *
     * @return array<string, true> keyed by 'Y-m-d H:i:s' for O(1) lookup
     */
    private function existingTimestamps(): array
    {
        return StudentAppointment::query()
            ->where('clinic_branch', self::NURSE_BRANCH)
            ->whereNotIn('status', StudentAppointment::SLOT_RELEASING_STATUSES)
            ->whereNotNull('scheduled_at')
            ->pluck('scheduled_at')
            ->mapWithKeys(fn ($at) => [\Illuminate\Support\Carbon::parse($at)->format('Y-m-d H:i:s') => true])
            ->all();
    }

    /**
     * Walks forward minute-by-minute from a fixed anchor, skipping anything
     * already reserved (by the DB or by an earlier call in this same run),
     * so every timestamp this seeder hands out is guaranteed unique against
     * the (clinic_branch, scheduled_at) partial unique index.
     *
     * @param  array<string, true>  $usedTimestamps
     */
    private function nextTimestamp(array &$usedTimestamps): string
    {
        $anchor = now()->addDays(5)->startOfMinute();

        do {
            $candidate = $anchor->copy()->addMinutes($this->timestampCursor)->format('Y-m-d H:i:s');
            $this->timestampCursor++;
        } while (isset($usedTimestamps[$candidate]));

        $usedTimestamps[$candidate] = true;

        return $candidate;
    }

    /**
     * One dedicated, disjoint pool of `pending` appointments per action
     * (approve/reject/reschedule), each identified by a marker in `reason`
     * so re-running the seeder can top up rather than duplicate.
     *
     * @param  array<int, array{number:int}>  $patients
     * @param  array<string, true>  $usedTimestamps
     * @return array<string, array<int, int>> action => list of appointment IDs
     */
    private function ensurePendingAppointments(array $patients, array &$usedTimestamps): array
    {
        $pools = [];

        foreach (['approve', 'reject', 'reschedule'] as $action) {
            $marker = "loadtest-pending-{$action}";
            $existingIds = StudentAppointment::query()
                ->where('reason', $marker)
                ->where('status', 'pending')
                ->pluck('id')
                ->all();

            $needed = self::PENDING_PER_ACTION - count($existingIds);

            for ($i = 0; $i < $needed; $i++) {
                $patient = $patients[array_rand($patients)];

                $appointment = StudentAppointment::query()->create([
                    'student_number' => $patient['number'],
                    'full_name' => 'LoadTest Patient',
                    'id_number' => (string) $patient['number'],
                    'scheduled_at' => $this->nextTimestamp($usedTimestamps),
                    'appointment_type' => 'General',
                    'clinic_branch' => self::NURSE_BRANCH,
                    'status' => 'pending',
                    'source' => StudentAppointment::SOURCE_ONLINE,
                    'reason' => $marker,
                ]);

                $existingIds[] = $appointment->id;
            }

            $pools[$action] = $existingIds;
        }

        return $pools;
    }

    /**
     * `approved`, type `General` appointments ready for storeConsultation().
     * Branch left null-compatible (director's clinic_branch is null, so the
     * branch check in lockForCompletion() is skipped regardless of what's
     * stored here) — paired 1:1 with a patient number k6 must submit as
     * `student_id`.
     *
     * @param  array<int, array{number:int}>  $patients
     * @param  array<string, true>  $usedTimestamps
     * @return array<int, array{id:int, patient_number:int}>
     */
    private function ensureConsultationAppointments(array $patients, array &$usedTimestamps): array
    {
        $marker = 'loadtest-consultation-ready';

        $existing = StudentAppointment::query()
            ->where('reason', $marker)
            ->where('status', 'approved')
            ->get(['id', 'student_number'])
            ->map(fn ($a) => ['id' => $a->id, 'patient_number' => $a->student_number])
            ->all();

        $needed = self::CONSULTATION_COUNT - count($existing);

        for ($i = 0; $i < $needed; $i++) {
            $patient = $patients[array_rand($patients)];

            $appointment = StudentAppointment::query()->create([
                'student_number' => $patient['number'],
                'full_name' => 'LoadTest Patient',
                'id_number' => (string) $patient['number'],
                'scheduled_at' => $this->nextTimestamp($usedTimestamps),
                'appointment_type' => 'General',
                'clinic_branch' => self::NURSE_BRANCH,
                'status' => 'approved',
                'source' => StudentAppointment::SOURCE_ONLINE,
                'reason' => $marker,
            ]);

            $existing[] = ['id' => $appointment->id, 'patient_number' => $patient['number']];
        }

        return $existing;
    }

    /**
     * @param  array<int, array{number:int}>  $patients
     * @param  array<int, string>  $availabilityDates
     * @param  array<string, array<int, int>>  $pendingPools
     * @param  array<int, array{id:int, patient_number:int}>  $consultationAppointments
     */
    private function writePool(array $patients, array $availabilityDates, array $pendingPools, array $consultationAppointments): void
    {
        $pool = [
            'generated_at' => now()->toIso8601String(),
            'nurse_branch' => self::NURSE_BRANCH,
            'patient_numbers' => array_map(fn ($p) => $p['number'], $patients),
            'availability_dates' => $availabilityDates,
            'availability_times' => self::AVAILABILITY_TIMES,
            'pending_appointment_ids' => $pendingPools,
            'consultation_appointments' => $consultationAppointments,
        ];

        $path = base_path('load-tests/data/pool.json');
        file_put_contents($path, json_encode($pool, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
