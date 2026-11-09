import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ExpandableCard from './ExpandableCard.vue';

const mountCard = (props: Record<string, unknown> = {}) =>
    mount(ExpandableCard, {
        props: { title: 'My Appointments', ...props },
        slots: {
            default: `<template #default="{ expanded }"><p>{{ expanded ? 'all rows' : 'preview' }}</p></template>`,
            'expanded-footer': '<p>footer</p>',
        },
    });

describe('ExpandableCard', () => {
    it('shows the preview first and expands in place', async () => {
        const wrapper = mountCard();
        const toggle = wrapper.get('button');

        expect(wrapper.text()).toContain('preview');
        expect(wrapper.text()).not.toContain('footer');
        expect(toggle.attributes('aria-expanded')).toBe('false');

        await toggle.trigger('click');

        expect(wrapper.text()).toContain('all rows');
        expect(wrapper.text()).toContain('footer');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(wrapper.emitted('toggle')?.[0]).toEqual([true]);

        await toggle.trigger('click');
        expect(wrapper.text()).toContain('preview');
    });

    it('swaps the expand and collapse icons with the card state', async () => {
        const wrapper = mountCard();
        const d = () => wrapper.get('button svg path').attributes('d');
        const collapsedIcon = d();

        await wrapper.get('button').trigger('click');
        expect(d()).not.toBe(collapsedIcon);

        await wrapper.get('button').trigger('click');
        expect(d()).toBe(collapsedIcon);
    });

    it('hides the toggle when there is nothing more to show', () => {
        expect(mountCard({ expandable: false }).find('button').exists()).toBe(false);
    });
});
