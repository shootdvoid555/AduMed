<?php

namespace App\Support;

use App\Models\Program;
use App\Models\Student;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A student's program, chosen from the `programs` table and tied to the
 * student's college.
 *
 * Shared by staff registration and patient management so both accept the same
 * values. Optional, as the free-text field it replaces was. A program must
 * belong to the submitted college, so an invalid combination can never be
 * saved; only active programs can be newly assigned, while `$currentId` lets a
 * student keep one that has since been retired.
 */
class ProgramField
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(?int $currentId = null): array
    {
        return [
            'program_id' => [
                'nullable',
                'integer',
                Rule::exists('programs', 'id')->where(
                    fn ($query) => $query->where(
                        fn ($group) => $group->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)),
                    ),
                ),
            ],
            // Only honoured to keep a legacy value that matches no program;
            // see attributes().
            'program' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Rejects a program that belongs to a different college than the one
     * submitted. Call after validation with the validated data.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function assertMatchesCollege(array $validated): void
    {
        $programId = $validated['program_id'] ?? null;

        if ($programId === null || $programId === '') {
            return;
        }

        $collegeId = $validated['college_id'] ?? null;
        $program = Program::find($programId);

        if ($collegeId === null || $collegeId === '' || ! $program || (int) $program->college_id !== (int) $collegeId) {
            throw ValidationException::withMessages([
                'program_id' => 'The selected program does not belong to the selected college.',
            ]);
        }
    }

    /**
     * Column values to store: the program reference plus the program name as
     * the display copy. With no program selected, an unchanged legacy text
     * value on the student (one that matched no program) is kept rather than
     * erased by an unrelated edit; anything else clears the program.
     *
     * @param  array<string, mixed>  $validated
     * @return array{program_id: int|null, program: string|null}
     */
    public static function attributes(array $validated, ?Student $current = null): array
    {
        $programId = $validated['program_id'] ?? null;

        if ($programId !== null && $programId !== '') {
            return [
                'program_id' => (int) $programId,
                'program' => Program::whereKey($programId)->value('name'),
            ];
        }

        $keepsLegacy = $current !== null
            && $current->program_id === null
            && filled($current->program)
            && ($validated['program'] ?? null) === $current->program
            && ($validated['college_id'] ?? null) == $current->college_id;

        return [
            'program_id' => null,
            'program' => $keepsLegacy ? $current->program : null,
        ];
    }
}
