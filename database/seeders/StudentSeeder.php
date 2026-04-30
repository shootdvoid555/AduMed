<?php

namespace Database\Seeders;

use App\Models\Student;
use Illuminate\Database\Seeder;

class StudentSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        Student::query()->updateOrCreate(
            ['student_number' => '2026-0001'],
            [
                'name' => 'Juan Dela Cruz',
                'password' => 'student-password',
            ]
        );

        Student::query()->updateOrCreate(
            ['student_number' => '2026-0002'],
            [
                'name' => 'Maria Santos',
                'password' => 'student-password',
            ]
        );
    }
}