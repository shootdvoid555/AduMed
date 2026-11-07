import { describe, expect, it } from 'vitest';
import {
    LEGACY_PROGRAM,
    programAfterCollegeChange,
    programOptions,
    programsForCollege,
    type Program,
} from './programOptions';

const programs: Program[] = [
    { id: 1, college_id: 10, name: 'BS Information Technology' },
    { id: 2, college_id: 10, name: 'BS Computer Science' },
    { id: 3, college_id: 20, name: 'BS Nursing' },
];

describe('programOptions', () => {
    it('offers nothing until a college is chosen', () => {
        expect(programsForCollege(programs, '')).toEqual([]);
        expect(programsForCollege(programs, null)).toEqual([]);
    });

    it('lists only the programs of the selected college', () => {
        expect(programsForCollege(programs, 10).map((p) => p.id)).toEqual([1, 2]);
        expect(programsForCollege(programs, 20).map((p) => p.id)).toEqual([3]);
    });

    it('keeps an unmatched stored value selectable', () => {
        const options = programOptions(programs, 10, 'BSIT old');
        expect(options.map((o) => o.value)).toEqual(['', LEGACY_PROGRAM, 1, 2]);
        expect(programOptions(programs, 10).some((o) => o.value === LEGACY_PROGRAM)).toBe(false);
    });

    it('clears the program when it does not belong to the new college', () => {
        expect(programAfterCollegeChange(programs, 10, 1)).toBe(1);
        expect(programAfterCollegeChange(programs, 20, 1)).toBe('');
        expect(programAfterCollegeChange(programs, '', 1)).toBe('');
        expect(programAfterCollegeChange(programs, 10, '')).toBe('');
    });
});
