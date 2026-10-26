import SymptomClustersCard, {
    type Cluster,
} from '@/Components/Analytics/SymptomClustersCard.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

const cluster = (over: Partial<Cluster>): Cluster => ({
    status: 'Below threshold',
    symptom: 'Cough',
    symptom_key: 1,
    unit_key: 1,
    unit_type: 'college',
    college_id: null,
    department_id: null,
    unit_name: 'CCIS',
    patient_type: 'student',
    cases: 1,
    threshold: 3,
    attack_rate: null,
    first_detected: '2026-10-01',
    episode_start: null,
    episode_end: null,
    review: null,
    ...over,
});

function mountCard(clusters: Cluster[]) {
    return mount(SymptomClustersCard, {
        props: {
            clusters,
            rangeText: 'the last 7 days',
            sourceText: 'source',
            emptyText: 'No clusters.',
            sortBy: 'status',
        },
    });
}

describe('SymptomClustersCard preview (card no longer grows in place)', () => {
    it('shows every Outbreak cluster plus the highest-case clusters below threshold, capped at 5', () => {
        const clusters = [
            cluster({
                symptom: 'Sym-Low1',
                cases: 1,
                status: 'Below threshold',
            }),
            cluster({
                symptom: 'Sym-High1',
                cases: 9,
                status: 'Below threshold',
            }),
            cluster({
                symptom: 'Sym-Low2',
                cases: 2,
                status: 'Below threshold',
            }),
            cluster({
                symptom: 'Sym-High2',
                cases: 8,
                status: 'Below threshold',
            }),
            cluster({
                symptom: 'Sym-High3',
                cases: 7,
                status: 'Below threshold',
            }),
            cluster({
                symptom: 'Sym-High4',
                cases: 6,
                status: 'Below threshold',
            }),
            cluster({ symptom: 'Sym-Outbreak', cases: 3, status: 'Outbreak' }),
        ];
        const wrapper = mountCard(clusters);
        const rows = wrapper.findAll('tbody > tr');

        // The lone Outbreak row always shows, plus the top 4 below-threshold
        // rows by cases (High1-4), for 5 total — the 2 lowest are cut.
        expect(rows).toHaveLength(5);
        const symptoms = rows.map((r) => r.text());
        expect(symptoms.some((t) => t.includes('Sym-Outbreak'))).toBe(true);
        expect(symptoms.some((t) => t.includes('Sym-High1'))).toBe(true);
        expect(symptoms.some((t) => t.includes('Sym-Low1'))).toBe(false);
        expect(symptoms.some((t) => t.includes('Sym-Low2'))).toBe(false);
    });

    it('offers a "View all clusters" button with the full count instead of expanding in place', () => {
        const clusters = Array.from({ length: 8 }, (_, i) =>
            cluster({ symptom: `S${i}`, cases: i }),
        );
        const wrapper = mountCard(clusters);
        const button = wrapper
            .findAll('button')
            .find((b) => b.text().includes('View all clusters'));

        expect(button).toBeTruthy();
        expect(button?.text()).toContain('8');
        // No inline "show more" toggle exists any more.
        expect(wrapper.text()).not.toContain('Show all clusters');
        expect(wrapper.text()).not.toContain('Show fewer clusters');
    });

    it('does not show the toggle at all with no clusters', () => {
        const wrapper = mountCard([]);
        expect(
            wrapper
                .findAll('button')
                .some((b) => b.text().includes('View all clusters')),
        ).toBe(false);
    });

    it('shows a Warning preview row with its status badge, with no review actions (those live only in the modal)', () => {
        const clusters = [
            cluster({
                symptom: 'Sym-Warn',
                cases: 4,
                status: 'Warning',
                episode_start: '2026-10-20',
            }),
        ];
        const wrapper = mountCard(clusters);

        expect(wrapper.text()).toContain('Warning');
        expect(wrapper.text()).not.toContain('Confirm outbreak');
        expect(wrapper.text()).not.toContain('Dismiss');
    });

    it('exposes openWithStatus for the dashboard status strip to call', () => {
        // Not exercised end-to-end here: calling it flips showModal, which
        // drives Modal.vue's <dialog>.showModal() — real in a browser, but
        // unimplemented in jsdom. The exposed API shape is what this checks.
        const wrapper = mountCard([
            cluster({ status: 'Warning', episode_start: '2026-10-20' }),
        ]);

        expect(typeof wrapper.vm.openWithStatus).toBe('function');
    });
});
