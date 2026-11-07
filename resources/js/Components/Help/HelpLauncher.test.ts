import HelpLauncher from '@/Components/Help/HelpLauncher.vue';
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const visits = vi.fn();

// Inertia's Link, reduced to an anchor that records a visit on click.
const LinkStub = defineComponent({
    props: { href: { type: String, required: true } },
    setup(props, { slots, attrs }) {
        return () =>
            h('a', { ...attrs, href: props.href, onClick: (e: Event) => (e.preventDefault(), visits(props.href)) }, slots.default?.());
    },
});

const mountLauncher = () =>
    mount(HelpLauncher, {
        props: { href: '/help' },
        attachTo: document.body,
        global: { stubs: { Link: LinkStub } },
    });

const launcher = (w: ReturnType<typeof mountLauncher>) => w.find('a[aria-label="Help Center"]');
const minimize = (w: ReturnType<typeof mountLauncher>) => w.find('button[aria-label="Minimize Help Center button"]');
const restore = (w: ReturnType<typeof mountLauncher>) => w.find('button[aria-label="Show Help Center"]');

describe('HelpLauncher', () => {
    beforeEach(() => {
        window.sessionStorage.clear();
        visits.mockClear();
    });
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('shows the floating button with its tooltip by default', () => {
        const wrapper = mountLauncher();

        expect(launcher(wrapper).exists()).toBe(true);
        expect(launcher(wrapper).attributes('href')).toBe('/help');
        expect(wrapper.text()).toContain('Help Center');
        expect(restore(wrapper).exists()).toBe(false);
    });

    it('opens the Help Center when the button is clicked', async () => {
        const wrapper = mountLauncher();
        await launcher(wrapper).trigger('click');

        expect(visits).toHaveBeenCalledWith('/help');
    });

    it('minimizes to an edge tab without navigating, and moves focus to it', async () => {
        const wrapper = mountLauncher();
        await minimize(wrapper).trigger('click');
        await wrapper.vm.$nextTick();

        expect(visits).not.toHaveBeenCalled();
        expect(launcher(wrapper).exists()).toBe(false);
        expect(restore(wrapper).exists()).toBe(true);
        expect(wrapper.text()).toContain('Show Help Center');
        expect(document.activeElement).toBe(restore(wrapper).element);
    });

    it('restores the button without navigating', async () => {
        const wrapper = mountLauncher();
        await minimize(wrapper).trigger('click');
        await restore(wrapper).trigger('click');
        await wrapper.vm.$nextTick();

        expect(visits).not.toHaveBeenCalled();
        expect(launcher(wrapper).exists()).toBe(true);
        expect(document.activeElement).toBe(launcher(wrapper).element);
    });

    it('remembers the choice for the session across page changes', async () => {
        const first = mountLauncher();
        await minimize(first).trigger('click');
        first.unmount();

        // A new page mounts a fresh layout and launcher.
        const second = mountLauncher();
        expect(restore(second).exists()).toBe(true);
        expect(launcher(second).exists()).toBe(false);

        await restore(second).trigger('click');
        second.unmount();
        expect(window.sessionStorage.getItem('adumed.helpLauncher.minimized')).toBeNull();
        expect(launcher(mountLauncher()).exists()).toBe(true);
    });

    it('keeps the minimized choice after opening the Help Center', async () => {
        const wrapper = mountLauncher();
        await minimize(wrapper).trigger('click');
        wrapper.unmount();

        // Arriving on the Help Center page itself.
        const onHelpPage = mount(HelpLauncher, {
            props: { href: '/help', active: true },
            global: { stubs: { Link: LinkStub } },
        });
        expect(restore(onHelpPage).exists()).toBe(true);
    });
});
