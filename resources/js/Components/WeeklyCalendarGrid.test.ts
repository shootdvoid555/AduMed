import WeeklyCalendarGrid from '@/Components/WeeklyCalendarGrid.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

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
