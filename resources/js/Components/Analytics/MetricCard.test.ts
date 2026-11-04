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

    it('renders exactly as before when period and inkColor are absent', () => {
        // The Outbreak and Inventory dashboards pass neither, so their cards
        // must not gain a chip, an inline style or extra header padding.
        for (const extra of [{}, { info: 'Definition', source: 'Source', infoLabel: 'About' }]) {
            const html = mount(MetricCard, { props: { ...base, ...extra } }).html();
            expect(html).not.toContain('metric-period');
            expect(html).not.toContain('style=');
            expect(html).not.toContain('pr-[88px]');
            expect(html).toContain('text-[#6e7191]');
        }
    });

    it('shows the period pill, in the card border color, when period is given', () => {
        const w = mount(MetricCard, { props: { ...base, period: 'This Week' } });
        const chip = w.get('[data-testid="metric-period"]');
        expect(chip.text()).toBe('This Week');
        expect(chip.classes()).toContain('border-red-300');
        expect(chip.classes()).toContain('bg-white');
        expect(chip.classes()).toContain('text-[#334155]');
    });

    it('applies inkColor to label, value and note only', () => {
        const w = mount(MetricCard, {
            props: { ...base, inkColor: '#565A7A', period: 'Live' },
        });
        const styled = w.findAll('[style]');
        expect(styled).toHaveLength(3);
        for (const el of styled) {
            expect(el.attributes('style')).toContain('color: rgb(86, 90, 122)');
        }
        expect(w.get('[data-testid="metric-period"]').attributes('style')).toBeUndefined();
    });
});
