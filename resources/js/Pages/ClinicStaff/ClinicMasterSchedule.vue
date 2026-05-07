<script setup lang="ts">
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import ScheduleMetrics from '@/Components/ScheduleMetrics.vue';
import PendingRequestsSidebar from '@/Components/PendingRequestsSidebar.vue';
import RejectedRequestsList from '@/Components/RejectedRequestsList.vue';
import WeeklyCalendarGrid from '@/Components/WeeklyCalendarGrid.vue';
import ToastContainer from '@/Components/ToastContainer.vue';
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useClinicApi } from '@/composables/useClinicApi';

defineOptions({ layout: ClinicStaffLayout });

type ScheduleSummary = {
    pendingRequests: number;
    upcomingAppointments: number;
    rejectedRequests: number;
    activeStaff: number;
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
        position: string | null;
        employee_id: string | null;
    };
}>();

/** Live copy of Inertia props — updated via snapshot API (poll + after approve/reject). */
const summaryLive = ref<ScheduleSummary>({ ...props.summary });
const pendingRequestsLive = ref<RequestItem[]>([...props.pendingRequests]);
const rejectedRequestsLive = ref<RequestItem[]>([...props.rejectedRequests]);
const rescheduledRequestsLive = ref<RequestItem[]>([]);
const lastSnapshotLabel = ref<string>('');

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

const SCHEDULE_SNAPSHOT_POLL_MS = 5000;

async function refreshScheduleSnapshot() {
    try {
        const res = await fetch(route('clinic.schedule.snapshot'), {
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

// Composable for API calls
const { availabilities, loadAvailabilities, updateSlotAvailability, rejectAppointment, rescheduleAppointment, approveAppointment, saveManageSelections } = useClinicApi();

// Toast ref
const toastContainer = ref<InstanceType<typeof ToastContainer>>();

// Calendar state for master schedule availability
const currentMonth = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));

const toYmd = (d: Date) => {
    const year = d.getFullYear();
    const month = `${d.getMonth() + 1}`.padStart(2, '0');
    const day = `${d.getDate()}`.padStart(2, '0');
    return `${year}-${month}-${day}`;
};

onMounted(() => {
    // Always reset week start on mount (Inertia can keep component state between navigations).
    currentWeekStart.value = getBusinessWeekStart(new Date());

    // Single availability request covering both the visible work week and the current calendar month.
    const startWeek = new Date(currentWeekStart.value);
    const endWeek = new Date(startWeek);
    endWeek.setDate(startWeek.getDate() + 4);
    const startMonth = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
    const endMonth = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + 1, 0);
    const startLoad = startWeek < startMonth ? startWeek : startMonth;
    const endLoad = endWeek > endMonth ? endWeek : endMonth;

    void loadAvailabilities(toYmd(startLoad), toYmd(endLoad)).then((ok) => {
        if (!ok) toastContainer.value?.error('Could not load clinic availability.');
    });

    void refreshScheduleSnapshot();
    schedulePollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') void refreshScheduleSnapshot();
    }, SCHEDULE_SNAPSHOT_POLL_MS);
    document.addEventListener('visibilitychange', onScheduleVisibilityChange);
    window.addEventListener('focus', onScheduleWindowFocus);
});

onUnmounted(() => {
    if (schedulePollTimer !== null) clearInterval(schedulePollTimer);
    document.removeEventListener('visibilitychange', onScheduleVisibilityChange);
    window.removeEventListener('focus', onScheduleWindowFocus);
    if (scheduleFocusDebounce) clearTimeout(scheduleFocusDebounce);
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

    // Otherwise show current week's Monday (Mon–Fri)
    const diff = 1 - day; // shift so Monday is start
    date.setDate(date.getDate() + diff);
    return date;
}

const weekDays = computed(() => {
    const start = new Date(currentWeekStart.value);
    return Array.from({ length: 5 }, (_, i) => {
        const dt = new Date(start);
        dt.setDate(start.getDate() + i);
        return dt;
    });
});

const changeWeek = (delta: number) => {
    if (delta === 0) {
        currentWeekStart.value = getBusinessWeekStart(new Date());
    } else {
        currentWeekStart.value = new Date(
            currentWeekStart.value.getFullYear(),
            currentWeekStart.value.getMonth(),
            currentWeekStart.value.getDate() + delta * 7
        );
    }
    // load availabilities for the week range (use local YYYY-MM-DD to avoid UTC date shifting)
    const start = new Date(currentWeekStart.value);
    const end = new Date(start);
    end.setDate(start.getDate() + 4);
    void loadAvailabilities(toYmd(start), toYmd(end)).then((ok) => {
        if (!ok) toastContainer.value?.error('Could not refresh availability for this week.');
    });
};

// Approve loading state
const approvingId = ref<number | null>(null);

// Reject modal state
const remarkForm = useForm({ remark: '' });
const activeRejecting = ref<number | null>(null);
const isRejecting = ref(false);

const handleOpenReject = (id: number) => {
    activeRejecting.value = id;
    remarkForm.remark = '';
};

const handleApprove = async (id: number) => {
    approvingId.value = id;
    try {
        const success = await approveAppointment(id);
        if (success) {
            toastContainer.value?.success('Appointment approved successfully.');
            await refreshScheduleSnapshot();
        } else {
            toastContainer.value?.error('Failed to approve appointment.');
        }
    } finally {
        approvingId.value = null;
    }
};

const handleSubmitRejection = async () => {
    if (!activeRejecting.value) return;
    isRejecting.value = true;
    try {
        const success = await rejectAppointment(activeRejecting.value, remarkForm.remark);
        if (success) {
            activeRejecting.value = null;
            toastContainer.value?.success('Appointment rejected.');
            await refreshScheduleSnapshot();
        } else {
            toastContainer.value?.error('Failed to reject appointment.');
        }
    } finally {
        isRejecting.value = false;
    }
};

// Reschedule modal state
const rescheduleForm = useForm({ remark: '' });
const activeRescheduling = ref<number | null>(null);
const isRescheduling = ref(false);

const handleOpenReschedule = (id: number) => {
    activeRescheduling.value = id;
    rescheduleForm.remark = '';
};

const handleSubmitReschedule = async () => {
    if (!activeRescheduling.value) return;
    isRescheduling.value = true;
    try {
        const success = await rescheduleAppointment(activeRescheduling.value, rescheduleForm.remark);
        if (success) {
            activeRescheduling.value = null;
            toastContainer.value?.success('Appointment rescheduled.');
            await refreshScheduleSnapshot();
        } else {
            toastContainer.value?.error('Failed to reschedule appointment.');
        }
    } finally {
        isRescheduling.value = false;
    }
};

// Slot close-with-remark modal state (for Manage Availability)
const activeCloseRemark = ref(false);
const closeRemarkForm = useForm({ remark: '' });
const isClosingSlots = ref(false);
const pendingCloseAffectedCount = ref(0);

const handleToggleSlot = async (dateKey: string, time: string) => {
    if (manageMode.value) {
        selectedSlots.value[dateKey] ??= {};
        const current = selectedSlots.value[dateKey][time];
        if (current !== undefined) {
            // Second click: deselect
            delete selectedSlots.value[dateKey][time];
        } else {
            // First click: direction based on current open state
            const isOpen = availabilities.value[dateKey]?.slots?.[time]?.open;
            selectedSlots.value[dateKey][time] = isOpen ? 'close' : 'open';
        }
        return;
    }

    // not manage mode -> immediate toggle
    await updateSlotAvailability(dateKey, time, currentWeekStart.value, ['09:00', '11:00', '13:00', '15:00']);
};

const handleChangeWeek = (delta: number) => {
    changeWeek(delta);
};

const doSaveManageSelections = async (remark?: string) => {
    isSaving.value = true;
    try {
        await saveManageSelections(selectedSlots.value, remark);
        selectedSlots.value = {};
        manageMode.value = false;
        activeCloseRemark.value = false;

        toastContainer.value?.success('Availability updated.');

        const start = new Date(currentWeekStart.value);
        const end = new Date(start);
        end.setDate(start.getDate() + 4);
        const refreshed = await loadAvailabilities(toYmd(start), toYmd(end));
        if (!refreshed) {
            toastContainer.value?.error('Saved, but the calendar could not refresh. Try changing week or reload the page.');
        }
    } catch (error) {
        console.error('Error saving manage selections:', error);
        toastContainer.value?.error('Could not save availability. Please try again.');
    } finally {
        isSaving.value = false;
        isClosingSlots.value = false;
    }
};

const handleSaveManageSelections = async () => {
    const hasChanges = Object.values(selectedSlots.value).some((dateMap) => Object.keys(dateMap).length > 0);
    if (!hasChanges) {
        toastContainer.value?.warning('No changes to save. Please select or deselect slots.');
        return;
    }

    // Count affected booked appointments in slots being closed
    let affectedCount = 0;
    for (const [dateKey, dateMap] of Object.entries(selectedSlots.value)) {
        for (const [time, dir] of Object.entries(dateMap)) {
            if (dir === 'close') {
                affectedCount += availabilities.value[dateKey]?.slots?.[time]?.booked ?? 0;
            }
        }
    }

    if (affectedCount > 0) {
        pendingCloseAffectedCount.value = affectedCount;
        closeRemarkForm.remark = '';
        activeCloseRemark.value = true;
        return;
    }

    await doSaveManageSelections();
};

const handleSubmitCloseRemark = async () => {
    isClosingSlots.value = true;
    await doSaveManageSelections(closeRemarkForm.remark);
};

const handleCancelManage = () => {
    selectedSlots.value = {};
    manageMode.value = false;
};

const handleToggleManageMode = () => {
    manageMode.value = !manageMode.value;
};
</script>

<template>
    <Head title="Clinic Master Schedule" />

    <div class="min-w-0 flex-1 bg-slate-100 p-4 sm:p-6 lg:p-8">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-500">Adamson University Health Services</p>
                        <h1 class="mt-1 text-[28px] font-black tracking-tight text-[#18181B]">Clinic Master Schedule</h1>
                    </div>
                    <div class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-[11px] text-slate-500">
                        <div class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"></div>
                        Live - refreshes automatically
                    </div>
                </div>

                <div class="mt-6">
                    <ScheduleMetrics :summary="summaryLive" />
                </div>
            </section>

            <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1.8fr)_minmax(0,0.65fr)]">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-bold text-[#18181B]">Master Schedule - Weekly View</h2>
                            <p class="mt-1 text-xs text-slate-400">AdU Clinic - ST Campus</p>
                        </div>
                        <span
                            class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-500"
                            :title="'Requests list refreshes every few seconds while this page is open.'"
                        >
                            {{ lastSnapshotLabel ? `Requests synced ${lastSnapshotLabel}` : 'Live updates…' }}
                        </span>
                    </div>

                    <div class="mt-6 space-y-4">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-medium text-slate-700">Pending Requests</p>
                            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ summaryLive.pendingRequests }}</p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-medium text-slate-700">Rejected Requests</p>
                            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ summaryLive.rejectedRequests }}</p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-medium text-slate-700">Upcoming Appointments</p>
                            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ summaryLive.upcomingAppointments }}</p>
                        </div>

                        <WeeklyCalendarGrid
                            :week-days="weekDays"
                            :availabilities="availabilities"
                            :manage-mode="manageMode"
                            :selected-slots="selectedSlots"
                            :is-saving="isSaving"
                            @toggle-slot="handleToggleSlot"
                            @save-manage-selections="handleSaveManageSelections"
                            @cancel-manage="handleCancelManage"
                            @change-week="handleChangeWeek"
                            @toggle-manage-mode="handleToggleManageMode"
                        />
                    </div>
                </section>

                <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <PendingRequestsSidebar
                        :pending-requests="pendingRequestsLive"
                        :approving-id="approvingId"
                        @approve="handleApprove"
                        @reject="handleOpenReject"
                        @reschedule="handleOpenReschedule"
                    />
                    <RejectedRequestsList :rejected-requests="rejectedRequestsLive" />

                    <!-- Rescheduled requests -->
                    <div v-if="rescheduledRequestsLive.length > 0" class="mt-6">
                        <h2 class="text-[13px] font-bold text-[#18181B]">Rescheduled</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Patients notified to re-book</p>
                        <div class="mt-3 space-y-3">
                            <div
                                v-for="req in rescheduledRequestsLive"
                                :key="req.id"
                                class="rounded-xl border border-amber-200 bg-amber-50 p-3"
                            >
                                <p class="text-sm font-bold text-slate-900">{{ req.full_name || 'Unnamed Patient' }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">{{ req.id_number || 'No ID' }}</p>
                                <div v-if="req.rejection_note" class="mt-2 rounded-md bg-white p-2 text-[11px] text-amber-700 ring-1 ring-amber-200">
                                    {{ req.rejection_note }}
                                </div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>

        <ToastContainer ref="toastContainer" />

        <!-- Reject remark modal -->
        <div v-if="activeRejecting" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Reject Appointment</h3>
                <p class="mt-1 text-sm text-slate-500">Add a remark that will be sent to the patient portal.</p>

                <div class="mt-4">
                    <label class="block text-sm font-medium text-slate-700">Remark</label>
                    <textarea v-model="remarkForm.remark" rows="4" class="mt-2 w-full rounded-md border border-slate-300 p-2" :disabled="isRejecting"></textarea>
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
        <div v-if="activeRescheduling" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Reschedule Appointment</h3>
                <p class="mt-1 text-sm text-slate-500">Add a remark explaining why the appointment needs to be rescheduled.</p>

                <div class="mt-4">
                    <label class="block text-sm font-medium text-slate-700">Remark</label>
                    <textarea v-model="rescheduleForm.remark" rows="4" class="mt-2 w-full rounded-md border border-slate-300 p-2" :disabled="isRescheduling"></textarea>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm disabled:opacity-50" :disabled="isRescheduling" @click="activeRescheduling = null">Cancel</button>
                    <button type="button" class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-3 py-1.5 text-sm text-white disabled:opacity-70" :disabled="isRescheduling" @click="handleSubmitReschedule">
                        <span v-if="isRescheduling" class="h-4 w-4 animate-spin rounded-full border-2 border-white/70 border-t-transparent"></span>
                        {{ isRescheduling ? 'Sending...' : 'Reschedule' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Close slots with patient remark modal -->
        <div v-if="activeCloseRemark" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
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
</template>
