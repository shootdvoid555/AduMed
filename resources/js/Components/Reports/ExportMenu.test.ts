import ExportMenu from '@/Components/Reports/ExportMenu.vue';
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const approvers = {
    list: [
        { id: 1, name: 'Director Person', role_label: 'Director' },
        { id: 2, name: 'Doctor Person', role_label: 'Physician' },
    ],
    default_id: 1,
};

beforeEach(() => {
    localStorage.clear();
});

describe('ExportMenu', () => {
    it('remembers the chosen paper and orientation across mounts', async () => {
        const first = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: {}, approvers },
        });
        await first.find('button').trigger('click');

        const selects = first.findAll('select');
        await selects[0].setValue('letter');
        await selects[1].setValue('landscape');
        first.unmount();

        const second = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: {}, approvers },
        });
        await second.find('button').trigger('click');
        const reopenedSelects = second.findAll('select');

        expect((reopenedSelects[0].element as HTMLSelectElement).value).toBe('letter');
        expect((reopenedSelects[1].element as HTMLSelectElement).value).toBe('landscape');
    });

    it('includes approved_by only when the toggle is on', async () => {
        const originalLocation = window.location;
        const fakeLocation = { ...originalLocation, href: '' };
        Object.defineProperty(window, 'location', { value: fakeLocation, writable: true });

        const wrapper = mount(ExportMenu, {
            props: { url: () => '/export', params: { start_date: '2026-01-01' }, approvers },
        });
        await wrapper.find('button').trigger('click');

        const checkbox = wrapper.find('input[type="checkbox"]');
        await checkbox.setValue(false);
        await wrapper.findAll('button').find((b) => b.text() === 'Excel')!.trigger('click');

        expect(window.location.href).not.toContain('approved_by');

        await wrapper.find('button').trigger('click');
        await checkbox.setValue(true);
        await wrapper.findAll('button').find((b) => b.text() === 'Excel')!.trigger('click');

        expect(window.location.href).toContain('approved_by=1');

        Object.defineProperty(window, 'location', { value: originalLocation, writable: true });
    });
});
