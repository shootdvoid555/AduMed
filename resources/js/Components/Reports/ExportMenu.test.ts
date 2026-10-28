import ExportMenu from '@/Components/Reports/ExportMenu.vue';
import { toasts } from '@/composables/useToast';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const approvers = {
    list: [
        { id: 1, name: 'Director Person', role_label: 'Director' },
        { id: 2, name: 'Doctor Person', role_label: 'Physician' },
    ],
    default_id: 1,
};

beforeEach(() => {
    localStorage.clear();
});

describe('ExportMenu', () => {
    it('remembers the chosen paper and orientation across mounts', async () => {
        const first = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: {}, approvers },
        });
        await first.find('button').trigger('click');

        const selects = first.findAll('select');
        await selects[0].setValue('letter');
        await selects[1].setValue('landscape');
        first.unmount();

        const second = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: {}, approvers },
        });
        await second.find('button').trigger('click');
        const reopenedSelects = second.findAll('select');

        expect((reopenedSelects[0].element as HTMLSelectElement).value).toBe('letter');
        expect((reopenedSelects[1].element as HTMLSelectElement).value).toBe('landscape');
    });

    it('includes approved_by only when the toggle is on', async () => {
        const originalLocation = window.location;
        const fakeLocation = { ...originalLocation, href: '' };
        Object.defineProperty(window, 'location', { value: fakeLocation, writable: true });

        const wrapper = mount(ExportMenu, {
            props: { url: () => '/export', params: { start_date: '2026-01-01' }, approvers },
        });
        await wrapper.find('button').trigger('click');

        const checkbox = wrapper.find('input[type="checkbox"]');
        await checkbox.setValue(false);
        await wrapper.findAll('button').find((b) => b.text() === 'Excel')!.trigger('click');

        expect(window.location.href).not.toContain('approved_by');

        await wrapper.find('button').trigger('click');
        await checkbox.setValue(true);
        await wrapper.findAll('button').find((b) => b.text() === 'Excel')!.trigger('click');

        expect(window.location.href).toContain('approved_by=1');

        Object.defineProperty(window, 'location', { value: originalLocation, writable: true });
    });
});

describe('ExportMenu print', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('shows a Print button, disabled while the pdf is being prepared', async () => {
        let resolveFetch: (value: Response) => void = () => {};
        vi.stubGlobal(
            'fetch',
            vi.fn(() => new Promise((resolve) => { resolveFetch = resolve; })),
        );

        const wrapper = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: { start_date: '2026-01-01' }, approvers },
        });
        await wrapper.find('button').trigger('click');

        const printButton = wrapper.findAll('button').find((b) => b.text().includes('Print'))!;
        expect(printButton.attributes('disabled')).toBeUndefined();

        await printButton.trigger('click');
        expect(wrapper.findAll('button').find((b) => b.text().includes('Preparing'))?.attributes('disabled')).toBeDefined();

        resolveFetch(new Response(new Blob(['%PDF-'], { type: 'application/pdf' }), { status: 200 }));
        await flushPromises();
    });

    it('requests the pdf with the same query string as the PDF button, plus print=1', async () => {
        const fetchMock = vi.fn((_url: string) => Promise.resolve(new Response(new Blob(['%PDF-']), { status: 200 })));
        vi.stubGlobal('fetch', fetchMock);

        const wrapper = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: { start_date: '2026-01-01' }, approvers },
        });
        await wrapper.find('button').trigger('click');
        await wrapper.findAll('button').find((b) => b.text().includes('Print'))!.trigger('click');
        await flushPromises();

        const calledUrl = fetchMock.mock.calls[0][0] as string;
        expect(calledUrl).toContain('/export/pdf');
        expect(calledUrl).toContain('start_date=2026-01-01');
        expect(calledUrl).toContain('approved_by=1');
        expect(calledUrl).toContain('print=1');
    });

    it('falls back to a new tab and warns when the pdf cannot be fetched for printing', async () => {
        vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response(null, { status: 500 }))));
        const openMock = vi.fn();
        vi.stubGlobal('open', openMock);
        toasts.value = [];

        const wrapper = mount(ExportMenu, {
            props: { url: (f: string) => `/export/${f}`, params: {}, approvers },
        });
        await wrapper.find('button').trigger('click');
        await wrapper.findAll('button').find((b) => b.text().includes('Print'))!.trigger('click');
        await flushPromises();

        expect(openMock).toHaveBeenCalled();
        expect(toasts.value).toContainEqual(
            expect.objectContaining({
                type: 'warning',
                message: 'Your browser blocked direct printing. The PDF opened in a new tab, print it from there.',
            }),
        );
    });
});
