<?php

namespace App\Http\Requests\ClinicStaff;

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
            'student_number' => ['required_if:patient_type,student', 'integer', 'digits:9', 'unique:students,student_number'],
            'employee_number' => ['required_if:patient_type,employee', 'integer', 'digits:10', 'unique:employees,employee_number'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'middle_initial' => ['nullable', 'string', 'max:1'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
            // A student's affiliation is college > department > program;
            // an employee has a department (their workplace) and no program.
            'college' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'program' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:255'],
        ];
    }
}
