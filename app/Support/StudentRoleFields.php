<?php

namespace App\Support;

use App\Models\Department;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The student-only athlete / student-assistant fields.
 *
 * One definition shared by staff registration and the patient's first-login
 * verification, so the rules and the "detail only counts while its flag is set"
 * behaviour cannot diverge between the two.
 */
class StudentRoleFields
{
    /**
     * Independent: a student athlete may also be a student assistant.
     * The detail each flag unlocks is required only while it is set,
     * which matches the form dimming the field until it is ticked.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(?string $currentOffice = null): array
    {
        return [
            'is_athlete' => ['boolean'],
            'sport' => ['nullable', 'required_if:is_athlete,true', 'string', 'max:255'],
            'is_student_assistant' => ['boolean'],
            'student_assistant_department' => [
                'nullable',
                'required_if:is_student_assistant,true',
                'string',
                'max:255',
                // The assigned office comes from the office masterlist. A value
                // already stored (legacy text matching no office) stays valid, so
                // an unrelated edit does not fail on it.
                fn ($attribute, $value, $fail) => blank($value)
                    || $value === $currentOffice
                    || Department::active()->where('name', $value)->exists()
                    || $fail('The assigned office must be one of the listed offices.'),
            ],
        ];
    }

    /**
     * Column values to store. The detail only means anything while its flag is
     * set, so a sport left over from an unticked box is not carried through.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributes(array $validated): array
    {
        $isAthlete = (bool) ($validated['is_athlete'] ?? false);
        $isStudentAssistant = (bool) ($validated['is_student_assistant'] ?? false);

        return [
            'is_athlete' => $isAthlete,
            'sport' => $isAthlete ? ($validated['sport'] ?? null) : null,
            'is_student_assistant' => $isStudentAssistant,
            'student_assistant_department' => $isStudentAssistant
                ? ($validated['student_assistant_department'] ?? null)
                : null,
        ];
    }
}
