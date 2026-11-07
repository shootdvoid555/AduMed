import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FilterMultiSelect from '@/Components/Analytics/FilterMultiSelect.vue';
import { INVENTORY_UNITS, unitOptions } from './inventoryUnits';

describe('inventory units', () => {
    it('has the 19 units, unique, each with a description and group', () => {
        expect(INVENTORY_UNITS).toHaveLength(19);
        expect(new Set(INVENTORY_UNITS.map((u) => u.value)).size).toBe(19);
        for (const u of INVENTORY_UNITS) {
            expect(u.description.length).toBeGreaterThan(0);
            expect(u.group.length).toBeGreaterThan(0);
        }
    });

    it('keeps units of the same group contiguous', () => {
        const seen: string[] = [];
        for (const u of INVENTORY_UNITS) {
            if (seen[seen.length - 1] !== u.group) {
                expect(seen).not.toContain(u.group);
                seen.push(u.group);
            }
        }
    });

    it('keeps a legacy value as an extra option and ignores blanks', () => {
        expect(unitOptions(null)).toHaveLength(19);
        expect(unitOptions('tablet')).toHaveLength(19);
        const legacy = unitOptions('pcs');
        expect(legacy).toHaveLength(20);
        expect(legacy[0]).toMatchObject({ value: 'pcs', group: 'Existing value' });
    });
});

describe('FilterMultiSelect as a unit picker', () => {
    const mountPicker = (modelValue: string[] = []) =>
        mount(FilterMultiSelect, {
            props: {
                label: 'Unit',
                mode: 'single',
                search: 'always',
                options: unitOptions(),
                modelValue,
            },
        });

    it('shows groups and descriptions, searches descriptions, and emits the value', async () => {
        const w = mountPicker();
        await w.find('button').trigger('click');
        expect(w.text()).toContain('Solid medicines');
        expect(w.text()).toContain('Syrups and liquid medicines');
        expect(w.findAll('[role="option"]')).toHaveLength(19);

        await w.find('input[type="text"]').setValue('cream');
        const opts = w.findAll('[role="option"]');
        expect(opts.map((o) => o.text())).toEqual([
            expect.stringContaining('Tube'),
            expect.stringContaining('g'),
        ]);

        await opts[0].trigger('click');
        expect(w.emitted('update:modelValue')?.[0]).toEqual([['tube']]);
    });

    it('shows the selected unit label on the trigger', () => {
        expect(mountPicker(['sachet']).find('button').text()).toContain('Sachet');
    });
});
