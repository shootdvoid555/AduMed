<?php

namespace App\Support;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An employee's department (their workplace).
 *
 * One definition shared by staff registration and the employee's first-login
 * verification. It is optional in both: registration has never required it.
 */
class EmployeeDepartmentField
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(): array
    {
        return ['department' => ['nullable', 'string', 'max:255']];
    }
}
