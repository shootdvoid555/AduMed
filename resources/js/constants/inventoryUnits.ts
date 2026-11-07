import type { MultiOption } from '@/Components/Analytics/FilterMultiSelect.vue';

export type InventoryUnit = {
    value: string;
    label: string;
    description: string;
    group: string;
};

/** Measurement units offered on the Items Record add/edit forms, in display order. */
export const INVENTORY_UNITS: InventoryUnit[] = [
    { group: 'Solid medicines', value: 'tablet', label: 'Tablet', description: 'Paracetamol, antibiotics, and other tablet medicines' },
    { group: 'Solid medicines', value: 'capsule', label: 'Capsule', description: 'Capsule-form medicines' },
    { group: 'Solid medicines', value: 'pill', label: 'Pill', description: 'General pill-form medicines' },
    { group: 'Solid medicines', value: 'softgel', label: 'Softgel', description: 'Softgel supplements and medicines' },
    { group: 'Solid medicines', value: 'suppository', label: 'Suppository', description: 'Suppository medicines' },
    { group: 'Liquid medicines', value: 'bottle', label: 'Bottle', description: 'Syrups and liquid medicines' },
    { group: 'Liquid medicines', value: 'vial', label: 'Vial', description: 'Injectable medicines' },
    { group: 'Liquid medicines', value: 'ampoule', label: 'Ampoule', description: 'Injectable medicines in sealed containers' },
    { group: 'Liquid medicines', value: 'dropper', label: 'Dropper', description: 'Dropper bottles' },
    { group: 'Topical medicines', value: 'tube', label: 'Tube', description: 'Creams, ointments, and gels' },
    { group: 'Packaging', value: 'sachet', label: 'Sachet', description: 'Powdered medicines' },
    { group: 'Packaging', value: 'pouch', label: 'Pouch', description: 'Liquid or powdered products' },
    { group: 'Packaging', value: 'pack', label: 'Pack', description: 'Pre-packed medicines' },
    { group: 'Packaging', value: 'box', label: 'Box', description: 'Boxed medicines' },
    { group: 'Packaging', value: 'strip', label: 'Strip', description: 'Blister strips containing medicines' },
    { group: 'Packaging', value: 'blister', label: 'Blister', description: 'Blister-packed tablets or capsules' },
    { group: 'Measurement units', value: 'ml', label: 'mL', description: 'Liquid quantity' },
    { group: 'Measurement units', value: 'mg', label: 'mg', description: 'Medicine or powder quantity by weight' },
    { group: 'Measurement units', value: 'g', label: 'g', description: 'Creams, powders, and other products by weight' },
];

/**
 * Dropdown options for the unit picker. A stored value outside the list
 * (older free-text units such as "pcs") is kept as an extra option so editing
 * an existing item never blanks it.
 */
export function unitOptions(current?: string | null): MultiOption[] {
    const options: MultiOption[] = INVENTORY_UNITS.map((u) => ({ ...u }));
    const value = (current ?? '').trim();
    if (value && !INVENTORY_UNITS.some((u) => u.value === value)) {
        options.unshift({
            value,
            label: value,
            group: 'Existing value',
            description: 'Not in the standard list',
        });
    }
    return options;
}
