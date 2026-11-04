import RequestsPanel from '@/Components/RequestsPanel.vue';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

const pending = (id: number, clinic_branch: string | null, extra = {}) => ({
    id,
    full_name: `Patient ${id}`,
    id_number: String(2026000 + id),
    scheduled_at: '2026-11-03T09:00:00+08:00',
    appointment_type: 'Cleaning',
    clinic_branch,
    status: 'pending',
    rejection_note: null,
    created_at: '2026-11-02T15:14:00+08:00',
    ...extra,
});

const rejected = (id: number, extra = {}) => ({
    ...pending(id, 'ST Clinic'),
    status: 'rejected',
    rejection_note: 'Fully booked that day.',
    rejected_by_name: 'Dr. Reyes',
    ...extra,
});

const mountPanel = (props: Record<string, unknown> = {}) =>
    mount(RequestsPanel, {
        props: { pendingRequests: [], rejectedRequests: [], ...props } as never,
        global: { stubs: { AppIcon: true } },
    });

const actionButtons = (wrapper: ReturnType<typeof mount>, index: number) =>
    wrapper.findAll('[data-testid="request-actions"]')[index].findAll('button');

const tab = (wrapper: ReturnType<typeof mount>, name: string) =>
    wrapper.findAll('[role="tab"]').find((t) => t.text().startsWith(name))!;

// The panel can list several branches at once, so each request decides on its
// own whether its actions are live.
describe('RequestsPanel branch management', () => {
    it('disables actions on a request from a branch the staff member cannot manage', () => {
        const wrapper = mountPanel({
            pendingRequests: [pending(1, 'SV Clinic'), pending(2, 'ST Clinic')],
            canManage: (branch: string | null) => branch === 'SV Clinic',
        });

        expect(actionButtons(wrapper, 0).every((b) => b.attributes('disabled') === undefined)).toBe(true);
        expect(actionButtons(wrapper, 1).every((b) => b.attributes('disabled') !== undefined)).toBe(true);
        expect(wrapper.text()).toContain("View only: you can't manage this branch's appointments.");
        expect(wrapper.text().match(/View only/g)).toHaveLength(1);
    });

    it('keeps every action live when no restriction is passed', () => {
        const wrapper = mountPanel({ pendingRequests: [pending(1, 'ST Clinic')] });

        expect(actionButtons(wrapper, 0).every((b) => b.attributes('disabled') === undefined)).toBe(true);
        expect(wrapper.text()).not.toContain('View only');
    });

    it('disables only Reschedule, with a reason, when no slot can be offered', () => {
        const wrapper = mountPanel({
            pendingRequests: [pending(1, 'ST Clinic')],
            canOfferSlot: false,
        });
        const [approve, reschedule, reject] = actionButtons(wrapper, 0);

        expect(approve.attributes('disabled')).toBeUndefined();
        expect(reject.attributes('disabled')).toBeUndefined();
        expect(reschedule.attributes('disabled')).toBeDefined();
        expect(reschedule.attributes('title')).toContain('No open slots available');
    });

    it('emits approve, reschedule and reject with the request id', async () => {
        const wrapper = mountPanel({ pendingRequests: [pending(7, 'ST Clinic')] });
        const [approve, reschedule, reject] = actionButtons(wrapper, 0);

        await approve.trigger('click');
        await reschedule.trigger('click');
        await reject.trigger('click');

        expect(wrapper.emitted('approve')).toEqual([[7]]);
        expect(wrapper.emitted('reschedule')).toEqual([[7]]);
        expect(wrapper.emitted('reject')).toEqual([[7]]);
    });
});

describe('RequestsPanel pending rows', () => {
    it('shows the booked time, ID, branch, service and when it was requested', () => {
        const text = mountPanel({ pendingRequests: [pending(1, 'ST Clinic')] }).text();

        expect(text).toContain('Patient 1');
        expect(text).toContain('Nov 3, 09:00 AM');
        expect(text).toContain('2026001');
        expect(text).toContain('ST Clinic');
        expect(text).toContain('Dental prophylaxis (Cleaning)');
        expect(text).toContain('Requested');
        expect(text).toContain('Nov 2, 03:14 PM');
    });

    it('drops the web portal label and the status pill', () => {
        const text = mountPanel({ pendingRequests: [pending(1, 'ST Clinic')] }).text();

        expect(text.toLowerCase()).not.toContain('web portal request');
        expect(text).not.toContain('PENDING');
    });

    it('does not show reason, complaint or notes', () => {
        const text = mountPanel({
            pendingRequests: [pending(1, 'ST Clinic', { reason: 'Sore throat', chief_complaint: 'Fever' })],
        }).text();

        expect(text).not.toContain('Sore throat');
        expect(text).not.toContain('Fever');
    });

    it('omits "Requested" when the request time is not known', () => {
        const text = mountPanel({
            pendingRequests: [pending(1, 'ST Clinic', { created_at: null })],
        }).text();

        expect(text).not.toContain('Requested');
    });
});

describe('RequestsPanel toggle', () => {
    it('starts on Pending with a count badge, and Rejected has none', () => {
        const wrapper = mountPanel({
            pendingRequests: [pending(1, 'ST Clinic'), pending(2, 'ST Clinic')],
            rejectedRequests: [rejected(3)],
        });

        expect(tab(wrapper, 'Pending').attributes('aria-selected')).toBe('true');
        expect(tab(wrapper, 'Rejected').attributes('aria-selected')).toBe('false');
        expect(tab(wrapper, 'Pending').text()).toContain('2');
        expect(tab(wrapper, 'Rejected').text()).toBe('Rejected');
        expect(wrapper.text()).toContain('Pending Online Requests');
        expect(wrapper.text()).toContain('2 waiting');
    });

    it('switches to Rejected with its own header and pill', async () => {
        const wrapper = mountPanel({
            pendingRequests: [pending(1, 'ST Clinic')],
            rejectedRequests: [rejected(3), rejected(4)],
        });

        await tab(wrapper, 'Rejected').trigger('click');

        expect(tab(wrapper, 'Rejected').attributes('aria-selected')).toBe('true');
        expect(wrapper.text()).toContain('Rejected Requests');
        expect(wrapper.text()).toContain('2 this month');
        expect(wrapper.text()).toContain(
            'Rejected this month. These patients were notified with the staff remark.',
        );
        expect(wrapper.text()).not.toContain('Patient 1');
    });

    it('is keyboard operable with the arrow keys and keeps one tab stop', async () => {
        const wrapper = mountPanel({ pendingRequests: [pending(1, 'ST Clinic')] });

        expect(tab(wrapper, 'Pending').attributes('tabindex')).toBe('0');
        expect(tab(wrapper, 'Rejected').attributes('tabindex')).toBe('-1');

        await tab(wrapper, 'Pending').trigger('keydown', { key: 'ArrowRight' });

        expect(tab(wrapper, 'Rejected').attributes('aria-selected')).toBe('true');
        expect(tab(wrapper, 'Rejected').attributes('tabindex')).toBe('0');
    });

    it('gives each tab a 44px target', () => {
        const wrapper = mountPanel();
        for (const t of wrapper.findAll('[role="tab"]')) {
            expect(t.classes()).toContain('min-h-[44px]');
        }
    });
});

describe('RequestsPanel rejected rows', () => {
    const open = async (rows: unknown[]) => {
        const wrapper = mountPanel({ rejectedRequests: rows });
        await tab(wrapper, 'Rejected').trigger('click');
        return wrapper;
    };

    it('shows the staff remark in a neutral box and who rejected it', async () => {
        const wrapper = await open([rejected(3)]);

        expect(wrapper.text()).toContain('Staff remark');
        expect(wrapper.text()).toContain('Fully booked that day.');
        expect(wrapper.text()).toContain('Rejected by Dr. Reyes');

        const remark = wrapper.find('.bg-\\[\\#FBFBFB\\]');
        expect(remark.exists()).toBe(true);
        expect(remark.html()).not.toMatch(/rose|red-/);
        expect(remark.html()).toContain('text-[#5E5E5E]');
    });

    it('hides the "Rejected by" line when the name is unknown', async () => {
        const wrapper = await open([rejected(3, { rejected_by_name: null })]);

        expect(wrapper.text()).not.toContain('Rejected by');
    });

    it('says so when a rejected request has no remark', async () => {
        const wrapper = await open([rejected(3, { rejection_note: null })]);

        expect(wrapper.text()).toContain('No remark provided.');
    });

    it('shows an empty message when nothing was rejected this month', async () => {
        const wrapper = await open([]);

        expect(wrapper.text()).toContain('No rejected requests this month.');
    });
});

describe('RequestsPanel empty state', () => {
    it('explains that no pending requests are waiting and where new ones appear', () => {
        const wrapper = mountPanel();

        expect(wrapper.text()).toContain('There are no pending online requests at the moment.');
        expect(wrapper.text()).toContain('New requests from the patient portal will appear here.');
        expect(wrapper.text()).toContain('0 waiting');

        const circle = wrapper.find('.bg-\\[\\#FFFBEB\\]');
        expect(circle.classes()).toContain('h-14');
        expect(circle.classes()).toContain('w-14');
        expect(circle.classes()).not.toContain('border');
    });
});

describe('RequestsPanel scrolling', () => {
    it('scrolls the list inside the card instead of growing it', () => {
        const wrapper = mountPanel({ pendingRequests: [pending(1, 'ST Clinic')] });
        const section = wrapper.get('section');
        const scroller = wrapper.get('[role="tabpanel"] > div');

        expect(section.classes()).toEqual(expect.arrayContaining(['h-full', 'min-h-0', 'flex-col']));
        expect(scroller.classes()).toContain('overflow-y-auto');
        expect(wrapper.get('[role="tabpanel"]').classes()).toContain('min-h-0');
    });
});
