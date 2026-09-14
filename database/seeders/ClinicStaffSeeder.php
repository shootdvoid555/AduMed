<?php

namespace Database\Seeders;

use App\Models\ClinicStaff;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ClinicStaffSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $staffPositions = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@clinic.com',
                'position' => 'Administrator',
                'employee_id' => 'SUP001',
                'role' => Role::SUPER_ADMIN,
            ],
            [
                'name' => 'Dr. Robert Williams',
                'email' => 'director@clinic.com',
                'position' => 'Director',
                'employee_id' => 'DIR001',
                'role' => Role::DIRECTOR,
            ],
            [
                'name' => 'Sarah Johnson',
                'email' => 'nurse@clinic.com',
                'position' => 'Nurse',
                'employee_id' => 'NUR001',
                'role' => Role::NURSE,
            ],
            [
                'name' => 'Dr. Michael Chen',
                'email' => 'physician@clinic.com',
                'position' => 'Physician',
                'employee_id' => 'PHY001',
                'role' => Role::PHYSICIAN,
            ],
            [
                'name' => 'Dr. Emily Rodriguez',
                'email' => 'dentist@clinic.com',
                'position' => 'Dentist',
                'employee_id' => 'DEN001',
                'role' => Role::DENTIST,
            ],
        ];

        foreach ($staffPositions as $staff) {
            $position = $staff['position'];
            $employeeId = $staff['employee_id'];
            $role = $staff['role'];
            unset($staff['position'], $staff['employee_id'], $staff['role']);

            // Create or update the user account
            $user = User::updateOrCreate(
                ['email' => $staff['email']],
                [
                    'name' => $staff['name'],
                    'password' => Hash::make('password'),
                ]
            );

            // Create or update the clinic staff record
            ClinicStaff::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'employee_id' => $employeeId,
                    'position' => $position,
                    'role' => $role,
                    'is_active' => true,
                ]
            );
        }
    }
}
