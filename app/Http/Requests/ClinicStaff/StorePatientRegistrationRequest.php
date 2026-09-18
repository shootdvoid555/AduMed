<?php

namespace App\Http\Requests\ClinicStaff;

use App\Models\Employee;
use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePatientRegistrationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
            'student_number' => ['nullable', 'required_if:patient_type,student', 'integer', 'digits:9', 'unique:students,student_number'],
            'employee_number' => ['nullable', 'required_if:patient_type,employee', 'integer', 'digits:10', 'unique:employees,employee_number'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'middle_initial' => ['nullable', 'string', 'max:1'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'birthdate' => ['required', 'date', 'before:today'],
            'email' => ['required', 'email', 'max:255', function ($attribute, $value, $fail) {
                if (Student::where('email', $value)->exists() || Employee::where('email', $value)->exists()) {
                    $fail('A patient with this email is already registered.');
                }
            }],
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
            // A student's affiliation is college > department > program;
            // an employee has a department (their workplace) and no program.
            'college' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'program' => ['nullable', 'string', 'max:255'],

            // Independent: a student athlete may also be a student assistant.
            // The detail each flag unlocks is required only while it is set,
            // which matches the form dimming the field until it is ticked.
            'is_athlete' => ['boolean'],
            'sport' => ['nullable', 'required_if:is_athlete,true', 'string', 'max:255'],
            'is_student_assistant' => ['boolean'],
            'student_assistant_department' => ['nullable', 'required_if:is_student_assistant,true', 'string', 'max:255'],
        ];
    }
}
