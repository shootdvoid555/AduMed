<?php

namespace App\Services\PatientPasswordReset;

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Support\EmailHash;
use App\Support\MailDeliveryFailure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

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

    /**
     * Minimum gap between codes for one patient, across every route that
     * issues them (forgot password, its resend, and the in-portal pair).
     * Issuing replaces the previous code and its attempt count, so without
     * this each request would both send an email and reset the guess limit.
     */
    public const COOLDOWN_SECONDS = 60;

    /** Guesses allowed against one code before it stops verifying. */
    public const MAX_ATTEMPTS = 5;

    /**
     * Send the patient a fresh code. Returns false, sending nothing and
     * leaving the current code and its attempt count untouched, when one was
     * issued within the cooldown.
     *
     * @throws ResetCodeDeliveryFailed when the email could not be sent
     */
    public function issue(Student|Employee $patient): bool
    {
        $patientType = $patient instanceof Student ? 'student' : 'employee';
        $patientNumber = $patient->getKey();

        $issuedRecently = DB::table('patient_password_reset_codes')
            ->where('patient_type', $patientType)
            ->where('patient_number', $patientNumber)
            ->whereNull('used_at')
            ->where('created_at', '>', now()->subSeconds(self::COOLDOWN_SECONDS))
            ->exists();

        if ($issuedRecently) {
            return false;
        }

        // Delete any prior unused codes for this patient
        DB::table('patient_password_reset_codes')
            ->where('patient_type', $patientType)
            ->where('patient_number', $patientNumber)
            ->whereNull('used_at')
            ->delete();

        $code = $this->generateCode();

        $codeId = DB::table('patient_password_reset_codes')->insertGetId([
            'patient_type' => $patientType,
            'patient_number' => $patientNumber,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Send the plaintext code by email, during this request — a direct
        // call to the mail provider, never a queued job.
        try {
            $patient->notifyNow(new PatientPasswordResetCodeNotification($code));
        } catch (Throwable $e) {
            // The patient never got this code: retire it, which also lifts
            // the cooldown so they can ask again straight away.
            DB::table('patient_password_reset_codes')->where('id', $codeId)->update(['used_at' => now()]);
            MailDeliveryFailure::log('password-reset-code', $patient, $e);

            throw new ResetCodeDeliveryFailed('Reset code email could not be sent.', previous: $e);
        }

        return true;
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

        // Claim one attempt atomically: the guard and the increment are a
        // single UPDATE, so concurrent guesses can't each read the same count
        // and slip past the limit. No row updated means the code is spent.
        $claimed = DB::table('patient_password_reset_codes')
            ->where('id', $record->id)
            ->whereNull('used_at')
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');

        if ($claimed === 0) {
            return false;
        }

        if (! Hash::check($code, $record->code_hash)) {
            return false;
        }

        // Mark as used, conditionally, so two concurrent correct guesses
        // can't both redeem the same code.
        $redeemed = DB::table('patient_password_reset_codes')
            ->where('id', $record->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        if ($redeemed === 0) {
            return false;
        }

        return true;
    }

    /**
     * The patient logged-out recovery may act on for this email, or null.
     *
     * A pending account (must_change_password still set) counts as no match:
     * it is activated only through the signed link in
     * PatientAccountCreatedNotification, never by a password reset. Callers
     * already answer a miss generically, so this reveals nothing about the
     * account's state.
     */
    public function findPatientByEmail(string $email): Student|Employee|null
    {
        $hash = EmailHash::hash($email);

        $patient = Student::where('email_hash', $hash)->first()
            ?? Employee::where('email_hash', $hash)->first();

        return $patient?->must_change_password ? null : $patient;
    }
}
