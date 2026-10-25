<?php

namespace App\Http\Requests\Patient;

use App\Models\Employee;
use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use App\Support\EmailHash;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

class UpdatePatientContactRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $patient = $this->user('student') ?? $this->user('employee');
        $guard = $patient instanceof Student ? 'student' : 'employee';

        // The email is where password-reset codes go, so changing it needs
        // the current password: a stolen session alone must not be enough to
        // redirect recovery to an attacker's inbox. Phone-only edits don't.
        $emailChanging = EmailHash::hash((string) $this->input('email')) !== $patient->email_hash;
        $passwordConfirmed = $emailChanging
            && is_string($this->input('current_password'))
            && Hash::check($this->input('current_password'), $patient->getAuthPassword());

        return [
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                // An email belongs to one patient across both rosters — check
                // both tables, not just the authenticated patient's own one
                // (a prior version of this rule only checked the patient's
                // own table, which let a student adopt an email already used
                // by an employee, or vice versa, without a validation error).
                function ($attribute, $value, $fail) use ($patient, $emailChanging, $passwordConfirmed) {
                    // Until the password checks out, don't answer whether
                    // another patient holds this address — that would let a
                    // stolen session probe which emails are registered.
                    if ($emailChanging && ! $passwordConfirmed) {
                        return;
                    }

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
            // Both required: email and SMS are the only channels the clinic
            // has, and registration has required both since patients started
            // being notified about appointment decisions.
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
            'current_password' => $emailChanging
                ? ['required', 'string', 'current_password:'.$guard]
                : ['exclude'],
        ];
    }
}
