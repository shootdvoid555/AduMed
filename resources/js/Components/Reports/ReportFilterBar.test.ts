import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

const baseProps = {
    academicTerms: [],
    clinics: [],
};

const stubs = { ReportSwitcher: true, ExportMenu: true };

describe('ReportFilterBar compare control', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('does not render the Compare select when the report does not support it', () => {
        const wrapper = mount(ReportFilterBar, {
            props: { ...baseProps, supportsCompare: false },
            global: { stubs },
        });

        expect(wrapper.find('select[id$="-compare"]').exists()).toBe(false);
    });

    it('renders the Compare select, with No comparison first, when the report supports it', () => {
        const wrapper = mount(ReportFilterBar, {
            props: {
                ...baseProps,
                supportsCompare: true,
                availableCompare: [
                    { value: 'previous_period', label: 'Previous period' },
                    { value: 'custom', label: 'Custom range' },
                ],
            },
            global: { stubs },
        });

        const select = wrapper.find('select[id$="-compare"]');
        expect(select.exists()).toBe(true);

        const options = select.findAll('option');
        expect(options[0].attributes('value')).toBe('none');
        expect(options[0].text()).toBe('No comparison');
        expect(options.map((o) => o.attributes('value'))).toEqual(['none', 'previous_period', 'custom']);
    });

    it('omits same_semester_last_year from the options when the server did not list it', () => {
        const wrapper = mount(ReportFilterBar, {
            props: {
                ...baseProps,
                supportsCompare: true,
                availableCompare: [{ value: 'previous_period', label: 'Previous period' }],
            },
            global: { stubs },
        });

        const values = wrapper.findAll('select[id$="-compare"] option').map((o) => o.attributes('value'));
        expect(values).not.toContain('same_semester_last_year');
    });

    it('shows the two custom date inputs only once custom is selected', async () => {
        const wrapper = mount(ReportFilterBar, {
            props: {
                ...baseProps,
                supportsCompare: true,
                availableCompare: [
                    { value: 'previous_period', label: 'Previous period' },
                    { value: 'custom', label: 'Custom range' },
                ],
            },
            global: { stubs },
        });

        expect(wrapper.find('input[id$="-compare-start"]').exists()).toBe(false);

        await wrapper.find('select[id$="-compare"]').setValue('custom');

        expect(wrapper.find('input[id$="-compare-start"]').exists()).toBe(true);
        expect(wrapper.find('input[id$="-compare-end"]').exists()).toBe(true);
    });

    it('restores the selected compare mode from compareInitial', () => {
        const wrapper = mount(ReportFilterBar, {
            props: {
                ...baseProps,
                supportsCompare: true,
                availableCompare: [{ value: 'previous_month', label: 'Previous month' }],
                compareInitial: { compare: 'previous_month' },
            },
            global: { stubs },
        });

        const select = wrapper.find('select[id$="-compare"]')
            .element as HTMLSelectElement;
        expect(select.value).toBe('previous_month');
    });

    it('emits the compare fields when running the report', async () => {
        const wrapper = mount(ReportFilterBar, {
            props: {
                ...baseProps,
                hideDateFilters: true,
                supportsCompare: true,
                availableCompare: [{ value: 'previous_period', label: 'Previous period' }],
            },
            global: { stubs },
        });

        await wrapper.find('select[id$="-compare"]').setValue('previous_period');
        await wrapper.find('button').trigger('click');

        const emitted = wrapper.emitted('run');
        expect(emitted).toBeTruthy();
        expect(emitted![0][0]).toMatchObject({ compare: 'previous_period' });
    });
});
