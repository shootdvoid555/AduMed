<?php

namespace Database\Seeders;

use App\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StudentSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Helper to split name into first, middle initial, last
        $parseName = function (string $fullName): array {
            $parts = preg_split('/\s+/', trim($fullName));
            $first = array_shift($parts);
            $last = array_pop($parts);
            $middle = empty($parts) ? null : strtoupper(substr(implode(' ', $parts), 0, 1));
            return compact('first', 'middle', 'last');
        };

        $students = [
            ['number' => 202600001, 'name' => 'Juan Dela Cruz', 'college' => 'College of Medicine', 'department' => 'Internal Medicine', 'program' => 'Doctor of Medicine', 'is_scholar' => true, 'scholar_type' => 'Dean\'s List'],
            ['number' => 202600002, 'name' => 'Maria Santos', 'college' => 'College of Medicine', 'department' => 'Surgery', 'program' => 'Doctor of Medicine', 'is_scholar' => false, 'scholar_type' => null],
            ['number' => 202600003, 'name' => 'Jose Reyes', 'college' => 'College of Engineering', 'department' => 'Civil Engineering', 'program' => 'BS Civil Engineering', 'is_scholar' => false, 'scholar_type' => null],
            ['number' => 202600004, 'name' => 'Ana Fernandez', 'college' => 'College of Engineering', 'department' => 'Mechanical Engineering', 'program' => 'BS Mechanical Engineering', 'is_scholar' => true, 'scholar_type' => 'CHED Scholarship'],
            ['number' => 202600005, 'name' => 'Carlos Mendoza', 'college' => 'College of Business Administration', 'department' => 'Accounting', 'program' => 'BS Accountancy', 'is_scholar' => false, 'scholar_type' => null],
            ['number' => 202600006, 'name' => 'Rosa Martinez', 'college' => 'College of Business Administration', 'department' => 'Management', 'program' => 'BS Business Administration', 'is_student_assistant' => true, 'assistant_dept' => 'Administration'],
        ];

        foreach ($students as $record) {
            $nameData = $parseName($record['name']);

            Student::query()->updateOrCreate(
                ['student_number' => $record['number']],
                [
                    'first_name' => $nameData['first'],
                    'middle_initial' => $nameData['middle'],
                    'last_name' => $nameData['last'],
                    'password' => Hash::make('student-password'),
                    'college' => $record['college'],
                    'department' => $record['department'],
                    'program' => $record['program'],
                    'is_enrolled' => true,
                    'is_scholar' => $record['is_scholar'] ?? false,
                    'scholar_type' => $record['scholar_type'] ?? null,
                    'is_student_assistant' => $record['is_student_assistant'] ?? false,
                    'student_assistant_department' => $record['assistant_dept'] ?? null,
                ]
            );
        }
    }
}