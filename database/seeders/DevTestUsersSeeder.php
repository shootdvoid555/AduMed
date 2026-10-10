<?php

namespace Database\Seeders;

use App\Models\ClinicStaff;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DevTestUsersSeeder extends Seeder
{
    /**
     * Wipe all accounts and their dependent data, then create exactly one
     * clinic-staff account and one student account for dev/test use.
     *
     * Truncates real patient/clinical tables, so it must never run against
     * production — refuse outright rather than relying on callers to be careful.
     */
    public function run(): void
    {
        abort_if(
            App::environment('production'),
            500,
            'DevTestUsersSeeder cannot run in the production environment — it truncates all patient and clinical data.'
        );

        DB::statement('TRUNCATE TABLE
            notifications,
            dispensing_records,
            student_appointments,
            patient_medical_infos,
            dental_records,
            clinic_availabilities,
            clinic_staff,
            students,
            employees,
            users
        RESTART IDENTITY CASCADE');

        $staffUser = User::create([
            'name' => 'Dev Admin',
            'email' => 'admin@clinic.test',
            'password' => Hash::make('password'),
        ]);

        ClinicStaff::create([
            'user_id' => $staffUser->id,
            'employee_id' => 'DEV001',
            'role' => Role::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $student = Student::create([
            'student_number' => 202600001,
            'first_name' => 'Dev',
            'last_name' => 'Student',
            'password' => Hash::make('student-password'),
            'college_id' => College::where('name', 'College of Nursing')->value('id'),
            'department' => 'Internal Medicine',
            'program' => 'Doctor of Medicine',
            'is_enrolled' => true,
        ]);

        // Mirrors what clinic-staff registration now creates, so this test
        // account is also findable in Clinical Triage, not just able to log in.
        PatientMedicalInfo::create([
            'student_number' => $student->student_number,
            'college' => $student->college?->name,
            'department' => $student->department,
            'program' => $student->program,
        ]);

        $employee = Employee::create([
            'employee_number' => 2026000001,
            'first_name' => 'Dev',
            'last_name' => 'Employee',
            'password' => Hash::make('password'),
            'department_id' => Department::where('name', 'Registrar’s Office')->value('id'),
        ]);

        PatientMedicalInfo::create([
            'employee_number' => $employee->employee_number,
            'department' => $employee->department?->name,
        ]);

        $this->command?->info('Dev test users created:');
        $this->command?->info('  Clinic staff: admin@clinic.test / password');
        $this->command?->info('  Student:      202600001 / student-password');
        $this->command?->info('  Employee:     2026000001 / password');
    }
}
