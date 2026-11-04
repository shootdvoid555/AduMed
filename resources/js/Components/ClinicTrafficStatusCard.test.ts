import ClinicTrafficStatusCard, {
    type TrafficStatus,
} from '@/Components/ClinicTrafficStatusCard.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

vi.stubGlobal('route', (name: string) => `/${name}`);

const status: TrafficStatus = {
    clinicId: 1,
    branchName: 'ST Clinic',
    status: 'moderate',
    label: 'Moderate Traffic',
    updatedAt: null,
    canManage: true,
};

const mountCard = (props: Record<string, unknown>) =>
    mount(ClinicTrafficStatusCard, { props: props as never });

describe('ClinicTrafficStatusCard', () => {
    it('uses the same card size as the key-figure cards, with a Live chip', () => {
        const w = mountCard({ trafficStatus: status });
        const card = w.get('article');
        expect(card.classes()).toContain('min-h-[140px]');
        expect(card.classes()).toContain('rounded-[10px]');
        expect(card.classes()).toContain('bg-amber-50');
        expect(w.text()).toContain('Live');
        expect(w.text()).toContain('Moderate Traffic');
        expect(w.text()).toContain('ST Clinic');
        expect(w.text()).toContain('No reports yet');
    });

    it('shows Change status with a 44px target when staff can manage', () => {
        const w = mountCard({ trafficStatus: status });
        const button = w.get('button[aria-label="Change traffic status"]');
        expect(button.classes()).toContain('min-h-[44px]');
        expect(w.find('button[aria-label="View another clinic branch"]').exists()).toBe(false);
    });

    it('shows View branch instead when staff can only switch branches', () => {
        const w = mountCard({
            trafficStatus: { ...status, canManage: false },
            canToggleBranch: true,
            availableBranches: ['ST Clinic', 'Main Clinic'],
        });
        expect(w.find('button[aria-label="Change traffic status"]').exists()).toBe(false);
        expect(
            w.get('button[aria-label="View another clinic branch"]').classes(),
        ).toContain('min-h-[44px]');
    });

    it('keeps the no-status fallback card at the same size', () => {
        const w = mountCard({ trafficStatus: null });
        expect(w.get('article').classes()).toContain('min-h-[140px]');
        expect(w.text()).toContain(
            'No clinic-specific traffic status applies to this account.',
        );
    });
});
