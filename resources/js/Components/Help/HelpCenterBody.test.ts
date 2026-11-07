import HelpCenterBody from '@/Components/Help/HelpCenterBody.vue';
import type { FaqCategory, ManualSection } from '@/Components/Help/types';
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';

const faq: FaqCategory[] = [
    {
        id: 'account-access',
        title: 'Account and Access',
        items: [{ id: 'forgot-password', q: 'I forgot my staff password.', blocks: [{ type: 'p', text: 'Ask the Director.' }] }],
    },
];

const manual: ManualSection[] = [
    { id: 'clinical-triage', title: 'Clinical Triage', blocks: [{ type: 'p', text: 'Look up patients.' }] },
    {
        id: 'dispense-medicine',
        title: 'Dispense Medicine',
        blocks: [{ type: 'see', section: 'clinical-triage', text: 'Clinical Triage' }],
    },
];

const mountBody = () => mount(HelpCenterBody, { props: { faq, manual }, attachTo: document.body });

const panel = (wrapper: ReturnType<typeof mountBody>, tab: string) =>
    wrapper.get(`#help-panel-${tab}`).element as HTMLElement;

describe('HelpCenterBody', () => {
    beforeEach(() => {
        window.history.replaceState(null, '', '/help');
        Element.prototype.scrollIntoView = () => {};
    });
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('opens on the FAQ', () => {
        const wrapper = mountBody();

        expect(wrapper.get('#help-tab-faq').attributes('aria-selected')).toBe('true');
        expect(panel(wrapper, 'faq').style.display).toBe('');
        expect(panel(wrapper, 'manual').style.display).toBe('none');
    });

    it('opens on the manual from ?tab=manual', () => {
        window.history.replaceState(null, '', '/help?tab=manual');

        expect(mountBody().get('#help-tab-manual').attributes('aria-selected')).toBe('true');
    });

    it('switches tabs by click and arrow key, and remembers the tab in the URL', async () => {
        const wrapper = mountBody();

        await wrapper.get('#help-tab-manual').trigger('click');
        expect(panel(wrapper, 'manual').style.display).toBe('');
        expect(window.location.search).toBe('?tab=manual');

        await wrapper.get('#help-tab-manual').trigger('keydown', { key: 'ArrowLeft' });
        expect(wrapper.get('#help-tab-faq').attributes('aria-selected')).toBe('true');
        expect(window.location.search).toBe('');
    });

    it('toggles an accordion', async () => {
        const wrapper = mountBody();
        const button = wrapper.get('#faq-forgot-password-button');

        expect(button.attributes('aria-expanded')).toBe('false');
        await button.trigger('click');
        expect(button.attributes('aria-expanded')).toBe('true');
        expect((wrapper.get('#faq-forgot-password-panel').element as HTMLElement).style.display).toBe('');
        await button.trigger('click');
        expect(button.attributes('aria-expanded')).toBe('false');
    });

    it('follows a cross-link to the section it names and opens it', async () => {
        const wrapper = mountBody();
        await wrapper.get('#help-tab-manual').trigger('click');
        await wrapper.get('#manual-dispense-medicine-button').trigger('click');

        await wrapper.get('#manual-dispense-medicine-panel button').trigger('click');
        await nextTick();
        await nextTick();

        expect(wrapper.get('#manual-clinical-triage-button').attributes('aria-expanded')).toBe('true');
    });

    it('offers Collapse all but no Expand all', () => {
        const labels = mountBody().findAll('button').map((b) => b.text());

        expect(labels).toContain('Collapse all');
        expect(labels).not.toContain('Expand all');
    });

    it('collapses every open entry in the active tab only', async () => {
        const wrapper = mountBody();
        await wrapper.get('#faq-forgot-password-button').trigger('click');
        await wrapper.get('#help-tab-manual').trigger('click');
        await wrapper.get('#manual-clinical-triage-button').trigger('click');
        await wrapper.get('#manual-dispense-medicine-button').trigger('click');

        const collapseAll = wrapper.findAll('button').find((b) => b.text() === 'Collapse all')!;
        await collapseAll.trigger('click');

        expect(wrapper.findAll('#help-panel-manual [aria-expanded="true"]')).toHaveLength(0);
        expect(wrapper.get('#faq-forgot-password-button').attributes('aria-expanded')).toBe('true');
    });
});
