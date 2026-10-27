import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';

// Pages render several ConfirmDialogs at once (ClinicMasterSchedule has three),
// so each one's note label must point at its own textarea.
const TwoDialogs = defineComponent({
    render: () =>
        ['Reason', 'Remark'].map((noteLabel) =>
            h(ConfirmDialog, { show: true, message: 'Sure?', noteLabel }),
        ),
});

describe('ConfirmDialog note field', () => {
    it('links each note label to its own textarea', () => {
        const wrapper = mount(TwoDialogs, {
            global: {
                // Modal teleports to <body>; render its content in place instead.
                stubs: { Modal: { template: '<div><slot /></div>' } },
            },
        });

        const labels = wrapper.findAll('label');
        const textareas = wrapper.findAll('textarea');

        expect(labels).toHaveLength(2);
        expect(textareas).toHaveLength(2);

        labels.forEach((label, i) => {
            const id = textareas[i].attributes('id');
            expect(id).toBeTruthy();
            expect(label.attributes('for')).toBe(id);
        });

        expect(textareas[0].attributes('id')).not.toBe(
            textareas[1].attributes('id'),
        );
    });
});
