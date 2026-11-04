<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

export type RequestItem = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    rejection_note: string | null;
    /** When the patient made the request (ISO 8601). */
    created_at?: string | null;
    /** Staff only: who rejected it. Null when unknown. */
    rejected_by_name?: string | null;
};

// One right-hand card for the Master Schedule with a Pending / Rejected
// toggle. It replaces the two stacked cards (PendingRequestsSidebar and
// RejectedRequestsList) so both share one card and one height: the card is
// as tall as the calendar and the list scrolls inside it.
const props = withDefaults(
    defineProps<{
        pendingRequests: RequestItem[];
        rejectedRequests?: RequestItem[];
        approvingId?: number | null;
        // False when the clinic calendar has no open, unbooked, future slot.
        // Rescheduling means offering the patient a specific time, so with
        // nothing to offer the action is unavailable rather than a dead end.
        canOfferSlot?: boolean;
        // Whether a request's branch may be changed by this staff member; the
        // list can mix branches. The endpoints enforce it regardless.
        canManage?: (branch: string | null) => boolean;
    }>(),
    {
        rejectedRequests: () => [],
        approvingId: null,
        canOfferSlot: true,
        canManage: () => true,
    },
);

const emit = defineEmits<{
    approve: [id: number];
    reject: [id: number];
    reschedule: [id: number];
}>();

const VIEW_ONLY_HINT = "View only: you can't manage this branch's appointments.";

type Tab = 'pending' | 'rejected';
const TABS: { key: Tab; label: string }[] = [
    { key: 'pending', label: 'Pending' },
    { key: 'rejected', label: 'Rejected' },
];

const active = ref<Tab>('pending');
const tabButtons = ref<HTMLButtonElement[]>([]);

function selectTab(tab: Tab, focus = false) {
    active.value = tab;
    if (focus) {
        nextTick(() => tabButtons.value[TABS.findIndex((t) => t.key === tab)]?.focus());
    }
}

// Arrow keys move between the two tabs, as in a standard tablist.
function onTabKeydown(event: KeyboardEvent, index: number) {
    const keys: Record<string, number> = {
        ArrowRight: index + 1,
        ArrowDown: index + 1,
        ArrowLeft: index - 1,
        ArrowUp: index - 1,
        Home: 0,
        End: TABS.length - 1,
    };
    if (!(event.key in keys)) return;
    event.preventDefault();
    selectTab(TABS[(keys[event.key] + TABS.length) % TABS.length].key, true);
}

const pendingCount = computed(() => props.pendingRequests.length);
const rejectedCount = computed(() => props.rejectedRequests.length);

const formatDateTime = (value: string | null | undefined) => {
    if (!value) {
        return 'TBA';
    }

    // The clinic's local time is what is stored, so ignore any offset.
    const normalized = value.includes('T')
        ? value.replace('T', ' ').slice(0, 19)
        : value.slice(0, 19);
    const [datePart, timePart] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute] = (timePart ?? '00:00').split(':').map(Number);
    const date = new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0);

    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const serviceLabel = (type: string | null) =>
    type ? appointmentTypeLabel(type) : 'Service not given';

// Soft fade at the bottom edge while more rows are below.
const list = ref<HTMLElement | null>(null);
const moreBelow = ref(false);

function updateFade() {
    const el = list.value;
    moreBelow.value = !!el && el.scrollHeight - el.scrollTop - el.clientHeight > 4;
}

onMounted(updateFade);
watch(
    [active, pendingCount, rejectedCount],
    () => nextTick(updateFade),
);

const actionBase =
    'inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-lg border px-4 text-[13px] font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60';
</script>

<template>
    <section
        class="flex h-full min-h-0 flex-col rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
        aria-label="Appointment requests"
    >
        <!-- Pending / Rejected toggle -->
        <div
            role="tablist"
            aria-label="Appointment requests"
            class="grid shrink-0 grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1"
        >
            <button
                v-for="(tab, index) in TABS"
                :id="`requests-tab-${tab.key}`"
                :key="tab.key"
                :ref="(el) => (tabButtons[index] = el as HTMLButtonElement)"
                type="button"
                role="tab"
                :aria-selected="active === tab.key"
                aria-controls="requests-tabpanel"
                :tabindex="active === tab.key ? 0 : -1"
                :class="[
                    'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md px-3 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                    active === tab.key
                        ? 'bg-white text-slate-900 shadow-sm'
                        : 'text-slate-600 hover:text-slate-900',
                ]"
                @click="selectTab(tab.key)"
                @keydown="onTabKeydown($event, index)"
            >
                {{ tab.label }}
                <span
                    v-if="tab.key === 'pending'"
                    class="rounded-full bg-[#FEF3C7] px-2 py-0.5 text-xs font-bold text-[#92400E]"
                >
                    {{ pendingCount }}<span class="sr-only"> pending</span>
                </span>
            </button>
        </div>

        <!-- Section header -->
        <div class="mt-4 flex shrink-0 items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-[#18181B]">
                    {{ active === 'pending' ? 'Pending Online Requests' : 'Rejected Requests' }}
                </h2>
                <p class="mt-0.5 text-xs text-slate-600">
                    {{
                        active === 'pending'
                            ? 'From patient portal (live data)'
                            : 'Rejected this month. These patients were notified with the staff remark.'
                    }}
                </p>
            </div>
            <span
                v-if="active === 'pending'"
                class="shrink-0 rounded-full bg-[#FEF3C7] px-3 py-1 text-xs font-bold text-[#92400E]"
            >
                {{ pendingCount }} waiting
            </span>
            <span
                v-else
                class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700"
            >
                {{ rejectedCount }} this month
            </span>
        </div>

        <!-- List: scrolls inside the card, never grows it -->
        <div
            id="requests-tabpanel"
            role="tabpanel"
            :aria-labelledby="`requests-tab-${active}`"
            class="relative mt-3 min-h-0 flex-1"
        >
            <div
                ref="list"
                class="h-full max-h-[420px] overflow-y-auto pr-1 lg:max-h-none"
                tabindex="0"
                @scroll="updateFade"
            >
                <!-- Pending -->
                <template v-if="active === 'pending'">
                    <div
                        v-if="pendingRequests.length === 0"
                        class="flex h-full flex-col items-center justify-center px-4 py-8 text-center"
                    >
                        <span
                            class="flex h-14 w-14 items-center justify-center rounded-full bg-[#FFFBEB]"
                            aria-hidden="true"
                        >
                            <AppIcon name="hourglass" class="h-6 w-6 text-[#B45309]" />
                        </span>
                        <p class="mt-3 text-sm font-semibold text-slate-800">
                            There are no pending online requests at the moment.
                        </p>
                        <p class="mt-1 text-xs text-slate-600">
                            New requests from the patient portal will appear here.
                        </p>
                    </div>

                    <ul v-else class="divide-y divide-[#E2E8F0]">
                        <li v-for="request in pendingRequests" :key="request.id" class="py-3">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm font-bold text-slate-900">
                                    {{ request.full_name || 'Unnamed Patient' }}
                                </p>
                                <p class="shrink-0 text-sm text-slate-700">
                                    {{ formatDateTime(request.scheduled_at) }}
                                </p>
                            </div>
                            <p class="mt-1 text-xs text-slate-600">
                                {{ request.id_number || 'No ID provided' }}
                                <span aria-hidden="true"> · </span
                                >{{ request.clinic_branch || 'Unassigned branch' }}
                            </p>
                            <p class="mt-1 text-xs text-slate-600">
                                {{ serviceLabel(request.appointment_type) }}
                                <template v-if="request.created_at">
                                    <span aria-hidden="true"> · </span>Requested
                                    {{ formatDateTime(request.created_at) }}
                                </template>
                            </p>
                            <p
                                v-if="!canManage(request.clinic_branch)"
                                class="mt-2 text-xs text-slate-600"
                            >
                                {{ VIEW_ONLY_HINT }}
                            </p>
                            <div
                                data-testid="request-actions"
                                class="mt-3 flex flex-wrap items-center gap-2"
                            >
                                <button
                                    type="button"
                                    :class="[actionBase, 'border-[#047857] bg-[#047857] text-white hover:bg-[#065F46]']"
                                    :disabled="approvingId === request.id || !canManage(request.clinic_branch)"
                                    :title="canManage(request.clinic_branch) ? undefined : VIEW_ONLY_HINT"
                                    @click="emit('approve', request.id)"
                                >
                                    <span
                                        v-if="approvingId === request.id"
                                        class="h-3 w-3 animate-spin rounded-full border-2 border-white/70 border-t-transparent"
                                    ></span>
                                    {{ approvingId === request.id ? 'Approving…' : 'Approve' }}
                                </button>
                                <button
                                    type="button"
                                    :class="[actionBase, 'border-[#666666] bg-[#F9F9F9] text-[#6C6C6C] hover:bg-slate-100']"
                                    :disabled="approvingId === request.id || !canOfferSlot || !canManage(request.clinic_branch)"
                                    :title="
                                        !canManage(request.clinic_branch)
                                            ? VIEW_ONLY_HINT
                                            : canOfferSlot
                                              ? undefined
                                              : 'No open slots available to offer. Open a slot on the calendar first.'
                                    "
                                    @click="emit('reschedule', request.id)"
                                >
                                    Reschedule
                                </button>
                                <button
                                    type="button"
                                    :class="[actionBase, 'border-[#FECDD3] bg-[#FFF1F2] text-[#BE123C] hover:bg-rose-100']"
                                    :disabled="approvingId === request.id || !canManage(request.clinic_branch)"
                                    :title="canManage(request.clinic_branch) ? undefined : VIEW_ONLY_HINT"
                                    @click="emit('reject', request.id)"
                                >
                                    Reject
                                </button>
                            </div>
                        </li>
                    </ul>
                </template>

                <!-- Rejected -->
                <template v-else>
                    <p
                        v-if="rejectedRequests.length === 0"
                        class="px-4 py-8 text-center text-sm text-slate-600"
                    >
                        No rejected requests this month.
                    </p>

                    <ul v-else class="divide-y divide-[#E2E8F0]">
                        <li v-for="request in rejectedRequests" :key="request.id" class="py-3">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm font-bold text-slate-900">
                                    {{ request.full_name || 'Unnamed Patient' }}
                                </p>
                                <p class="shrink-0 text-sm text-slate-700">
                                    {{ formatDateTime(request.scheduled_at) }}
                                </p>
                            </div>
                            <div class="mt-2 rounded-lg bg-[#FBFBFB] p-3">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-[#424242]">
                                    Staff remark
                                </p>
                                <p class="mt-1 text-sm text-[#5E5E5E]">
                                    {{ request.rejection_note || 'No remark provided.' }}
                                </p>
                            </div>
                            <p v-if="request.rejected_by_name" class="mt-2 text-xs text-slate-600">
                                Rejected by {{ request.rejected_by_name }}
                            </p>
                        </li>
                    </ul>
                </template>
            </div>

            <div
                v-show="moreBelow"
                class="pointer-events-none absolute inset-x-0 bottom-0 h-10 bg-gradient-to-t from-white to-transparent"
                aria-hidden="true"
            ></div>
        </div>
    </section>
</template>
