import PendingRequestsSidebar from '@/Components/PendingRequestsSidebar.vue';
import WeeklyCalendarGrid from '@/Components/WeeklyCalendarGrid.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

const request = (id: number, clinic_branch: string | null) => ({
    id,
    full_name: `Patient ${id}`,
    id_number: String(id),
    scheduled_at: '2026-11-03T09:00:00+08:00',
    appointment_type: 'General',
    clinic_branch,
    status: 'pending',
    rejection_note: null,
});

const actionButtons = (wrapper: ReturnType<typeof mount>, index: number) =>
    wrapper
        .findAll('.mt-4.flex.flex-wrap')
        [index].findAll('button');

// The sidebar can list several branches at once, so each request decides
// on its own whether its actions are live.
describe('PendingRequestsSidebar branch management', () => {
    it('disables actions on a request from a branch the staff member cannot manage', () => {
        const wrapper = mount(PendingRequestsSidebar, {
            props: {
                pendingRequests: [request(1, 'SV Clinic'), request(2, 'ST Clinic')],
                canManage: (branch: string | null) => branch === 'SV Clinic',
            },
        });

        expect(actionButtons(wrapper, 0).every((b) => b.attributes('disabled') === undefined)).toBe(true);
        expect(actionButtons(wrapper, 1).every((b) => b.attributes('disabled') !== undefined)).toBe(true);
        expect(wrapper.text()).toContain("View only: you can't manage this branch's appointments.");
        expect(wrapper.text().match(/View only/g)).toHaveLength(1);
    });

    it('keeps every action live when no restriction is passed', () => {
        const wrapper = mount(PendingRequestsSidebar, {
            props: { pendingRequests: [request(1, 'ST Clinic')] },
        });

        expect(actionButtons(wrapper, 0).every((b) => b.attributes('disabled') === undefined)).toBe(true);
        expect(wrapper.text()).not.toContain('View only');
    });
});

describe('WeeklyCalendarGrid branch management', () => {
    const baseProps = {
        weekDays: [],
        availabilities: {},
        manageMode: false,
        selectedSlots: {},
        canToggleBranch: true,
        availableBranches: ['SV Clinic', 'ST Clinic'],
        selectedBranch: 'ST Clinic',
    };

    const manageButton = (wrapper: ReturnType<typeof mount>) =>
        wrapper.findAll('button').find((b) => b.text() === 'Manage Availability')!;

    it('disables availability management for a view-only branch and says why', () => {
        const wrapper = mount(WeeklyCalendarGrid, {
            props: { ...baseProps, canManage: false },
            global: { stubs: { AppIcon: true } },
        });

        expect(manageButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain("View only: you can't manage this branch's availability.");
    });

    it('allows availability management for a manageable branch', () => {
        const wrapper = mount(WeeklyCalendarGrid, {
            props: { ...baseProps, canManage: true },
            global: { stubs: { AppIcon: true } },
        });

        expect(manageButton(wrapper).attributes('disabled')).toBeUndefined();
        expect(wrapper.text()).not.toContain('View only');
    });
});
