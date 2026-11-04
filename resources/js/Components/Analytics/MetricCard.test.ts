import MetricCard from '@/Components/Analytics/MetricCard.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h } = await import('vue');
    return {
        Link: defineComponent({
            props: ['href'],
            setup: (p, { slots, attrs }) => () =>
                h('a', { href: p.href, ...attrs }, slots.default?.()),
        }),
    };
});

const base = {
    label: 'Critical or Out of Stock',
    value: 5,
    note: 'note',
    cardBg: 'bg-red-50',
    cardBorder: 'border-red-300',
    iconColor: 'text-red-300',
    iconBox: 'h-4 w-4',
    glyph: 'users' as const,
};

describe('MetricCard', () => {
    it('renders a button when given an action, as before', async () => {
        const action = vi.fn();
        const w = mount(MetricCard, {
            props: { ...base, action, actionLabel: 'Show detail' },
        });
        const btn = w.get('button');
        expect(btn.attributes('aria-label')).toBe(
            'Critical or Out of Stock: 5. Show detail',
        );
        await btn.trigger('click');
        expect(action).toHaveBeenCalledOnce();
    });

    it('renders a named link when given href', () => {
        const w = mount(MetricCard, {
            props: {
                ...base,
                href: '/inventory/items?status=critical_or_out',
                ariaLabel: 'View 5 critical or out-of-stock items',
            },
        });
        const a = w.get('a');
        expect(a.attributes('href')).toBe('/inventory/items?status=critical_or_out');
        expect(a.attributes('aria-label')).toBe(
            'View 5 critical or out-of-stock items',
        );
        expect(a.classes()).toContain('focus-visible:after:ring-2');
        expect(w.find('button').exists()).toBe(false);
    });

    it('is static with neither, with no hover lift and a hidden icon', () => {
        const w = mount(MetricCard, { props: base });
        expect(w.find('a').exists()).toBe(false);
        expect(w.find('button').exists()).toBe(false);
        expect(w.get('article').classes()).not.toContain('transition');
        expect(w.find('[aria-hidden="true"]').exists()).toBe(true);
    });
});
