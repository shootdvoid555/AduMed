<?php

namespace App\Http\Requests\Patient;

use App\Models\Employee;
use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use App\Support\EmailHash;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientContactRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $patient = $this->user('student') ?? $this->user('employee');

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
            // Both required: email and SMS are the only channels the clinic
            // has, and registration has required both since patients started
            // being notified about appointment decisions.
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
        ];
    }
}
