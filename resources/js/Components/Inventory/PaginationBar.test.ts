import PaginationBar from '@/Components/Inventory/PaginationBar.vue';
import { paginate, pageCountFor } from '@/paginate';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

describe('paginate helpers', () => {
    const rows = Array.from({ length: 25 }, (_, i) => i + 1);

    it('slices 10 per page and counts pages', () => {
        expect(pageCountFor(25)).toBe(3);
        expect(pageCountFor(0)).toBe(1);
        expect(paginate(rows, 1)).toHaveLength(10);
        expect(paginate(rows, 3)).toEqual([21, 22, 23, 24, 25]);
    });
});

describe('PaginationBar', () => {
    it('shows Page X of Y with labelled buttons', () => {
        const w = mount(PaginationBar, { props: { page: 2, pageCount: 3 } });
        expect(w.text()).toContain('Page 2 of 3');
        expect(w.find('[aria-label="Previous page"]').exists()).toBe(true);
        expect(w.find('[aria-label="Next page"]').exists()).toBe(true);
    });

    it('disables Previous on the first page and Next on the last', () => {
        const first = mount(PaginationBar, { props: { page: 1, pageCount: 2 } });
        expect(
            first.get('[aria-label="Previous page"]').attributes('disabled'),
        ).toBeDefined();
        const last = mount(PaginationBar, { props: { page: 2, pageCount: 2 } });
        expect(
            last.get('[aria-label="Next page"]').attributes('disabled'),
        ).toBeDefined();
    });

    it('emits the new page', async () => {
        const w = mount(PaginationBar, { props: { page: 2, pageCount: 3 } });
        await w.get('[aria-label="Next page"]').trigger('click');
        await w.get('[aria-label="Previous page"]').trigger('click');
        expect(w.emitted('update:page')).toEqual([[3], [1]]);
    });
});
