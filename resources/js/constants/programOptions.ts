import type { MultiOption } from '@/Components/Analytics/FilterMultiSelect.vue';

export interface Program {
    id: number;
    college_id: number;
    name: string;
}

/** Sentinel for a stored program text that matches no official program. */
export const LEGACY_PROGRAM = '__legacy__';

/** The programs that belong to a college (none until a college is chosen). */
export function programsForCollege(
    programs: Program[],
    collegeId: number | '' | null | undefined,
): Program[] {
    if (collegeId === '' || collegeId === null || collegeId === undefined) {
        return [];
    }
    return programs.filter((p) => p.college_id === collegeId);
}

/**
 * Dropdown options for the program picker. A stored value that is not an
 * official program (older free-text entries) is kept as an extra option so
 * editing a student never blanks it.
 */
export function programOptions(
    programs: Program[],
    collegeId: number | '' | null | undefined,
    legacy?: string | null,
): MultiOption[] {
    const options: MultiOption[] = [
        { value: '', label: 'No program' },
        ...programsForCollege(programs, collegeId).map((p) => ({
            value: p.id,
            label: p.name,
        })),
    ];
    const text = (legacy ?? '').trim();
    if (text) {
        options.splice(1, 0, {
            value: LEGACY_PROGRAM,
            label: text,
            group: 'Existing value',
            description: 'Not in the official program list',
        });
    }
    return options;
}

/**
 * The program id to keep when the college changes: the current one only if it
 * belongs to the newly selected college, otherwise cleared.
 */
export function programAfterCollegeChange(
    programs: Program[],
    collegeId: number | '' | null | undefined,
    programId: number | '',
): number | '' {
    if (programId === '') return '';
    return programsForCollege(programs, collegeId).some((p) => p.id === programId)
        ? programId
        : '';
}
