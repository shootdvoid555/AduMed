import { statusFromQuery } from '@/inventoryStatusPreset';
import { describe, expect, it } from 'vitest';

describe('statusFromQuery', () => {
    it('maps known presets to the filter labels', () => {
        expect(statusFromQuery('?status=critical')).toBe('Critical');
        expect(statusFromQuery('?status=critical_or_out')).toBe(
            'Critical or Out of Stock',
        );
        expect(statusFromQuery('?status=low_stock')).toBe('Low Stock');
        expect(statusFromQuery('?status=out_of_stock')).toBe('Out of Stock');
    });

    it('ignores unknown or missing values', () => {
        expect(statusFromQuery('?status=bogus')).toBe('All');
        expect(statusFromQuery('?status=constructor')).toBe('All');
        expect(statusFromQuery('')).toBe('All');
    });
});
