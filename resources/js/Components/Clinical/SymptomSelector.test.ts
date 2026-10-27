import SymptomSelector from '@/Components/Clinical/SymptomSelector.vue';
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

describe('SymptomSelector input id', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('puts inputId on the search input, so a caller label can name it', () => {
        const route = (name: string) => `/${name}`;
        // Script setup calls the global route(); the template uses the app's.
        vi.stubGlobal('route', route);
        // Mounting must not search; fail loudly if anything tries to.
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.reject(new Error('no network in tests'))),
        );

        const wrapper = mount(SymptomSelector, {
            props: {
                bodyRegions: [],
                bodyRegionName: 'Head',
                selected: [],
                invalidIds: [],
                inputId: 'symptoms-0',
            },
            global: { stubs: { AddSymptomModal: true }, mocks: { route } },
        });

        const input = wrapper.get('input[role="combobox"]');
        expect(input.attributes('id')).toBe('symptoms-0');
        // The id must not also land on the root wrapper.
        expect(wrapper.attributes('id')).toBeUndefined();
        expect(fetch).not.toHaveBeenCalled();
    });
});
