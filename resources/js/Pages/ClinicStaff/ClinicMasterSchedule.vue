<script setup lang="ts">
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import ClinicTrafficStatusCard, {
    type TrafficStatus,
} from '@/Components/ClinicTrafficStatusCard.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ScheduleMetrics from '@/Components/ScheduleMetrics.vue';
import PendingRequestsSidebar from '@/Components/PendingRequestsSidebar.vue';
import RejectedRequestsList from '@/Components/RejectedRequestsList.vue';
import WeeklyCalendarGrid from '@/Components/WeeklyCalendarGrid.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useClinicApi } from '@/composables/useClinicApi';
import { useToast } from '@/composables/useToast';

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
    availableBranches: string[];
    trafficStatus: TrafficStatus | null;
}>();

/** The branch currently in view. Scoped staff are always pinned to their own; only
 *  global-access staff (canToggleBranch) can move this via selectBranch(). */
const selectedBranch = ref<string>(props.clinicBranch ?? '');

/** Live copy of Inertia props — updated via snapshot API (poll + after approve/reject). */
const summaryLive = ref<ScheduleSummary>({ ...props.summary });
const pendingRequestsLive = ref<RequestItem[]>([...props.pendingRequests]);
const rejectedRequestsLive = ref<RequestItem[]>([...props.rejectedRequests]);
const rescheduledRequestsLive = ref<RequestItem[]>([]);
const lastSnapshotLabel = ref<string>(
    new Date().toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit' })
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
    { deep: true }
);
watch(
    () => props.pendingRequests,
    (p) => {
        pendingRequestsLive.value = [...p];
    },
    { deep: true }
);
watch(
    () => props.rejectedRequests,
    (r) => {
        rejectedRequestsLive.value = [...r];
    },
    { deep: true }
);

const SCHEDULE_SNAPSHOT_POLL_MS = 20000;

async function refreshScheduleSnapshot() {
    try {
        const res = await fetch(route('clinic.schedule.snapshot', selectedBranch.value ? { branch: selectedBranch.value } : {}), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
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
        lastSnapshotLabel.value = new Date().toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit' });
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
        if (document.visibilityState === 'visible') void refreshScheduleSnapshot();
    }, 300);
}

const TRAFFIC_STATUS_POLL_MS = 15000;

let trafficPollTimer: ReturnType<typeof setInterval> | null = null;
let trafficAbortController: AbortController | null = null;

/** True if `candidate` reflects a state at least as recent as `current` —
 *  guards against a slow poll response landing after a newer update (either
 *  this viewer's own change, or a branch-prop refresh) has already applied. */
function isAtLeastAsRecent(candidate: TrafficStatus | null, current: TrafficStatus | null): boolean {
    if (!candidate) return false;
    if (!current) return true;

    const toTime = (value: string | null) => (value ? new Date(value.replace(' ', 'T')).getTime() : 0);

    return toTime(candidate.updatedAt) >= toTime(current.updatedAt);
}

async function refreshTrafficStatus() {
    trafficAbortController?.abort();
    trafficAbortController = new AbortController();

    try {
        const res = await fetch(
            route('clinic.traffic-status.show', selectedBranch.value ? { branch: selectedBranch.value } : {}),
            {
                signal: trafficAbortController.signal,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            },
        );
        if (!res.ok) return;

        const data = (await res.json()) as { trafficStatus: TrafficStatus | null };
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
const { availabilities, loadAvailabilities, updateSlotAvailability, rejectAppointment, rescheduleAppointment, approveAppointment, saveManageSelections } = useClinicApi(() => selectedBranch.value);

// Toast feedback
const { success: toastSuccess, error: toastError } = useToast();

// Calendar state for master schedule availability
const currentMonth = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));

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
    const startMonth = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
    const endMonth = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + 1, 0);
    const startLoad = startWeek < startMonth ? startWeek : startMonth;
    const endLoad = endWeek > endMonth ? endWeek : endMonth;

    const ok = await loadAvailabilities(toYmd(startLoad), toYmd(endLoad));
    if (!ok) toastError('Could not load clinic availability.');
};

/** Global-access staff switch branches; reflected in the URL via an Inertia visit so
 *  the server stays the single source of truth for what "current branch" means. */
function selectBranch(branch: string) {
    if (!props.canToggleBranch || branch === selectedBranch.value) return;
    router.get(route('clinic.master.schedule'), { branch }, { preserveState: true, preserveScroll: true, replace: true });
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
        if (document.visibilityState === 'visible') void refreshScheduleSnapshot();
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
    document.removeEventListener('visibilitychange', onScheduleVisibilityChange);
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

    await updateSlotAvailability(dateKey, time, currentWeekStart.value, ['09:00', '11:00', '13:00', '15:00']);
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
        Object.values(day).some((val) => val === 'close')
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
            return Array.from(closingDateTimes).some((cdt) => normalized.startsWith(cdt.slice(0, 16)));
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
    const ok = await rejectAppointment(activeRejecting.value, rejectForm.remark);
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
                label: at.toLocaleDateString(undefined, {
                    weekday: 'short',
                    month: 'short',
                    day: 'numeric',
                }) + ` at ${at.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })}`,
            });
        }
    }

    return options.sort((a, b) => a.value.localeCompare(b.value));
});

const hasOfferableSlot = computed(() => offerableSlots.value.length > 0);

const handleReschedule = (id: number) => {
    if (!hasOfferableSlot.value) {
        toastError('No open slots available to offer. Open a slot on the calendar first.');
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
        toastSuccess('Slot offered — the patient has been asked to accept or decline.');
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
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Master Schedule</h1>
    </LayoutTeleport>

    <div class="py-6">
        <div class="px-4 sm:px-6 lg:px-8">
            <!-- 01 SCHEDULE METRICS / OVERVIEW -->
            <div class="flex flex-col gap-4 xl:flex-row xl:items-stretch">
                <div class="xl:flex-1">
                    <ScheduleMetrics :summary="summaryLive" />
                </div>
                <div class="xl:w-80 xl:flex-none">
                    <ClinicTrafficStatusCard
                        class="h-full"
                        :traffic-status="trafficStatusLive"
                        :available-branches="props.availableBranches"
                        :can-toggle-branch="props.canToggleBranch"
                        @changed="onTrafficStatusChanged"
                        @view-branch="selectBranch"
                    />
                </div>
            </div>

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
                        @toggle-slot="toggleSlot"
                        @save-manage-selections="saveManageSelectionsHandler"
                        @cancel-manage="cancelManage"
                        @change-week="changeWeek"
                        @toggle-manage-mode="toggleManageMode"
                        @select-branch="selectBranch"
                    />
                </div>

                <!-- 03 PENDING APPOINTMENTS SIDEBAR -->
                <div class="lg:col-span-1 space-y-4">
                    <PendingRequestsSidebar
                        :pending-requests="pendingRequestsLive"
                        :can-offer-slot="hasOfferableSlot"
                        @approve="handleSingleApprove"
                        @reject="handleReject"
                        @reschedule="handleReschedule"
                    />

                    <!-- Rejected requests overview -->
                    <RejectedRequestsList :rejected-requests="rejectedRequestsLive" />
                </div>
            </div>
        </div>

        <!-- Rejection remark modal -->
        <div v-if="activeRejecting" class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 px-4 py-6">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Reject Appointment</h3>
                <p class="mt-1 text-sm text-slate-500">Provide a reason for rejecting this appointment request. The student will be notified.</p>

                <div class="mt-4">
                    <label class="block text-sm font-medium text-slate-700">Reason</label>
                    <textarea v-model="rejectForm.remark" rows="4" class="mt-2 w-full rounded-md border border-slate-300 p-2" :disabled="isRejecting"></textarea>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm disabled:opacity-50" :disabled="isRejecting" @click="activeRejecting = null">Cancel</button>
                    <button type="button" class="inline-flex items-center gap-2 rounded-md bg-rose-600 px-3 py-1.5 text-sm text-white disabled:opacity-70" :disabled="isRejecting" @click="handleSubmitRejection">
                        <span v-if="isRejecting" class="h-4 w-4 animate-spin rounded-full border-2 border-white/70 border-t-transparent"></span>
                        {{ isRejecting ? 'Sending...' : 'Send Rejection' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Reschedule remark modal -->
        <div v-if="activeRescheduling" class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 px-4 py-6">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Offer a New Slot</h3>
                <p class="mt-1 text-sm text-slate-500">
                    Pick the slot you are offering and say why the original time will not work. The patient
                    accepts or declines it, and the slot is held for them until they answer.
                </p>

                <div class="mt-4">
                    <label for="proposed-slot" class="block text-sm font-medium text-slate-700">New slot</label>
                    <select
                        id="proposed-slot"
                        v-model="rescheduleForm.proposed_scheduled_at"
                        class="mt-2 w-full rounded-md border border-slate-300 p-2 text-sm"
                        :disabled="isRescheduling"
                    >
                        <option v-for="slot in offerableSlots" :key="slot.value" :value="slot.value">
                            {{ slot.label }}
                        </option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500">
                        Only open slots with nothing booked in them are listed.
                    </p>
                </div>

                <div class="mt-4">
                    <label for="reschedule-remark" class="block text-sm font-medium text-slate-700">Remark</label>
                    <textarea id="reschedule-remark" v-model="rescheduleForm.remark" rows="3" class="mt-2 w-full rounded-md border border-slate-300 p-2" :disabled="isRescheduling"></textarea>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm disabled:opacity-50" :disabled="isRescheduling" @click="activeRescheduling = null">Cancel</button>
                    <button type="button" class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-3 py-1.5 text-sm text-white disabled:opacity-70" :disabled="isRescheduling" @click="handleSubmitReschedule">
                        <span v-if="isRescheduling" class="h-4 w-4 animate-spin rounded-full border-2 border-white/70 border-t-transparent"></span>
                        {{ isRescheduling ? 'Sending...' : 'Offer this slot' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Close slots with patient remark modal -->
        <div v-if="activeCloseRemark" class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 px-4 py-6">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Close Slots — Notify Patients</h3>
                <p class="mt-1 text-sm text-slate-500">
                    <span class="font-semibold text-rose-600">{{ pendingCloseAffectedCount }} appointment(s)</span> in the selected slots will be rejected.
                    Add a remark to notify the affected patients.
                </p>

                <div class="mt-4">
                    <label class="block text-sm font-medium text-slate-700">Remark</label>
                    <textarea v-model="closeRemarkForm.remark" rows="4" class="mt-2 w-full rounded-md border border-slate-300 p-2" :disabled="isClosingSlots"></textarea>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm disabled:opacity-50" :disabled="isClosingSlots" @click="activeCloseRemark = false">Cancel</button>
                    <button type="button" class="inline-flex items-center gap-2 rounded-md bg-rose-600 px-3 py-1.5 text-sm text-white disabled:opacity-70" :disabled="isClosingSlots" @click="handleSubmitCloseRemark">
                        <span v-if="isClosingSlots" class="h-4 w-4 animate-spin rounded-full border-2 border-white/70 border-t-transparent"></span>
                        {{ isClosingSlots ? 'Saving...' : 'Confirm & Close Slots' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
