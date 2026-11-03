import ApeFileViewer from '@/Components/Ape/ApeFileViewer.vue';
import { mount } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

// jsdom has no showModal/close; the viewer only needs them to exist.
beforeAll(() => {
    HTMLDialogElement.prototype.showModal = function () {
        this.setAttribute('open', '');
    };
    HTMLDialogElement.prototype.close = function () {
        this.removeAttribute('open');
    };
});

afterEach(() => {
    document.body.style.overflow = '';
});

const files = [
    { url: '/a.png', filename: 'cbc.png', mimeType: 'image/png', fileSize: 2048 },
    { url: '/b.pdf', filename: 'xray.pdf', mimeType: 'application/pdf', fileSize: 4096 },
    { url: '/c.bin', filename: 'note.bin', mimeType: 'application/zip', fileSize: 10 },
];

const mountViewer = async (props: Record<string, unknown> = {}) => {
    const wrapper = mount(ApeFileViewer, {
        props: { show: true, items: files, index: 0, ...props },
        attachTo: document.body,
    });
    await nextTick();
    await nextTick();
    return wrapper;
};

describe('ApeFileViewer', () => {
    it('labels every control and shows the position among several files', async () => {
        const wrapper = await mountViewer();

        const labelled = [
            'Previous file',
            'Next file',
            'Zoom out',
            'Zoom in',
            'Rotate left',
            'Rotate right',
            'Download',
            'Open in new tab',
            'Close viewer',
        ];
        for (const label of labelled) {
            expect(wrapper.find(`[aria-label="${label}"]`).exists(), label).toBe(true);
        }
        expect(wrapper.find('[aria-label^="Fit to screen"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('1 of 3');
        wrapper.unmount();
    });

    it('hides previous/next for a single file', async () => {
        const wrapper = await mountViewer({ items: [files[0]] });
        expect(wrapper.find('[aria-label="Next file"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('1 of 1');
        wrapper.unmount();
    });

    it('goes to the next file with the button and the arrow key', async () => {
        const wrapper = await mountViewer();
        await wrapper.find('[aria-label="Next file"]').trigger('click');
        expect(wrapper.text()).toContain('2 of 3');
        expect(wrapper.emitted('update:index')?.at(-1)).toEqual([1]);

        await wrapper.find('dialog').trigger('keydown', { key: 'ArrowRight' });
        expect(wrapper.text()).toContain('3 of 3');
        wrapper.unmount();
    });

    it('asks to close on Escape and does not let it reach page handlers', async () => {
        const wrapper = await mountViewer();
        const pageHandler = vi.fn();
        document.addEventListener('keydown', pageHandler);

        await wrapper.find('dialog').trigger('keydown', { key: 'Escape' });
        expect(wrapper.emitted('close')).toHaveLength(1);
        expect(pageHandler).not.toHaveBeenCalled();

        document.removeEventListener('keydown', pageHandler);
        wrapper.unmount();
    });

    it('shows the image in a loading state first, then handles a load error', async () => {
        const wrapper = await mountViewer();
        expect(wrapper.text()).toContain('Loading document');

        await wrapper.find('img').trigger('error');
        expect(wrapper.find('[role="alert"]').text()).toContain(
            'This file could not be opened.',
        );
        const download = wrapper
            .findAll('a')
            .filter((a) => a.text().includes('Download'));
        expect(download).toHaveLength(1);
        expect(download[0].attributes('href')).toBe('/a.png');
        wrapper.unmount();
    });

    it('uses the browser PDF viewer in an iframe and hides image controls', async () => {
        const wrapper = await mountViewer({ index: 1 });
        expect(wrapper.find('iframe').attributes('src')).toBe('/b.pdf');
        expect(wrapper.find('[aria-label="Rotate right"]').exists()).toBe(false);
        expect(wrapper.find('[aria-label="Download"]').exists()).toBe(true);
        wrapper.unmount();
    });

    it('shows an info card with a download button for other types', async () => {
        const wrapper = await mountViewer({ index: 2 });
        expect(wrapper.text()).toContain('note.bin');
        expect(wrapper.text()).toContain("This type of file can't be previewed here.");
        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.find('iframe').exists()).toBe(false);
        wrapper.unmount();
    });

    it('locks page scroll while open and restores it on close', async () => {
        const wrapper = await mountViewer();
        expect(document.body.style.overflow).toBe('hidden');
        await wrapper.setProps({ show: false });
        expect(document.body.style.overflow).toBe('');
        wrapper.unmount();
    });
});
