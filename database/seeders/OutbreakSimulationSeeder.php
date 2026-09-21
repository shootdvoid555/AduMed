<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\College;
use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class OutbreakSimulationSeeder extends Seeder
{
    private const NORMAL_SYMPTOM_SETS = [
        [['body_region' => 'Head', 'symptoms' => ['Headache']]],
        [['body_region' => 'Respiratory', 'symptoms' => ['Cough', 'Colds']]],
        [['body_region' => 'Abdomen', 'symptoms' => ['Stomach ache']]],
        [['body_region' => 'Throat', 'symptoms' => ['Sore throat']]],
        [['body_region' => 'Whole Body', 'symptoms' => ['Fatigue']]],
    ];

    private const LEPTOSPIROSIS_SYMPTOMS = [
        ['body_region' => 'Whole Body', 'symptoms' => ['Fever', 'Muscle aches']],
        ['body_region' => 'Legs', 'symptoms' => ['Calf pain']],
        ['body_region' => 'Eyes', 'symptoms' => ['Red eyes']],
    ];

    public function run(): void
    {
        $dummyStudentNumbers = Student::query()
            ->whereBetween('student_number', [StudentSeeder::DUMMY_RANGE_START, StudentSeeder::DUMMY_RANGE_END])
            ->pluck('student_number');

        StudentAppointment::query()
            ->whereIn('student_number', $dummyStudentNumbers)
            ->delete();

        $dummyStudents = Student::query()
            ->whereBetween('student_number', [StudentSeeder::DUMMY_RANGE_START, StudentSeeder::DUMMY_RANGE_END])
            ->get(['student_number', 'college_id']);

        if ($dummyStudents->isEmpty()) {
            $this->command?->warn('No dummy students found. Run StudentSeeder first.');

            return;
        }

        $clinicId = Clinic::query()->value('id');

        // Phase A: baseline, days -14 to -1
        for ($daysAgo = 14; $daysAgo >= 1; $daysAgo--) {
            $day = Carbon::today()->subDays($daysAgo);
            $count = random_int(3, 5);

            for ($i = 0; $i < $count; $i++) {
                $student = $dummyStudents->random();

                StudentAppointment::create([
                    'student_number' => $student->student_number,
                    'appointment_date' => $day->copy()->addHours(random_int(8, 16)),
                    'scheduled_at' => $day->copy()->addHours(random_int(8, 16)),
                    'reason' => 'Routine consultation',
                    'chief_complaint' => 'General consultation',
                    'appointment_type' => 'consultation',
                    'source' => 'walk_in',
                    'consultation_type' => 'general',
                    'status' => 'completed',
                    'consultation_symptoms' => self::NORMAL_SYMPTOM_SETS[array_rand(self::NORMAL_SYMPTOM_SETS)],
                    'clinic_id' => $clinicId,
                ]);
            }
        }

        // Phase B: anomaly spike, today, College of Engineering
        $engineeringStudents = $dummyStudents->where('college_id', College::where('name', 'College of Engineering')->value('id'))->values();

        if ($engineeringStudents->isEmpty()) {
            $this->command?->warn('No dummy students in College of Engineering. Cannot seed outbreak spike.');

            return;
        }

        $today = Carbon::today();

        for ($i = 0; $i < 25; $i++) {
            $student = $engineeringStudents[$i % $engineeringStudents->count()];

            StudentAppointment::create([
                'student_number' => $student->student_number,
                'appointment_date' => $today->copy()->addHours(random_int(8, 16))->addMinutes(random_int(0, 59)),
                'scheduled_at' => $today->copy()->addHours(random_int(8, 16))->addMinutes(random_int(0, 59)),
                'reason' => 'Fever and body pain',
                'chief_complaint' => 'Fever with muscle pain and red eyes',
                'appointment_type' => 'consultation',
                'source' => 'walk_in',
                'consultation_type' => 'general',
                'status' => 'completed',
                'consultation_symptoms' => self::LEPTOSPIROSIS_SYMPTOMS,
                'clinic_id' => $clinicId,
            ]);
        }
    }
}
