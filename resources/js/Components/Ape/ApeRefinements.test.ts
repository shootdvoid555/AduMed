import ApeDetailModal from '@/Components/Ape/ApeDetailModal.vue';
import ApeLabTestCard from '@/Components/Ape/ApeLabTestCard.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

const stubs = {
    // Modal teleports to <body>; render its content in place instead.
    Modal: { template: '<div><slot /></div>' },
    ApeFileViewer: true,
    ConfirmDialog: true,
};

const baseProps = {
    show: true,
    canManageTests: false,
    patient: null,
    record: null,
    requiredTests: [],
    availableTestTypes: [],
    pastRecords: [],
    isSubmitting: false,
    uploadProgress: {},
    feedbackByTest: {},
    error: null,
};

describe('ApeDetailModal loading and failure', () => {
    it('says it is loading instead of showing an empty box', () => {
        const wrapper = mount(ApeDetailModal, {
            props: baseProps,
            global: { stubs },
        });
        expect(wrapper.find('[role="status"]').text()).toContain(
            'Loading record',
        );
    });

    it('shows the error with Try again and Close when the record fails to load', async () => {
        const wrapper = mount(ApeDetailModal, {
            props: { ...baseProps, error: 'Network error. Please try again.' },
            global: { stubs },
        });
        const alert = wrapper.find('[role="alert"]');
        expect(alert.text()).toContain('This record could not be loaded.');
        expect(alert.text()).toContain('Network error. Please try again.');

        const buttons = wrapper.findAll('button');
        await buttons.find((b) => b.text() === 'Try again')!.trigger('click');
        await buttons.find((b) => b.text() === 'Close')!.trigger('click');
        expect(wrapper.emitted('retry')).toHaveLength(1);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });
});

describe('ApeLabTestCard accessibility', () => {
    const test = {
        id: 1,
        label: 'CBC',
        document: {
            id: 9,
            original_filename: 'cbc.pdf',
            mime_type: 'application/pdf',
            file_size: 2048,
            uploaded_at: null,
            reviewed_at: null,
        },
    };

    it('names each icon button after its test and exposes the open state', () => {
        const wrapper = mount(ApeLabTestCard, {
            props: {
                test,
                canReview: true,
                defaultOpen: true,
                canReplace: true,
                canDelete: true,
            },
            global: { stubs },
        });
        for (const label of [
            'View CBC document',
            'Replace CBC document',
            'Delete CBC document',
        ]) {
            expect(wrapper.find(`[aria-label="${label}"]`).exists(), label).toBe(
                true,
            );
        }
        expect(wrapper.find('button[aria-expanded="true"]').exists()).toBe(true);
    });

    it('keeps the file input reachable by keyboard', () => {
        const wrapper = mount(ApeLabTestCard, {
            props: {
                test: { ...test, document: null },
                canReview: false,
                defaultOpen: true,
            },
            global: { stubs },
        });
        const input = wrapper.find('input[type="file"]');
        expect(input.classes()).toContain('sr-only');
        expect(input.classes()).not.toContain('hidden');
    });
});
