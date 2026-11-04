<script setup lang="ts">
import MetricCard from '@/Components/Analytics/MetricCard.vue';
import type { MetricGlyphName } from '@/Components/Analytics/MetricGlyph.vue';
import ClinicTrafficStatusCard, {
    type TrafficStatus,
} from '@/Components/ClinicTrafficStatusCard.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PendingRequestsSidebar from '@/Components/PendingRequestsSidebar.vue';
import RejectedRequestsList from '@/Components/RejectedRequestsList.vue';
import WeeklyCalendarGrid from '@/Components/WeeklyCalendarGrid.vue';
import { useClinicApi } from '@/composables/useClinicApi';
import { useToast } from '@/composables/useToast';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type ScheduleSummary = {
    pendingRequests: number;
    upcomingAppointments: number;
    rejectedRequests: number;
    approvedRequests: number;
};

type RequestItem = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    rejection_note: string | null;
};

const props = defineProps<{
    summary: ScheduleSummary;
    pendingRequests: RequestItem[];
    rejectedRequests: RequestItem[];
    currentStaff: {
        name: string | null;
        employee_id: string | null;
    };
    clinicBranch: string | null;
    canToggleBranch: boolean;
    /** Server-derived: whether the branch in view may be changed, not just seen. */
    canManageBranch: boolean;
    staffBranch: string | null;
    canManageOtherBranches: boolean;
    availableBranches: string[];
    trafficStatus: TrafficStatus | null;
}>();

/** Per-request counterpart of canManageBranch for the sidebar, which can list
 *  several branches. Mirrors PermissionResolver::canManageBranch(); the
 *  endpoints enforce it regardless. */
const canManageRequestBranch = (branch: string | null): boolean =>
    props.staffBranch === null ||
    (branch !== null &&
        (branch === props.staffBranch || props.canManageOtherBranches));

/** The five key-figure cards. Colors and icons are the Master Schedule's own;
 *  the period chip says which window each figure counts (see
 *  ClinicScheduleSnapshot). */
type KeyFigure = {
    key: keyof ScheduleSummary;
    label: string;
    note: string;
    period?: string;
    cardBg: string;
    cardBorder: string;
    iconColor: string;
    glyph: MetricGlyphName;
    infoLabel: string;
    info: string;
};

const KEY_FIGURES: KeyFigure[] = [
    {
        key: 'pendingRequests',
        label: 'Pending Requests',
        note: 'Online queue',
        cardBg: 'bg-[#FFFBEB]',
        cardBorder: 'border-[#FCD34D]',
        iconColor: 'text-[#B45309]/[0.22]',
        glyph: 'hourglass',
        infoLabel: 'About pending requests',
        info: 'Online requests from the patient portal that are still waiting for staff to approve, reschedule or reject, whatever their appointment date.',
    },
    {
        key: 'upcomingAppointments',
        label: 'Upcoming Appointments',
        note: 'Soon',
        period: 'This Week',
        cardBg: 'bg-[#EEF0FA]',
        cardBorder: 'border-[#8590D3]',
        iconColor: 'text-[#000080]/[0.22]',
        glyph: 'calendar',
        infoLabel: 'About upcoming appointments',
        info: 'Appointments from today through Friday of this week, Monday to Friday only, cancelled ones excluded. On a Saturday or Sunday it counts the coming Monday to Friday.',
    },
    {
        key: 'rejectedRequests',
        label: 'Rejected Requests',
        note: 'Staff remarks',
        period: 'This Month',
        cardBg: 'bg-[#FEF2F2]',
        cardBorder: 'border-[#FCA5A5]',
        iconColor: 'text-[#B91C1C]/[0.22]',
        glyph: 'no-symbol',
        infoLabel: 'About rejected requests',
        info: 'Requests rejected this calendar month. The count keeps growing through the month and starts again on the 1st.',
    },
    {
        key: 'approvedRequests',
        label: 'Approved Requests',
        note: 'Confirmed',
        period: 'This Month',
        cardBg: 'bg-[#F0FDF4]',
        cardBorder: 'border-[#86EFAC]',
        iconColor: 'text-[#15803D]/[0.22]',
        glyph: 'users',
        infoLabel: 'About approved requests',
        info: 'Approved appointments scheduled in this calendar month. The count keeps growing through the month and starts again on the 1st.',
    },
];

/** The branch currently in view. Scoped staff are always pinned to their own; only
 *  global-access staff (canToggleBranch) can move this via selectBranch(). */
const selectedBranch = ref<string>(props.clinicBranch ?? '');

/** Where the key figures come from, shown in each card's info popover. */
const figureSource = computed(
    () =>
        `Online appointment requests and the clinic schedule, ${selectedBranch.value || 'all branches'}, updated live`,
);

/** Live copy of Inertia props — updated via snapshot API (poll + after approve/reject). */
const summaryLive = ref<ScheduleSummary>({ ...props.summary });
const pendingRequestsLive = ref<RequestItem[]>([...props.pendingRequests]);
const rejectedRequestsLive = ref<RequestItem[]>([...props.rejectedRequests]);
const rescheduledRequestsLive = ref<RequestItem[]>([]);
const lastSnapshotLabel = ref<string>(
    new Date().toLocaleTimeString(undefined, {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    }),
);

/** Re-synced whenever the branch changes (a fresh Inertia prop for the new
 *  branch's status), and updated directly from the server's response when
 *  the current viewer sets a new status themselves. */
const trafficStatusLive = ref<TrafficStatus | null>(props.trafficStatus);
watch(
    () => props.trafficStatus,
    (t) => {
        trafficStatusLive.value = t;
    },
);

function onTrafficStatusChanged(updated: TrafficStatus) {
    trafficStatusLive.value = updated;
}

watch(
    () => props.summary,
    (s) => {
        summaryLive.value = { ...s };
    },
    { deep: true },
);
watch(
    () => props.pendingRequests,
    (p) => {
        pendingRequestsLive.value = [...p];
    },
    { deep: true },
);
watch(
    () => props.rejectedRequests,
    (r) => {
        rejectedRequestsLive.value = [...r];
    },
    { deep: true },
);

const SCHEDULE_SNAPSHOT_POLL_MS = 20000;

async function refreshScheduleSnapshot() {
    try {
        const res = await fetch(
            route(
                'clinic.schedule.snapshot',
                selectedBranch.value ? { branch: selectedBranch.value } : {},
            ),
            {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        if (!res.ok) return;
        const data = (await res.json()) as {
            summary: ScheduleSummary;
            pendingRequests: RequestItem[];
            rejectedRequests: RequestItem[];
            rescheduledRequests: RequestItem[];
        };
        summaryLive.value = data.summary;
        pendingRequestsLive.value = data.pendingRequests;
        rejectedRequestsLive.value = data.rejectedRequests;
        rescheduledRequestsLive.value = data.rescheduledRequests ?? [];
        lastSnapshotLabel.value = new Date().toLocaleTimeString(undefined, {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });
    } catch {
        /* keep last good data */
    }
}

let schedulePollTimer: ReturnType<typeof setInterval> | null = null;
let scheduleFocusDebounce: ReturnType<typeof setTimeout> | null = null;

function onScheduleVisibilityChange() {
    if (document.visibilityState === 'visible') void refreshScheduleSnapshot();
}

function onScheduleWindowFocus() {
    if (scheduleFocusDebounce) clearTimeout(scheduleFocusDebounce);
    scheduleFocusDebounce = setTimeout(() => {
        if (document.visibilityState === 'visible')
            void refreshScheduleSnapshot();
    }, 300);
}

const TRAFFIC_STATUS_POLL_MS = 15000;

let trafficPollTimer: ReturnType<typeof setInterval> | null = null;
let trafficAbortController: AbortController | null = null;

/** True if `candidate` reflects a state at least as recent as `current` —
 *  guards against a slow poll response landing after a newer update (either
 *  this viewer's own change, or a branch-prop refresh) has already applied. */
function isAtLeastAsRecent(
    candidate: TrafficStatus | null,
    current: TrafficStatus | null,
): boolean {
    if (!candidate) return false;
    if (!current) return true;

    const toTime = (value: string | null) =>
        value ? new Date(value.replace(' ', 'T')).getTime() : 0;

    return toTime(candidate.updatedAt) >= toTime(current.updatedAt);
}

async function refreshTrafficStatus() {
    trafficAbortController?.abort();
    trafficAbortController = new AbortController();

    try {
        const res = await fetch(
            route(
                'clinic.traffic-status.show',
                selectedBranch.value ? { branch: selectedBranch.value } : {},
            ),
            {
                signal: trafficAbortController.signal,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        if (!res.ok) return;

        const data = (await res.json()) as {
            trafficStatus: TrafficStatus | null;
        };
        if (isAtLeastAsRecent(data.trafficStatus, trafficStatusLive.value)) {
            trafficStatusLive.value = data.trafficStatus;
        }
    } catch (e: unknown) {
        if (e instanceof Error && e.name === 'AbortError') return;
        /* keep last good data */
    }
}

function onTrafficVisibilityChange() {
    if (document.visibilityState === 'visible') void refreshTrafficStatus();
}

// Composable for API calls
const {
    availabilities,
    loadAvailabilities,
    updateSlotAvailability,
    rejectAppointment,
    rescheduleAppointment,
    approveAppointment,
    saveManageSelections,
} = useClinicApi(() => selectedBranch.value);

// Toast feedback
const { success: toastSuccess, error: toastError } = useToast();

// Calendar state for master schedule availability
const currentMonth = ref(
    new Date(new Date().getFullYear(), new Date().getMonth(), 1),
);

const toYmd = (d: Date) => {
    const year = d.getFullYear();
    const month = `${d.getMonth() + 1}`.padStart(2, '0');
    const day = `${d.getDate()}`.padStart(2, '0');
    return `${year}-${month}-${day}`;
};

// Single availability request covering both the visible work week and the
// current calendar month. Re-run after offering a slot, so the offer's hold
// shows up immediately in the operator's own slot list.
const reloadAvailabilityWindow = async () => {
    const startWeek = new Date(currentWeekStart.value);
    const endWeek = new Date(startWeek);
    endWeek.setDate(startWeek.getDate() + 4);
    const startMonth = new Date(
        currentMonth.value.getFullYear(),
        currentMonth.value.getMonth(),
        1,
    );
    const endMonth = new Date(
        currentMonth.value.getFullYear(),
        currentMonth.value.getMonth() + 1,
        0,
    );
    const startLoad = startWeek < startMonth ? startWeek : startMonth;
    const endLoad = endWeek > endMonth ? endWeek : endMonth;

    const ok = await loadAvailabilities(toYmd(startLoad), toYmd(endLoad));
    if (!ok) toastError('Could not load clinic availability.');
};

/** Global-access staff switch branches; reflected in the URL via an Inertia visit so
 *  the server stays the single source of truth for what "current branch" means. */
function selectBranch(branch: string) {
    if (!props.canToggleBranch || branch === selectedBranch.value) return;
    router.get(
        route('clinic.master.schedule'),
        { branch },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

// availabilities are fetched client-side (not an Inertia prop), so a branch switch
// needs an explicit reload once the server round-trip lands and clinicBranch changes.
// Cleared here first — Inertia can keep this component instance alive across
// navigations (preserveState), so without this, the grid would briefly (or, if the
// reload fails, indefinitely) keep rendering the previous branch's slots under the
// new branch's header.
watch(
    () => props.clinicBranch,
    (b) => {
        selectedBranch.value = b ?? '';
        availabilities.value = {};
        void reloadAvailabilityWindow();
    },
);

onMounted(() => {
    // Always reset week start on mount (Inertia can keep component state between navigations).
    currentWeekStart.value = getBusinessWeekStart(new Date());
    availabilities.value = {};

    void reloadAvailabilityWindow();

    schedulePollTimer = setInterval(() => {
        if (document.visibilityState === 'visible')
            void refreshScheduleSnapshot();
    }, SCHEDULE_SNAPSHOT_POLL_MS);
    document.addEventListener('visibilitychange', onScheduleVisibilityChange);
    window.addEventListener('focus', onScheduleWindowFocus);

    trafficPollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') void refreshTrafficStatus();
    }, TRAFFIC_STATUS_POLL_MS);
    document.addEventListener('visibilitychange', onTrafficVisibilityChange);
});

onUnmounted(() => {
    if (schedulePollTimer !== null) clearInterval(schedulePollTimer);
    document.removeEventListener(
        'visibilitychange',
        onScheduleVisibilityChange,
    );
    window.removeEventListener('focus', onScheduleWindowFocus);
    if (scheduleFocusDebounce) clearTimeout(scheduleFocusDebounce);

    if (trafficPollTimer !== null) clearInterval(trafficPollTimer);
    document.removeEventListener('visibilitychange', onTrafficVisibilityChange);
    trafficAbortController?.abort();
});

// Week navigation and manage mode
const currentWeekStart = ref<Date>(getBusinessWeekStart(new Date()));
const manageMode = ref(false);
const selectedSlots = ref<Record<string, Record<string, 'open' | 'close'>>>({});
const isSaving = ref(false);

function getBusinessWeekStart(d: Date) {
    const date = new Date(d);
    date.setHours(0, 0, 0, 0);

    // If today is Sat/Sun, show the upcoming Mon–Fri workweek.
    const day = date.getDay(); // 0=Sun, 6=Sat
    if (day === 0) {
        // Sunday -> next Monday
        date.setDate(date.getDate() + 1);
        return date;
    }
    if (day === 6) {
        // Saturday -> next Monday
        date.setDate(date.getDate() + 2);
        return date;
    }

    // Monday–Friday: return Monday of current week
    const diff = (day === 0 ? -6 : 1) - day;
    date.setDate(date.getDate() + diff);
    return date;
}

const currentWeekDays = computed(() => {
    const start = new Date(currentWeekStart.value);
    const days: Date[] = [];
    for (let i = 0; i < 5; i++) {
        const d = new Date(start);
        d.setDate(start.getDate() + i);
        days.push(d);
    }
    return days;
});

const changeWeek = (delta: number) => {
    if (delta === 0) {
        currentWeekStart.value = getBusinessWeekStart(new Date());
    } else {
        const current = new Date(currentWeekStart.value);
        current.setDate(current.getDate() + delta * 7);
        currentWeekStart.value = current;
    }
    const start = new Date(currentWeekStart.value);
    const end = new Date(start);
    end.setDate(start.getDate() + 4);
    void loadAvailabilities(toYmd(start), toYmd(end));
};

const toggleSlot = async (dateKey: string, time: string) => {
    if (manageMode.value) {
        const currentSelection = selectedSlots.value[dateKey]?.[time];
        const isOpen = availabilities.value[dateKey]?.slots?.[time]?.open;
        if (!selectedSlots.value[dateKey]) {
            selectedSlots.value[dateKey] = {};
        }

        if (!currentSelection) {
            selectedSlots.value[dateKey][time] = isOpen ? 'close' : 'open';
        } else {
            delete selectedSlots.value[dateKey][time];
        }
        return;
    }

    if (!selectedBranch.value) {
        toastError('Select a Clinic Satellite first.');
        return;
    }

    await updateSlotAvailability(dateKey, time, currentWeekStart.value, [
        '09:00',
        '11:00',
        '13:00',
        '15:00',
    ]);
    await refreshScheduleSnapshot();
};

const toggleManageMode = () => {
    manageMode.value = !manageMode.value;
    selectedSlots.value = {};
};

const cancelManage = () => {
    manageMode.value = false;
    selectedSlots.value = {};
};

const saveManageSelectionsHandler = async () => {
    if (Object.keys(selectedSlots.value).length === 0) {
        manageMode.value = false;
        return;
    }

    const hasClosingSlots = Object.values(selectedSlots.value).some((day) =>
        Object.values(day).some((val) => val === 'close'),
    );

    if (hasClosingSlots) {
        // Count affected pending appointments across the closed slots
        const closingDateTimes = new Set<string>();
        for (const [date, slots] of Object.entries(selectedSlots.value)) {
            for (const [time, action] of Object.entries(slots)) {
                if (action === 'close') {
                    closingDateTimes.add(`${date} ${time}`);
                }
            }
        }

        const count = pendingRequestsLive.value.filter((req) => {
            if (!req.scheduled_at) return false;
            const normalized = req.scheduled_at.replace('T', ' ').slice(0, 16);
            return Array.from(closingDateTimes).some((cdt) =>
                normalized.startsWith(cdt.slice(0, 16)),
            );
        }).length;

        pendingCloseAffectedCount.value = count;
        activeCloseRemark.value = true;
        return;
    }

    await executeBulkSave(null);
};

const executeBulkSave = async (remark: string | null) => {
    isSaving.value = true;
    try {
        await saveManageSelections(selectedSlots.value, remark ?? undefined);
        toastSuccess('Bulk availability updated successfully.');
        selectedSlots.value = {};
        manageMode.value = false;
        activeCloseRemark.value = false;
        closeRemarkForm.reset();

        const start = new Date(currentWeekStart.value);
        const end = new Date(start);
        end.setDate(start.getDate() + 4);
        await loadAvailabilities(toYmd(start), toYmd(end));
        await refreshScheduleSnapshot();
    } catch (e: any) {
        toastError(e?.message || 'Failed to save bulk availability.');
    } finally {
        isSaving.value = false;
        isClosingSlots.value = false;
    }
};

const handleSingleApprove = async (id: number) => {
    const ok = await approveAppointment(id);
    if (ok) {
        toastSuccess('Appointment approved successfully.');
        await refreshScheduleSnapshot();
    } else {
        toastError('Failed to approve appointment.');
    }
};

const activeRejecting = ref<number | null>(null);
const isRejecting = ref(false);
const rejectForm = useForm({
    remark: '',
});

const handleReject = (id: number) => {
    activeRejecting.value = id;
    rejectForm.reset();
};

const handleSubmitRejection = async () => {
    if (!activeRejecting.value) return;
    if (!rejectForm.remark.trim()) {
        toastError('Rejection reason is required.');
        return;
    }

    isRejecting.value = true;
    const ok = await rejectAppointment(
        activeRejecting.value,
        rejectForm.remark,
    );
    isRejecting.value = false;

    if (ok) {
        toastSuccess('Appointment rejected and student notified.');
        activeRejecting.value = null;
        rejectForm.reset();
        await refreshScheduleSnapshot();
    } else {
        toastError('Failed to reject appointment.');
    }
};

const activeRescheduling = ref<number | null>(null);
const isRescheduling = ref(false);
const rescheduleForm = useForm({
    remark: '',
    proposed_scheduled_at: '',
});

/**
 * Open, unbooked, still-in-the-future slots the operator can actually offer.
 *
 * Rescheduling used to just tell the patient to go and find a slot themselves,
 * which is useless when there are none. The operator picks from this list, and
 * if it is empty there is nothing to offer and the action is not available.
 */
const offerableSlots = computed(() => {
    const now = new Date();
    const options: Array<{ value: string; label: string }> = [];

    for (const [dateKey, day] of Object.entries(availabilities.value)) {
        if (!day?.is_open || !day.slots) continue;

        for (const [time, slot] of Object.entries(day.slots)) {
            if (!slot?.open || slot.booked > 0) continue;

            const at = new Date(`${dateKey}T${time}:00`);
            if (at <= now) continue;

            options.push({
                value: `${dateKey} ${time}:00`,
                label:
                    at.toLocaleDateString(undefined, {
                        weekday: 'short',
                        month: 'short',
                        day: 'numeric',
                    }) +
                    ` at ${at.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })}`,
            });
        }
    }

    return options.sort((a, b) => a.value.localeCompare(b.value));
});

const hasOfferableSlot = computed(() => offerableSlots.value.length > 0);

const handleReschedule = (id: number) => {
    if (!hasOfferableSlot.value) {
        toastError(
            'No open slots available to offer. Open a slot on the calendar first.',
        );
        return;
    }

    activeRescheduling.value = id;
    rescheduleForm.reset();
    rescheduleForm.proposed_scheduled_at = offerableSlots.value[0]?.value ?? '';
};

const handleSubmitReschedule = async () => {
    if (!activeRescheduling.value) return;
    if (!rescheduleForm.remark.trim()) {
        toastError('Reschedule reason is required.');
        return;
    }
    if (!rescheduleForm.proposed_scheduled_at) {
        toastError('Pick the slot you are offering the patient.');
        return;
    }

    isRescheduling.value = true;
    const result = await rescheduleAppointment(
        activeRescheduling.value,
        rescheduleForm.remark,
        rescheduleForm.proposed_scheduled_at,
    );
    isRescheduling.value = false;

    if (result.ok) {
        toastSuccess(
            'Slot offered — the patient has been asked to accept or decline.',
        );
        activeRescheduling.value = null;
        rescheduleForm.reset();
        await refreshScheduleSnapshot();
        await reloadAvailabilityWindow();
    } else {
        toastError(result.message ?? 'Failed to offer a new slot.');
    }
};

// Bulk close modal state
const activeCloseRemark = ref(false);
const pendingCloseAffectedCount = ref(0);
const isClosingSlots = ref(false);
const closeRemarkForm = useForm({
    remark: 'Selected slot was closed by clinic staff.',
});

const handleSubmitCloseRemark = async () => {
    isClosingSlots.value = true;
    await executeBulkSave(closeRemarkForm.remark || null);
};
</script>

<template>
    <Head title="Master Schedule" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            Master Schedule
        </h1>
    </LayoutTeleport>

    <div class="py-6">
        <div class="px-4 sm:px-6 lg:px-8">
            <!-- 01 SCHEDULE METRICS / OVERVIEW -->
            <!-- Five equal key-figure cards, same grid as the Outbreak dashboard.
                 !min-h-[140px] overrides MetricCard's 121px so all five match
                 the traffic card and stretch to the tallest in the row. -->
            <section
                aria-label="Key figures"
                class="grid gap-3 md:grid-cols-2 xl:grid-cols-5"
            >
                <MetricCard
                    v-for="figure in KEY_FIGURES"
                    :key="figure.key"
                    class="!min-h-[140px]"
                    :label="figure.label"
                    :value="summaryLive[figure.key]"
                    :note="figure.note"
                    :period="figure.period"
                    :card-bg="figure.cardBg"
                    :card-border="figure.cardBorder"
                    :icon-color="figure.iconColor"
                    icon-box="-right-[5px] -top-[18px] h-[87px] w-[87px]"
                    :glyph="figure.glyph"
                    ink-color="#565A7A"
                    :source="figureSource"
                    :info-label="figure.infoLabel"
                    :info="figure.info"
                />
                <ClinicTrafficStatusCard
                    :traffic-status="trafficStatusLive"
                    :available-branches="props.availableBranches"
                    :can-toggle-branch="props.canToggleBranch"
                    @changed="onTrafficStatusChanged"
                    @view-branch="selectBranch"
                />
            </section>

            <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-3">
                <!-- 02 MASTER SCHEDULE GRID -->
                <div class="lg:col-span-2">
                    <WeeklyCalendarGrid
                        :week-days="currentWeekDays"
                        :availabilities="availabilities"
                        :manage-mode="manageMode"
                        :selected-slots="selectedSlots"
                        :is-saving="isSaving"
                        :can-toggle-branch="props.canToggleBranch"
                        :available-branches="props.availableBranches"
                        :selected-branch="selectedBranch"
                        :can-manage="props.canManageBranch"
                        @toggle-slot="toggleSlot"
                        @save-manage-selections="saveManageSelectionsHandler"
                        @cancel-manage="cancelManage"
                        @change-week="changeWeek"
                        @toggle-manage-mode="toggleManageMode"
                        @select-branch="selectBranch"
                    />
                </div>

                <!-- 03 PENDING APPOINTMENTS SIDEBAR -->
                <div class="space-y-4 lg:col-span-1">
                    <PendingRequestsSidebar
                        :pending-requests="pendingRequestsLive"
                        :can-offer-slot="hasOfferableSlot"
                        :can-manage="canManageRequestBranch"
                        @approve="handleSingleApprove"
                        @reject="handleReject"
                        @reschedule="handleReschedule"
                    />

                    <!-- Rejected requests overview -->
                    <RejectedRequestsList
                        :rejected-requests="rejectedRequestsLive"
                    />
                </div>
            </div>
        </div>

        <!-- Rejection remark dialog -->
        <ConfirmDialog
            :show="activeRejecting !== null"
            title="Reject this appointment?"
            message="The student is notified of the rejection and the slot is released for others to book. This cannot be undone."
            icon="x-circle"
            tone="warning"
            confirm-label="Send Rejection"
            cancel-label="Cancel"
            :processing="isRejecting"
            processing-label="Sending…"
            @confirm="handleSubmitRejection"
            @cancel="activeRejecting = null"
        >
            <label
                for="reject-reason"
                class="block text-sm font-medium text-slate-700"
                >Reason</label
            >
            <textarea
                id="reject-reason"
                v-model="rejectForm.remark"
                rows="4"
                class="mt-2 w-full rounded-md border border-slate-300 p-2"
                :disabled="isRejecting"
            ></textarea>
        </ConfirmDialog>

        <!-- Reschedule remark dialog -->
        <ConfirmDialog
            :show="activeRescheduling !== null"
            title="Offer a new slot?"
            message="The patient is asked to accept or decline the new slot, which is held for them until they answer."
            icon="exclamation-triangle"
            tone="warning"
            confirm-label="Offer this slot"
            cancel-label="Cancel"
            :processing="isRescheduling"
            processing-label="Sending…"
            @confirm="handleSubmitReschedule"
            @cancel="activeRescheduling = null"
        >
            <label
                for="proposed-slot"
                class="block text-sm font-medium text-slate-700"
                >New slot</label
            >
            <select
                id="proposed-slot"
                v-model="rescheduleForm.proposed_scheduled_at"
                class="mt-2 w-full rounded-md border border-slate-300 p-2 text-sm"
                :disabled="isRescheduling"
            >
                <option
                    v-for="slot in offerableSlots"
                    :key="slot.value"
                    :value="slot.value"
                >
                    {{ slot.label }}
                </option>
            </select>
            <p class="mt-1 text-xs text-slate-500">
                Only open slots with nothing booked in them are listed.
            </p>

            <label
                for="reschedule-remark"
                class="mt-4 block text-sm font-medium text-slate-700"
                >Remark</label
            >
            <textarea
                id="reschedule-remark"
                v-model="rescheduleForm.remark"
                rows="3"
                class="mt-2 w-full rounded-md border border-slate-300 p-2"
                :disabled="isRescheduling"
            ></textarea>
        </ConfirmDialog>

        <!-- Close slots with patient remark dialog -->
        <ConfirmDialog
            :show="activeCloseRemark"
            title="Close these slots?"
            :message="`${pendingCloseAffectedCount} appointment(s) in the selected slots will be rejected and the affected patients notified.`"
            icon="exclamation-triangle"
            tone="warning"
            confirm-label="Confirm & Close Slots"
            cancel-label="Cancel"
            :processing="isClosingSlots"
            processing-label="Saving…"
            @confirm="handleSubmitCloseRemark"
            @cancel="activeCloseRemark = false"
        >
            <label
                for="close-slot-remark"
                class="block text-sm font-medium text-slate-700"
                >Remark</label
            >
            <textarea
                id="close-slot-remark"
                v-model="closeRemarkForm.remark"
                rows="4"
                class="mt-2 w-full rounded-md border border-slate-300 p-2"
                :disabled="isClosingSlots"
            ></textarea>
        </ConfirmDialog>
    </div>
</template>
