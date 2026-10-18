<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Generates demo consultations for the Outbreak Analytics dashboard. Everything
 * is created through the Eloquent models (so encrypted fields are encrypted
 * exactly like real data) and tracked in the analytics test-data registry so
 * `--purge` can remove it. Never scheduled; refuses to run in production.
 */
class AnalyticsSeedDemoCommand extends Command
{
    protected $signature = 'analytics:seed-demo
        {--purge : Remove previously seeded demo data instead of creating it}
        {--days=30 : How many days of history to generate}
        {--allow-production : Run even when APP_ENV is production}';

    protected $description = 'Seed (or purge) demo consultations for Outbreak Analytics';

    private const STUDENT_BASE = 990000000; // 9 digits, reserved demo range

    private const EMPLOYEE_BASE = 998000; // 6 digits, reserved demo range

    private const SYMPTOM_SETS = [
        ['Headache'], ['Cough'], ['Fever'], ['Colds'], ['Muscle aches'], ['Cough', 'Colds'], ['Fever', 'Headache'],
        ['Stomach ache'], ['Sore throat'], ['Fatigue'],
    ];

    public function handle(AnalyticsRefreshService $analytics): int
    {
        if (app()->environment('production') && ! $this->option('allow-production')) {
            $this->error('Refusing to seed demo data in production. Use --allow-production only if you are sure.');

            return self::FAILURE;
        }

        $this->option('purge') ? $this->purge() : $this->seed((int) $this->option('days'));

        $analytics->rebuild();
        $this->info('Analytics rebuilt.');

        return self::SUCCESS;
    }

    private function seed(int $days): void
    {
        if (DB::table(T::table(T::TEST_DATA_REGISTRY))->exists()) {
            $this->warn('Demo data already exists. Run with --purge first.');

            return;
        }

        mt_srand(20261018); // reproducible demo data
        Hash::driver('bcrypt')->setRounds(4);

        $colleges = $this->colleges();
        $offices = $this->offices();
        $clinics = Clinic::query()->get();
        if ($clinics->isEmpty()) {
            $clinics = collect([Clinic::create(['name' => 'Demo Clinic', 'is_active' => true, 'accepts_appointments' => true])]);
            $this->register('clinic', (string) $clinics->first()->id);
        }

        $students = [];
        foreach ($colleges as $i => $college) {
            foreach (range(1, 12) as $n) {
                $number = self::STUDENT_BASE + $i * 100 + $n;
                Student::create([
                    'student_number' => $number, 'first_name' => 'Demo', 'last_name' => 'Student', 'password' => 'demo-password',
                    'college_id' => $college->id, 'department' => 'Demo', 'is_enrolled' => true, 'is_active' => true,
                ]);
                $this->register('student', (string) $number);
                $students[$college->id][] = $number;
            }
        }

        $employees = [];
        foreach ($offices as $i => $office) {
            foreach (range(1, 5) as $n) {
                $number = self::EMPLOYEE_BASE + $i * 10 + $n;
                Employee::create([
                    'employee_number' => $number, 'first_name' => 'Demo', 'last_name' => 'Employee', 'password' => 'demo-password',
                    'department_id' => $office->id, 'is_active' => true,
                ]);
                $this->register('employee', (string) $number);
                $employees[$office->id][] = $number;
            }
        }

        $created = 0;
        $visit = function (string $field, int $number, int $daysAgo, array $symptoms, int $hour) use ($clinics, &$created) {
            $appointment = StudentAppointment::create([
                $field => $number,
                'appointment_date' => now()->subDays($daysAgo)->setTime($hour, mt_rand(0, 59)),
                'chief_complaint' => implode(', ', $symptoms),
                'appointment_type' => 'General',
                'source' => mt_rand(0, 1) ? 'online' : 'walk_in',
                'status' => 'completed',
                'clinic_id' => $clinics[mt_rand(0, $clinics->count() - 1)]->id,
                'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => $symptoms]],
            ]);
            $this->register('appointment', (string) $appointment->id);
            $created++;
        };

        // Baseline: a few visits a day across every college and office.
        for ($daysAgo = $days; $daysAgo >= 1; $daysAgo--) {
            foreach (range(1, mt_rand(2, 5)) as $_) {
                $college = $colleges[mt_rand(0, $colleges->count() - 1)];
                $visit('student_number', $students[$college->id][mt_rand(0, 11)], $daysAgo, self::SYMPTOM_SETS[mt_rand(0, count(self::SYMPTOM_SETS) - 1)], mt_rand(8, 16));
            }
            if (mt_rand(0, 2) === 0) {
                $office = $offices[mt_rand(0, $offices->count() - 1)];
                $visit('employee_number', $employees[$office->id][mt_rand(0, 4)], $daysAgo, self::SYMPTOM_SETS[mt_rand(0, count(self::SYMPTOM_SETS) - 1)], mt_rand(8, 16));
            }
        }

        // Outbreak cluster 1: students in the first college, cough, today.
        foreach (range(0, 7) as $n) {
            $visit('student_number', $students[$colleges[0]->id][$n], 0, ['Cough'], 8 + $n);
        }
        // Outbreak cluster 2: first office, fever, today.
        foreach (range(0, 3) as $n) {
            $visit('employee_number', $employees[$offices[0]->id][$n], 0, ['Fever'], 9 + $n);
        }
        // Below-threshold cluster: two colds cases in the second college.
        foreach (range(0, 1) as $n) {
            $visit('student_number', $students[$colleges[1]->id][$n], 0, ['Colds'], 13 + $n);
        }

        $this->info("Seeded {$created} demo consultations.");
    }

    private function purge(): void
    {
        $registry = DB::table(T::table(T::TEST_DATA_REGISTRY));
        $keys = fn (string $entity) => (clone $registry)->where('entity', $entity)->pluck('entity_key')->all();

        StudentAppointment::query()->whereIn('id', $keys('appointment'))->delete();
        Student::query()->whereIn('student_number', $keys('student'))->delete();
        Employee::query()->whereIn('employee_number', $keys('employee'))->delete();
        College::query()->whereIn('id', $keys('college'))->delete();
        Department::query()->whereIn('id', $keys('office'))->delete();
        Clinic::query()->whereIn('id', $keys('clinic'))->delete();

        $registry->delete();
        $this->info('Demo data removed.');
    }

    /** @return \Illuminate\Support\Collection<int, College> */
    private function colleges()
    {
        $colleges = College::query()->orderBy('id')->limit(4)->get();
        for ($i = $colleges->count(); $i < 3; $i++) {
            $college = College::create(['name' => 'Demo College '.($i + 1)]);
            $this->register('college', (string) $college->id);
            $colleges->push($college);
        }

        return $colleges->values();
    }

    /** @return \Illuminate\Support\Collection<int, Department> */
    private function offices()
    {
        $offices = Department::query()->orderBy('id')->limit(3)->get();
        for ($i = $offices->count(); $i < 2; $i++) {
            $office = Department::create(['name' => 'Demo Office '.($i + 1)]);
            $this->register('office', (string) $office->id);
            $offices->push($office);
        }

        return $offices->values();
    }

    private function register(string $entity, string $key): void
    {
        DB::table(T::table(T::TEST_DATA_REGISTRY))->insert(['entity' => $entity, 'entity_key' => $key, 'created_at' => now()]);
    }
}
