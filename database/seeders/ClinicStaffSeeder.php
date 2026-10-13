<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\User;
use App\Support\EmailHash;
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
        $staffMembers = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@clinic.com',
                'employee_id' => 'SUP001',
                'role' => Role::SUPER_ADMIN,
                'clinic_branch' => null,
            ],
            [
                'name' => 'Dr. Robert Williams',
                'email' => 'director@clinic.com',
                'employee_id' => 'DIR001',
                'role' => Role::DIRECTOR,
                'clinic_branch' => null,
            ],
            [
                'name' => 'Sarah Johnson',
                'email' => 'nurse@clinic.com',
                'employee_id' => 'NUR001',
                'role' => Role::NURSE,
                'clinic_branch' => 'ST',
            ],
            [
                'name' => 'Dr. Michael Chen',
                'email' => 'physician@clinic.com',
                'employee_id' => 'PHY001',
                'role' => Role::PHYSICIAN,
                'clinic_branch' => 'SV',
            ],
            [
                'name' => 'Dr. Emily Rodriguez',
                'email' => 'dentist@clinic.com',
                'employee_id' => 'DEN001',
                'role' => Role::DENTIST,
                'clinic_branch' => 'CS',
            ],
        ];

        foreach ($staffMembers as $staff) {
            $employeeId = $staff['employee_id'];
            $role = $staff['role'];
            $clinicBranch = $staff['clinic_branch'];
            unset($staff['employee_id'], $staff['role'], $staff['clinic_branch']);

            // Create or update the user account. Matched on email_hash, not
            // email: email is encrypted at rest (non-deterministic
            // ciphertext per write), so matching on the raw column would
            // never find the existing row on a reseed, creating a duplicate
            // user every run and eventually crashing on the email_hash
            // unique constraint.
            $user = User::updateOrCreate(
                ['email_hash' => EmailHash::hash($staff['email'])],
                [
                    'name' => $staff['name'],
                    'email' => $staff['email'],
                    'password' => Hash::make('password'),
                ]
            );

            // Resolve clinic_id from branch code
            $clinicId = null;
            if ($clinicBranch) {
                $clinic = Clinic::where('name', 'like', "%$clinicBranch%")->first();
                $clinicId = $clinic?->id ?? Clinic::first()?->id;
            }

            // Create or update the clinic staff record
            ClinicStaff::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'employee_id' => $employeeId,
                    'role' => $role,
                    'clinic_id' => $clinicId,
                    'clinic_branch' => $clinicBranch,
                    'is_active' => true,
                ]
            );
        }
    }
}
