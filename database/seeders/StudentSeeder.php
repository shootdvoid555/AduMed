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
        // College of Medicine students
        Student::query()->updateOrCreate(
            ['student_number' => '2026-0001'],
            [
                'name' => 'Juan Dela Cruz',
                'password' => 'student-password',
                'college' => 'College of Medicine',
                'department' => 'Internal Medicine',
                'population_size' => 150,
            ]
        );

        Student::query()->updateOrCreate(
            ['student_number' => '2026-0002'],
            [
                'name' => 'Maria Santos',
                'password' => 'student-password',
                'college' => 'College of Medicine',
                'department' => 'Surgery',
                'population_size' => 120,
            ]
        );

        // College of Engineering students
        Student::query()->updateOrCreate(
            ['student_number' => '2026-0003'],
            [
                'name' => 'Jose Reyes',
                'password' => 'student-password',
                'college' => 'College of Engineering',
                'department' => 'Civil Engineering',
                'population_size' => 200,
            ]
        );

        Student::query()->updateOrCreate(
            ['student_number' => '2026-0004'],
            [
                'name' => 'Ana Fernandez',
                'password' => 'student-password',
                'college' => 'College of Engineering',
                'department' => 'Mechanical Engineering',
                'population_size' => 180,
            ]
        );

        // College of Business Administration students
        Student::query()->updateOrCreate(
            ['student_number' => '2026-0005'],
            [
                'name' => 'Carlos Mendoza',
                'password' => 'student-password',
                'college' => 'College of Business Administration',
                'department' => 'Accounting',
                'population_size' => 250,
            ]
        );

        Student::query()->updateOrCreate(
            ['student_number' => '2026-0006'],
            [
                'name' => 'Rosa Martinez',
                'password' => 'student-password',
                'college' => 'College of Business Administration',
                'department' => 'Management',
                'population_size' => 220,
            ]
        );
    }
}