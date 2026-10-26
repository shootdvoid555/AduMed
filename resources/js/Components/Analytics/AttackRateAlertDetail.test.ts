import AttackRateAlertDetail from '@/Components/Analytics/AttackRateAlertDetail.vue';
import type { AffiliationCase } from '@/Components/CasesByAffiliationCard.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

const unit = (over: Partial<AffiliationCase>): AffiliationCase => ({
    unit_key: 1,
    college_id: 1,
    department_id: null,
    unit_name: 'College of Nursing',
    patient_type: 'student',
    unit_type: 'college',
    cases: 5,
    population: 50,
    attack_rate: 10.0,
    has_masterlist_population: true,
    ...over,
});

function mountDetail(items: AffiliationCase[]) {
    return mount(AttackRateAlertDetail, {
        props: {
            casesByAffiliation: items,
            rangeLabel: 'the last 7 days',
            thresholdPercent: 5,
        },
    });
}

describe('AttackRateAlertDetail (Phase 5 masterlist exclusion)', () => {
    it('shows "No masterlist" instead of a rate for a unit still on the registered-accounts fallback', () => {
        const wrapper = mountDetail([
            unit({
                unit_name: 'College of Pharmacy',
                has_masterlist_population: false,
                attack_rate: 100.0,
            }),
        ]);

        expect(wrapper.text()).toContain('No masterlist');
        expect(wrapper.text()).not.toContain('100%');
    });

    it('shows "Too few cases" instead of a rate for a unit below the 3-case floor, even with a masterlist population', () => {
        const wrapper = mountDetail([
            unit({
                cases: 1,
                attack_rate: 100.0,
                has_masterlist_population: true,
            }),
        ]);

        expect(wrapper.text()).toContain('Too few cases');
        expect(wrapper.text()).not.toContain('100%');
    });

    it('ranks masterlist-backed units with enough cases first, by rate, ahead of fallback units', () => {
        const wrapper = mountDetail([
            unit({
                unit_name: 'Fallback Unit',
                has_masterlist_population: false,
                attack_rate: 90,
                cases: 9,
            }),
            unit({
                unit_name: 'Low Rate',
                has_masterlist_population: true,
                attack_rate: 5,
                cases: 5,
            }),
            unit({
                unit_name: 'High Rate',
                has_masterlist_population: true,
                attack_rate: 20,
                cases: 5,
            }),
        ]);

        const names = wrapper.findAll('tbody tr').map((r) => r.text());
        expect(names[0]).toContain('High Rate');
        expect(names[1]).toContain('Low Rate');
        expect(names[2]).toContain('Fallback Unit');
    });

    it('flags a unit whose cases exceed its recorded population as possibly outdated', () => {
        const wrapper = mountDetail([
            unit({ cases: 10, population: 4, attack_rate: 100 }),
        ]);

        expect(wrapper.text()).toContain('Population may be outdated');
    });
});
