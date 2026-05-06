<?php

namespace Database\Seeders;

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PatientMedicalInfoSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $medicalConditions = [
            ['condition' => 'Influenza', 'severity' => 'moderate', 'symptoms' => 'Fever, cough, body aches'],
            ['condition' => 'COVID-19', 'severity' => 'mild', 'symptoms' => 'Sore throat, runny nose'],
            ['condition' => 'Gastroenteritis', 'severity' => 'severe', 'symptoms' => 'Nausea, vomiting, diarrhea'],
            ['condition' => 'Chickenpox', 'severity' => 'moderate', 'symptoms' => 'Rash, fever, itching'],
            ['condition' => 'Measles', 'severity' => 'severe', 'symptoms' => 'High fever, rash, conjunctivitis'],
            ['condition' => 'Common Cold', 'severity' => 'mild', 'symptoms' => 'Cough, sneezing, runny nose'],
            ['condition' => 'Bronchitis', 'severity' => 'moderate', 'symptoms' => 'Persistent cough, chest discomfort'],
            ['condition' => 'Strep Throat', 'severity' => 'moderate', 'symptoms' => 'Severe sore throat, difficulty swallowing'],
            ['condition' => 'Migraine', 'severity' => 'moderate', 'symptoms' => 'Severe headache, nausea, sensitivity to light'],
            ['condition' => 'Asthma Attack', 'severity' => 'severe', 'symptoms' => 'Shortness of breath, wheezing, chest tightness'],
            ['condition' => 'Allergy Reaction', 'severity' => 'mild', 'symptoms' => 'Itching, hives, sneezing'],
            ['condition' => 'Urinary Tract Infection', 'severity' => 'moderate', 'symptoms' => 'Burning sensation, frequent urination'],
        ];

        // Seed patient medical info using actual Student IDs to satisfy FK constraints
        $students = Student::all();
        if ($students->isEmpty()) {
            return;
        }

        $students = $students->take(50);
        foreach ($students as $index => $student) {
            $condition = $medicalConditions[$index % count($medicalConditions)];

            DB::table('patient_medical_infos')->insertOrIgnore([
                'patient_id' => $student->id,
                'medical_condition' => $condition['condition'],
                'severity_level' => $condition['severity'],
                'symptoms' => $condition['symptoms'],
                'is_outbreak_case' => ($index + 1) % 5 === 0 ? true : false,
                'onset_date' => now()->subDays(rand(0, 30))->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
