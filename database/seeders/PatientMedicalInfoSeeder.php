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
        $students = Student::all();

        $medicalConditions = [
            ['condition' => 'Influenza', 'severity' => 'moderate', 'symptoms' => 'Fever, cough, body aches'],
            ['condition' => 'COVID-19', 'severity' => 'mild', 'symptoms' => 'Sore throat, runny nose'],
            ['condition' => 'Gastroenteritis', 'severity' => 'severe', 'symptoms' => 'Nausea, vomiting, diarrhea'],
            ['condition' => 'Chickenpox', 'severity' => 'moderate', 'symptoms' => 'Rash, fever, itching'],
            ['condition' => 'Measles', 'severity' => 'severe', 'symptoms' => 'High fever, rash, conjunctivitis'],
        ];

        // Create medical cases for outbreak tracking
        $index = 0;
        foreach ($students as $student) {
            if ($index >= 15) break; // Create medical records for first 15 students

            $condition = $medicalConditions[$index % count($medicalConditions)];
            
            DB::table('patient_medical_infos')->insert([
                'student_id' => $student->id,
                'medical_condition' => $condition['condition'],
                'severity_level' => $condition['severity'],
                'symptoms' => $condition['symptoms'],
                'is_outbreak_case' => DB::raw('true'),
                'onset_date' => now()->subDays(rand(0, 7))->toDateString(),
                'college' => $student->college,
                'department' => $student->department,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            $index++;
        }
    }
}
