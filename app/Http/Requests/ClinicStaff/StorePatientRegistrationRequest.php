<?php

namespace App\Http\Requests\ClinicStaff;

use App\Models\Employee;
use App\Models\Student;
use App\Support\CollegeField;
use App\Support\EmailHash;
use App\Support\EmployeeDepartmentField;
use App\Support\ProgramField;
use App\Support\StudentRoleFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePatientRegistrationRequest extends FormRequest
{
    // Numbers are stored as integer keys, so a leading zero would be silently
    // dropped; reject it rather than alter the identifier.
    public const STUDENT_NUMBER_RULE = 'regex:/^[1-9]\d{8}$/';

    public const EMPLOYEE_NUMBER_RULE = 'regex:/^[1-9]\d{9}$/';

    public const NUMBER_MESSAGES = [
        'student_number.regex' => 'Student number must be exactly 9 digits.',
        'employee_number.regex' => 'Employee number must be exactly 10 digits.',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::NUMBER_MESSAGES;
    }

    /**
     * A program must belong to the submitted college.
     */
    protected function passedValidation(): void
    {
        if ($this->input('patient_type') === 'student') {
            ProgramField::assertMatchesCollege($this->validated());
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'patient_type' => ['required', 'string', 'in:student,employee'],
            // The form posts both number fields whichever type is selected, so
            // the unused one arrives as null. Without `nullable` the integer and
            // digits rules still run against that null and fail — on a field the
            // other branch of the form is not even rendering, so the error has
            // nowhere to show and registration looks like it silently did nothing.
            'student_number' => ['nullable', 'required_if:patient_type,student', self::STUDENT_NUMBER_RULE, 'unique:students,student_number'],
            'employee_number' => ['nullable', 'required_if:patient_type,employee', self::EMPLOYEE_NUMBER_RULE, 'unique:employees,employee_number'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'middle_initial' => ['nullable', 'string', 'max:1'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'birthdate' => ['required', 'date', 'before:today'],
            'email' => ['required', 'email', 'max:255', function ($attribute, $value, $fail) {
                $hash = EmailHash::hash($value);

                if (Student::where('email_hash', $hash)->exists() || Employee::where('email_hash', $hash)->exists()) {
                    $fail('A patient with this email is already registered.');
                }
            }],
            // A student's affiliation is college > department > program, the
            // department being free text; an employee has a department (their
            // workplace, a controlled list) and no program.
            ...CollegeField::rules(),
            'department' => ['nullable', 'string', 'max:255'],
            ...EmployeeDepartmentField::rules(),
            ...ProgramField::rules(),

            ...StudentRoleFields::rules(),
        ];
    }
}
