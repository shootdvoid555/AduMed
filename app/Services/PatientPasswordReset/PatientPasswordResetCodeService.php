<?php

namespace App\Services\PatientPasswordReset;

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Support\EmailHash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PatientPasswordResetCodeService
{
    public function generateCode(): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, 35)];
        }

        return $code;
    }

    public function issue(Student|Employee $patient): void
    {
        $patientType = $patient instanceof Student ? 'student' : 'employee';
        $patientNumber = $patient->getKey();

        // Delete any prior unused codes for this patient
        DB::table('patient_password_reset_codes')
            ->where('patient_type', $patientType)
            ->where('patient_number', $patientNumber)
            ->whereNull('used_at')
            ->delete();

        $code = $this->generateCode();

        DB::table('patient_password_reset_codes')->insert([
            'patient_type' => $patientType,
            'patient_number' => $patientNumber,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Send the plaintext code via email
        $patient->notify(new PatientPasswordResetCodeNotification($code));
    }

    public function verify(Student|Employee $patient, string $code): bool
    {
        $patientType = $patient instanceof Student ? 'student' : 'employee';
        $patientNumber = $patient->getKey();

        $record = DB::table('patient_password_reset_codes')
            ->where('patient_type', $patientType)
            ->where('patient_number', $patientNumber)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $record) {
            return false;
        }

        // Increment attempts
        $newAttempts = $record->attempts + 1;
        DB::table('patient_password_reset_codes')
            ->where('id', $record->id)
            ->update(['attempts' => $newAttempts]);

        // Too many attempts
        if ($newAttempts > 5) {
            return false;
        }

        // Check the code
        if (! Hash::check($code, $record->code_hash)) {
            return false;
        }

        // Mark as used
        DB::table('patient_password_reset_codes')
            ->where('id', $record->id)
            ->update(['used_at' => now()]);

        return true;
    }

    public function findPatientByEmail(string $email): Student|Employee|null
    {
        $hash = EmailHash::hash($email);

        $student = Student::where('email_hash', $hash)->first();

        if ($student) {
            return $student;
        }

        return Employee::where('email_hash', $hash)->first();
    }
}
