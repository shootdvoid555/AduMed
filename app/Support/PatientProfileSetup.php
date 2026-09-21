<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'verified' => ['accepted'],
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
            ...($patient instanceof Student ? StudentRoleFields::rules() : EmployeeDepartmentField::rules($patient->department_id)),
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
                // An email belongs to one patient across both rosters. Patient
                // primary keys are student_number / employee_number, not id.
                Rule::unique('students', 'email')->when(
                    $patient instanceof Student,
                    fn ($rule) => $rule->ignore($patient->getKey(), $patient->getKeyName()),
                ),
                Rule::unique('employees', 'email')->when(
                    $patient instanceof Employee,
                    fn ($rule) => $rule->ignore($patient->getKey(), $patient->getKeyName()),
                ),
            ],
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
        ];
    }

    /**
     * Store the verified details and the patient's own password, ending the
     * first-login requirement.
     *
     * @param  array<string, mixed>  $validated  Output of validating rules().
     */
    public static function complete(Student|Employee $patient, array $validated): void
    {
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
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);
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
            'departments' => $patient instanceof Employee
                ? Department::query()
                    ->where('is_active', true)
                    ->orWhere('id', $patient->department_id)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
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
                'email' => $patient->email,
                'phone' => $patient->phone,
            ],
        ];
    }
}
