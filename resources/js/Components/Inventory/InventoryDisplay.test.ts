import ItemRecordRow from '@/Components/Inventory/ItemRecordRow.vue';
import StockLevelBar from '@/Components/Inventory/StockLevelBar.vue';
import SideSheet from '@/Components/SideSheet.vue';
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';

// The inventory display components hold no data logic. These tests cover the
// behaviours the Items Record page depends on: listeners on the row reach the
// row itself, the sheet is named by the page, and focus goes to the control
// marked `autofocus` once the sheet is open.

const rowProps = {
    name: 'Paracetamol 500 mg',
    code: 'MED-001',
    category: 'Medicine',
    unit: 'tablets',
    statusLabel: 'Low Stock',
    statusTone: 'warning' as const,
    quantity: 20,
    beginningBalance: 100,
    percent: 20,
    expiry: '2027-01-31',
    extraBatches: 2,
};

describe('ItemRecordRow', () => {
    it('is one focusable row that receives the page listeners', async () => {
        const onClick = vi.fn();
        const wrapper = mount(ItemRecordRow, {
            props: rowProps,
            attrs: { onClick },
            slots: { actions: '<button type="button">Edit</button>' },
        });

        const row = wrapper.get('li');
        expect(row.attributes('tabindex')).toBe('0');
        await row.trigger('click');
        expect(onClick).toHaveBeenCalledOnce();
        expect(wrapper.text()).toContain('Low Stock');
        expect(wrapper.text()).toContain('+2 more');
        expect(wrapper.get('button').text()).toBe('Edit');
    });
});

describe('StockLevelBar', () => {
    it('keeps the width between 0 and 100 and describes itself', () => {
        const wrapper = mount(StockLevelBar, {
            props: { percent: 180, label: 'Stock share', tone: 'danger' },
        });
        const meter = wrapper.get('[role="meter"]');
        expect(meter.attributes('aria-label')).toBe('Stock share');
        expect(meter.attributes('aria-valuenow')).toBe('100');
    });
});

describe('SideSheet', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('is named by the page and focuses the autofocus control when opened', async () => {
        // jsdom has no <dialog> behaviour, so give it the two methods used.
        HTMLDialogElement.prototype.showModal = function (
            this: HTMLDialogElement,
        ) {
            this.setAttribute('open', '');
        };
        HTMLDialogElement.prototype.close = function (this: HTMLDialogElement) {
            this.removeAttribute('open');
        };

        const Host = defineComponent({
            props: { show: Boolean },
            render() {
                return h(
                    SideSheet,
                    { show: this.show, 'aria-labelledby': 'sheet-title' },
                    () => [
                        h('h2', { id: 'sheet-title' }, 'Paracetamol'),
                        h('button', { autofocus: true }, 'Close'),
                    ],
                );
            },
        });

        const wrapper = mount(Host, {
            props: { show: false },
            attachTo: document.body,
        });
        await wrapper.setProps({ show: true });
        await nextTick();
        await nextTick();

        const dialog = document.querySelector('dialog');
        expect(dialog?.getAttribute('aria-labelledby')).toBe('sheet-title');
        expect(dialog?.hasAttribute('open')).toBe(true);
        expect(document.activeElement?.textContent).toBe('Close');

        wrapper.unmount();
    });
});
