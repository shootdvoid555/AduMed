<?php

namespace Database\Seeders;

use App\Models\ClinicStaff;
use App\Models\User;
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
                'name' => 'System Administrator',
                'email' => 'admin@clinic.com',
                'position' => 'Administrator',
                'employee_id' => 'ADM001',
            ],
            [
                'name' => 'Sarah Johnson',
                'email' => 'nurse@clinic.com',
                'position' => 'Nurse',
                'employee_id' => 'NUR001',
            ],
            [
                'name' => 'Dr. Michael Chen',
                'email' => 'doctor@clinic.com',
                'position' => 'Doctor',
                'employee_id' => 'DOC001',
            ],
            [
                'name' => 'Dr. Emily Rodriguez',
                'email' => 'dentist@clinic.com',
                'position' => 'Dentist',
                'employee_id' => 'DEN001',
            ],
            [
                'name' => 'Dr. Robert Williams',
                'email' => 'director@clinic.com',
                'position' => 'Director',
                'employee_id' => 'DIR001',
            ],
            [
                'name' => 'Dr. Lisa Thompson',
                'email' => 'psychiatrist@clinic.com',
                'position' => 'Psychiatrist',
                'employee_id' => 'PSY001',
            ],
        ];

        foreach ($staffPositions as $staff) {
            $position = $staff['position'];
            $employeeId = $staff['employee_id'];
            unset($staff['position'], $staff['employee_id']);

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
                    'is_active' => true,
                ]
            );
        }
    }
}
