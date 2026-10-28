import {
    privacyConsentStatement,
    privacyPolicyEffectiveDate,
    privacyPolicySections,
    privacyPolicyVersion,
} from '@/data/privacyPolicyContent';
import { describe, expect, it } from 'vitest';

describe('privacyPolicyContent', () => {
    it('has no leftover placeholder text', () => {
        const haystack = JSON.stringify(privacyPolicySections) + privacyPolicyEffectiveDate + privacyConsentStatement;

        expect(haystack).not.toMatch(/\[(DD|Name|dpo email address|address|contact number)\]/);
    });

    it('has a real effective date and version', () => {
        expect(privacyPolicyEffectiveDate).toBe('27 October 2026');
        expect(privacyPolicyVersion).toBe('1.0');
    });

    it('numbers the visible headings sequentially', () => {
        const numbered = privacyPolicySections
            .map((section) => section.heading.match(/^(\d+)\./))
            .filter((match): match is RegExpMatchArray => match !== null)
            .map((match) => Number(match[1]));

        for (let i = 1; i < numbered.length; i++) {
            expect(numbered[i]).toBe(numbered[i - 1] + 1);
        }
    });

    it('describes the Capstone 2 deletion in the retention section', () => {
        const retention = privacyPolicySections.find((section) => section.id === 'data-retention');

        expect(retention).toBeDefined();
        const text = (retention?.paragraphs ?? []).join(' ');
        expect(text).toContain('Capstone 2');
        expect(text).toContain('permanently deleted');
    });

    it('exports a non-empty consent statement', () => {
        expect(privacyConsentStatement.length).toBeGreaterThan(0);
    });
});
