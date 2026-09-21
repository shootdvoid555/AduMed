<?php

namespace App\Support;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A student's college, chosen from the `colleges` table.
 *
 * One definition shared by staff registration and patient management so both
 * accept exactly the same values. Optional, as the free-text field it replaces
 * was. Only active colleges can be newly assigned; `$currentId` lets a student
 * keep a college that has since been retired, so an unrelated edit to their
 * profile does not fail on it.
 */
class CollegeField
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(?int $currentId = null): array
    {
        return [
            'college_id' => [
                'nullable',
                'integer',
                // Grouped: an unparenthesised `OR id = current` would let the
                // current college satisfy the check for any submitted id.
                Rule::exists('colleges', 'id')->where(
                    fn ($query) => $query->where(
                        fn ($group) => $group->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)),
                    ),
                ),
            ],
        ];
    }
}
