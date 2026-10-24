<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StudentSeeder extends Seeder
{
    // Student numbers are YYYY + 5 digits (9 total). The 99xxx tail sits above the real 2026 roster.
    public const DUMMY_RANGE_START = 202699901;

    public const DUMMY_RANGE_END = 202699950;

    private const COLLEGES = [
        'College of Architecture',
        'College of Business Administration',
        'College of Computing and Information Technology',
        'College of Education and Liberal Arts',
        'College of Engineering',
    ];

    private const DEPARTMENTS = [
        'College of Architecture' => ['Architecture'],
        'College of Business Administration' => ['Accounting', 'Management', 'Marketing'],
        'College of Computing and Information Technology' => ['Information Technology', 'Computer Science'],
        'College of Education and Liberal Arts' => ['Elementary Education', 'Psychology'],
        'College of Engineering' => ['Civil Engineering', 'Mechanical Engineering', 'Computer Engineering'],
    ];

    private const PROGRAMS = [
        'Architecture' => 'BS Architecture',
        'Accounting' => 'BS Accountancy',
        'Management' => 'BS Business Administration',
        'Marketing' => 'BS Marketing Management',
        'Information Technology' => 'BS Information Technology',
        'Computer Science' => 'BS Computer Science',
        'Elementary Education' => 'BEEd',
        'Psychology' => 'BS Psychology',
        'Civil Engineering' => 'BS Civil Engineering',
        'Mechanical Engineering' => 'BS Mechanical Engineering',
        'Computer Engineering' => 'BS Computer Engineering',
    ];

    private const FIRST_NAMES = [
        'Juan', 'Maria', 'Jose', 'Ana', 'Carlos', 'Rosa', 'Miguel', 'Carmen', 'Antonio', 'Isabel',
        'Francisco', 'Teresa', 'Ramon', 'Luz', 'Eduardo', 'Corazon', 'Ricardo', 'Josefina', 'Manuel', 'Remedios',
        'Angelo', 'Bianca', 'Dennis', 'Erika', 'Felipe', 'Grace', 'Henry', 'Irene', 'Jerome', 'Katrina',
        'Leo', 'Marites', 'Noel', 'Olivia', 'Paolo', 'Queenie', 'Rafael', 'Susan', 'Timothy', 'Vanessa',
        'Wilfredo', 'Ximena', 'Yolanda', 'Zaldy', 'Arnel', 'Beverly', 'Christian', 'Daisy', 'Edgar', 'Fatima',
    ];

    private const LAST_NAMES = [
        'Dela Cruz', 'Santos', 'Reyes', 'Fernandez', 'Mendoza', 'Martinez', 'Garcia', 'Torres', 'Ramos', 'Flores',
        'Bautista', 'Villanueva', 'Castro', 'Gonzales', 'Aquino', 'Domingo', 'Pascual', 'Salazar', 'Navarro', 'Cruz',
        'Rivera', 'Aguilar', 'Mercado', 'Ocampo', 'Rosario', 'Diaz', 'Marquez', 'Ignacio', 'Guevarra', 'Padilla',
        'Lopez', 'Manalo', 'Cabrera', 'Sison', 'Tan', 'Uy', 'Valdez', 'Yap', 'Zamora', 'Abad',
        'Bernardo', 'Concepcion', 'Dizon', 'Espiritu', 'Galvez', 'Hernandez', 'Isip', 'Jimenez', 'Kalaw', 'Lacson',
    ];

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

        Student::query()
            ->whereBetween('student_number', [self::DUMMY_RANGE_START, self::DUMMY_RANGE_END])
            ->delete();

        $collegeIds = College::pluck('id', 'name');

        for ($i = 0; $i < 50; $i++) {
            $studentNumber = self::DUMMY_RANGE_START + $i;
            $college = self::COLLEGES[$i % count(self::COLLEGES)];
            $department = self::DEPARTMENTS[$college][array_rand(self::DEPARTMENTS[$college])];
            $program = self::PROGRAMS[$department];

            $firstName = self::FIRST_NAMES[$i];
            $lastName = self::LAST_NAMES[$i];
            $isScholar = (bool) random_int(0, 1);
            $isStudentAssistant = (bool) random_int(0, 1);
            $isAthlete = (bool) random_int(0, 1);

            Student::query()->updateOrCreate(
                ['student_number' => $studentNumber],
                [
                    'last_name' => $lastName,
                    'first_name' => $firstName,
                    'middle_initial' => chr(random_int(65, 90)),
                    'suffix' => null,
                    'password' => Hash::make('student-password'),
                    'college_id' => $collegeIds[$college],
                    'department' => $department,
                    'program' => $program,
                    'is_enrolled' => true,
                    'is_active' => true,
                    'is_scholar' => $isScholar,
                    'scholar_type' => $isScholar ? 'Academic Scholarship' : null,
                    'is_student_assistant' => $isStudentAssistant,
                    'student_assistant_department' => $isStudentAssistant ? $department : null,
                    'email' => "dummy_{$studentNumber}@adamson.edu.ph",
                    'phone' => '09' . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
                    'birthdate' => now()->subYears(random_int(18, 24))->subDays(random_int(0, 365))->toDateString(),
                    'sms_opt_out' => false,
                    'email_opt_out' => false,
                    'is_athlete' => $isAthlete,
                    'sport' => $isAthlete ? 'Basketball' : null,
                    'must_change_password' => false,
                ]
            );
        }
    }
}
