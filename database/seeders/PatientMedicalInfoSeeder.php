<?php

namespace Database\Seeders;

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use Illuminate\Database\Seeder;

class PatientMedicalInfoSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $medicalConditions = [
            ['condition' => 'Influenza', 'severity' => 'moderate', 'symptoms' => 'Fever, cough, body aches'],
            ['condition' => 'Common Cold', 'severity' => 'mild', 'symptoms' => 'Sneezing, runny nose, sore throat'],
            ['condition' => 'Gastroenteritis', 'severity' => 'severe', 'symptoms' => 'Nausea, vomiting, diarrhea'],
            ['condition' => 'Migraine', 'severity' => 'moderate', 'symptoms' => 'Severe headache, nausea, sensitivity to light'],
            ['condition' => 'Allergy Reaction', 'severity' => 'mild', 'symptoms' => 'Itching, hives, sneezing'],
            ['condition' => 'Bronchitis', 'severity' => 'moderate', 'symptoms' => 'Persistent cough, chest discomfort'],
            ['condition' => 'Strep Throat', 'severity' => 'moderate', 'symptoms' => 'Severe sore throat, difficulty swallowing'],
            ['condition' => 'Asthma Attack', 'severity' => 'severe', 'symptoms' => 'Shortness of breath, wheezing, chest tightness'],
            ['condition' => 'Urinary Tract Infection', 'severity' => 'moderate', 'symptoms' => 'Burning sensation, frequent urination'],
            ['condition' => 'Chickenpox', 'severity' => 'moderate', 'symptoms' => 'Rash, fever, itching'],
            ['condition' => 'Measles', 'severity' => 'severe', 'symptoms' => 'High fever, rash, conjunctivitis'],
            ['condition' => 'Dental Abscess', 'severity' => 'moderate', 'symptoms' => 'Tooth pain, swelling, sensitivity to bite'],
        ];

        // Seed patient medical info for the dummy students only, so real patients' records are never touched.
        $students = Student::query()
            ->whereBetween('student_number', [StudentSeeder::DUMMY_RANGE_START, StudentSeeder::DUMMY_RANGE_END])
            ->orderBy('student_number')
            ->get();
        if ($students->isEmpty()) {
            return;
        }

        $students = $students->take(12);
        foreach ($students as $index => $student) {
            $condition = $medicalConditions[$index % count($medicalConditions)];

            PatientMedicalInfo::query()->updateOrCreate(
                ['student_number' => $student->student_number],
                [
                    'medical_condition' => $condition['condition'],
                    'severity_level' => $condition['severity'],
                    'symptoms' => $condition['symptoms'],
                    'is_outbreak_case' => ($index + 1) % 5 === 0,
                    'onset_date' => now()->subDays($index * 2 + 1)->toDateString(),
                    'college' => $student->college?->name,
                    'department' => $student->department,
                    'program' => $student->program,
                ]
            );
        }
    }
}
