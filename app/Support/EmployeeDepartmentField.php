<?php

namespace App\Support;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * An employee's department (their workplace), chosen from the `departments`
 * table.
 *
 * One definition shared by staff registration, staff patient management and
 * the employee's first-login verification, so all three accept exactly the
 * same values. Optional in each, as the free-text field it replaces was. Only
 * active departments can be newly assigned; `$currentId` lets an employee keep
 * a department that has since been retired, so an unrelated edit to their
 * profile does not fail on it.
 */
class EmployeeDepartmentField
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(?int $currentId = null): array
    {
        return [
            'department_id' => [
                'nullable',
                'integer',
                // Grouped: an unparenthesised `OR id = current` would let the
                // current department satisfy the check for any submitted id.
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where(
                        fn ($group) => $group->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)),
                    ),
                ),
            ],
        ];
    }
}
