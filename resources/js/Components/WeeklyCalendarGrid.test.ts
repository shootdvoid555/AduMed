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

describe('WeeklyCalendarGrid Save and Cancel bar', () => {
    const props = {
        weekDays: [],
        availabilities: {},
        manageMode: true,
        selectedSlots: {},
        canToggleBranch: false,
        availableBranches: [],
        selectedBranch: 'ST Clinic',
        canManage: true,
    };
    const mountGrid = (extra = {}) =>
        mount(WeeklyCalendarGrid, {
            props: { ...props, ...extra },
            global: { stubs: { AppIcon: true } },
        });
    const button = (wrapper: ReturnType<typeof mount>, label: string) =>
        wrapper.findAll('button').find((b) => b.text().includes(label))!;

    it('shows a green "Save changes" and a white Cancel in a right-aligned bar', () => {
        const wrapper = mountGrid();
        const save = button(wrapper, 'Save changes');
        const cancel = button(wrapper, 'Cancel');

        expect(save.classes()).toContain('bg-[#047857]');
        expect(save.classes()).toContain('text-white');
        expect(save.classes()).toContain('min-h-[44px]');
        expect(cancel.classes()).toContain('bg-white');
        expect(cancel.classes()).toContain('border-[#CBD5E1]');
        expect(cancel.classes()).toContain('text-[#334155]');
        expect(cancel.classes()).toContain('min-h-[44px]');
        expect(save.element.parentElement!.classList).toContain('justify-end');
        expect(save.element.parentElement).toBe(cancel.element.parentElement);
    });

    it('emits save and cancel', async () => {
        const wrapper = mountGrid();
        await button(wrapper, 'Save changes').trigger('click');
        await button(wrapper, 'Cancel').trigger('click');

        expect(wrapper.emitted('save-manage-selections')).toHaveLength(1);
        expect(wrapper.emitted('cancel-manage')).toHaveLength(1);
    });

    it('keeps the saving spinner and disables both while saving', () => {
        const wrapper = mountGrid({ isSaving: true });
        const save = button(wrapper, 'Saving');

        expect(save.attributes('disabled')).toBeDefined();
        expect(save.find('.animate-spin').exists()).toBe(true);
        expect(button(wrapper, 'Cancel').attributes('disabled')).toBeDefined();
    });

    it('shows neither button outside manage mode, and keeps Manage Availability brand blue', () => {
        const wrapper = mountGrid({ manageMode: false });

        expect(wrapper.text()).not.toContain('Save changes');
        expect(wrapper.text()).not.toContain('Cancel');
        expect(button(wrapper, 'Manage Availability').classes()).toContain('bg-brand');
    });
});
