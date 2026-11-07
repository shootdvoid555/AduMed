import InfoTip from '@/Components/Analytics/InfoTip.vue';
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

const pointer = (type: string, pointerType = 'mouse') => {
    const event = new Event(type);
    Object.defineProperty(event, 'pointerType', { value: pointerType });
    return event;
};

const make = () =>
    mount(InfoTip, {
        props: { label: 'About this' },
        slots: { default: 'Helpful text' },
        attachTo: document.body,
    });

const tip = (w: ReturnType<typeof make>) => w.find('[role="tooltip"]');

describe('InfoTip', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('waits 500ms after hover before showing', async () => {
        const w = make();
        w.element.dispatchEvent(pointer('pointerenter'));
        vi.advanceTimersByTime(499);
        await nextTick();
        expect(tip(w).exists()).toBe(false);
        vi.advanceTimersByTime(1);
        await nextTick();
        expect(tip(w).text()).toBe('Helpful text');
        w.unmount();
    });

    it('does not open on a quick pass over the icon', async () => {
        const w = make();
        w.element.dispatchEvent(pointer('pointerenter'));
        vi.advanceTimersByTime(300);
        w.element.dispatchEvent(pointer('pointerleave'));
        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(tip(w).exists()).toBe(false);
        w.unmount();
    });

    it('stays open when the pointer moves onto the panel', async () => {
        const w = make();
        w.element.dispatchEvent(pointer('pointerenter'));
        vi.advanceTimersByTime(500);
        await nextTick();
        // The panel is inside the root, so the root gets no pointerleave.
        expect(w.element.contains(tip(w).element)).toBe(true);
        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(tip(w).exists()).toBe(true);
        w.unmount();
    });

    it('closes after a short grace period, cancelled by re-entering', async () => {
        const w = make();
        w.element.dispatchEvent(pointer('pointerenter'));
        vi.advanceTimersByTime(500);
        await nextTick();
        w.element.dispatchEvent(pointer('pointerleave'));
        vi.advanceTimersByTime(100);
        w.element.dispatchEvent(pointer('pointerenter'));
        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(tip(w).exists()).toBe(true);

        w.element.dispatchEvent(pointer('pointerleave'));
        vi.advanceTimersByTime(150);
        await nextTick();
        expect(tip(w).exists()).toBe(false);
        w.unmount();
    });

    it('ignores touch hover and toggles on tap immediately', async () => {
        const w = make();
        const button = w.find('button');
        w.element.dispatchEvent(pointer('pointerenter', 'touch'));
        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(tip(w).exists()).toBe(false);
        button.element.dispatchEvent(pointer('pointerdown', 'touch'));
        await button.trigger('click');
        expect(tip(w).exists()).toBe(true);
        w.unmount();
    });

    it('closes on Escape', async () => {
        const w = make();
        await w.find('button').trigger('click');
        expect(tip(w).exists()).toBe(true);
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await nextTick();
        expect(tip(w).exists()).toBe(false);
        w.unmount();
    });
});
