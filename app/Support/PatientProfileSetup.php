<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * The first-login step for a patient the clinic registered on their behalf.
 *
 * Staff-entered details cannot be assumed accurate, and walk-in registration
 * may have skipped some entirely, so a patient's first login is both account
 * activation (new password) and verification (review + correct). Both entry
 * points — the signed activation link and the required-password-change gate —
 * share these rules and this write so they cannot drift apart.
 */
class PatientProfileSetup
{
    /**
     * The first-login form: the editable profile plus the new password and the
     * patient's confirmation that the details are correct.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(Student|Employee $patient): array
    {
        return [
            ...self::profileRules($patient),
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'verified' => ['accepted'],
            'privacy_consent' => ['accepted'],
        ];
    }

    /**
     * Rules for the patient's editable profile alone. Also used by staff-side
     * patient management so both edit paths validate a patient identically.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function profileRules(Student|Employee $patient): array
    {
        return [
            ...($patient instanceof Student ? StudentRoleFields::rules($patient->student_assistant_department) : EmployeeDepartmentField::rules($patient->department_id)),
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'middle_initial' => ['nullable', 'string', 'max:1'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'birthdate' => ['required', 'date', 'before:today'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                // An email belongs to one patient across both rosters. email
                // is encrypted at rest, so uniqueness has to check email_hash
                // instead of a direct column match (Rule::unique can't do
                // that against an encrypted column — ciphertext never equals
                // ciphertext for the same plaintext).
                function ($attribute, $value, $fail) use ($patient) {
                    $hash = EmailHash::hash($value);

                    $takenByStudent = Student::where('email_hash', $hash)
                        ->when($patient instanceof Student, fn ($q) => $q->whereKeyNot($patient->getKey()))
                        ->exists();

                    $takenByEmployee = Employee::where('email_hash', $hash)
                        ->when($patient instanceof Employee, fn ($q) => $q->whereKeyNot($patient->getKey()))
                        ->exists();

                    if ($takenByStudent || $takenByEmployee) {
                        $fail('This email is already registered to another patient.');
                    }
                },
            ],
        ];
    }

    /**
     * Store the verified details and the patient's own password, ending the
     * first-login requirement. Recording privacy policy consent happens in
     * the same transaction, so a failure on either side rolls back both.
     *
     * @param  array<string, mixed>  $validated  Output of validating rules().
     */
    public static function complete(Student|Employee $patient, array $validated, ?string $ip = null): void
    {
        DB::transaction(function () use ($patient, $validated, $ip) {
            $patient->update([
                ...($patient instanceof Student
                    ? StudentRoleFields::attributes($validated)
                    : ['department_id' => $validated['department_id'] ?? null]),
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'middle_initial' => $validated['middle_initial'] ?? null,
                'suffix' => $validated['suffix'] ?? null,
                'birthdate' => $validated['birthdate'],
                'email' => Str::lower($validated['email']),
                'password' => Hash::make($validated['password']),
                'must_change_password' => false,
                'password_change_required' => false,
            ]);

            PrivacyPolicy::record($patient, $ip);
        });
    }

    /**
     * Reads an encrypted field (email), guarding against ciphertext that
     * no longer decrypts (legacy pre-encryption data, a key rotation, or
     * corruption) so one bad row can't 500 an entire listing page. Returns
     * null — never a fabricated value — and logs only the model type, key,
     * and field name, never the plaintext or ciphertext.
     */
    public static function safeField(Student|Employee $patient, string $field): ?string
    {
        try {
            return $patient->{$field};
        } catch (DecryptException) {
            Log::warning('Patient profile: encrypted field failed to decrypt.', [
                'patient_type' => $patient instanceof Student ? 'student' : 'employee',
                'patient_id' => $patient->getKey(),
                'field' => $field,
            ]);

            return null;
        }
    }

    /**
     * What the form shows: current values for review, plus the fields the
     * clinic owns that the patient can see but not change here.
     *
     * @return array<string, mixed>
     */
    public static function props(Student|Employee $patient): array
    {
        return [
            'patientName' => $patient->name,
            'idLabel' => $patient instanceof Student ? 'Student number' : 'Employee number',
            'idNumber' => (string) $patient->getKey(),
            'isStudent' => $patient instanceof Student,
            // Active departments to assign, plus the one the employee already
            // holds if it has since been retired, so it still shows selected.
            // A student gets the same list for their assigned office, if a
            // student assistant.
            'departments' => $patient instanceof Employee
                ? Department::query()
                    ->where('is_active', true)
                    ->orWhere('id', $patient->department_id)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : Department::active()->orderBy('name')->get(['id', 'name']),
            'profile' => [
                ...($patient instanceof Student ? [
                    'is_athlete' => (bool) $patient->is_athlete,
                    'sport' => $patient->sport,
                    'is_student_assistant' => (bool) $patient->is_student_assistant,
                    'student_assistant_department' => $patient->student_assistant_department,
                ] : [
                    'department_id' => $patient->department_id,
                ]),
                'first_name' => $patient->first_name,
                'last_name' => $patient->last_name,
                'middle_initial' => $patient->middle_initial,
                'suffix' => $patient->suffix,
                'birthdate' => $patient->birthdate?->toDateString(),
                'email' => self::safeField($patient, 'email'),
            ],
        ];
    }
}
