<?php

namespace App\Http\Requests\Patient;

use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientContactRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $patient = $this->user('student') ?? $this->user('employee');
        $table = $patient instanceof Student ? 'students' : 'employees';

        return [
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                // Patient primary keys are student_number / employee_number,
                // not id, so ignore() needs the key name spelled out.
                Rule::unique($table)->ignore($patient->getKey(), $patient->getKeyName()),
            ],
            // Both required: email and SMS are the only channels the clinic
            // has, and registration has required both since patients started
            // being notified about appointment decisions.
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
        ];
    }
}
