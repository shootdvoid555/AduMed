<script setup lang="ts">
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import IconPlaceholder from '@/Components/IconPlaceholder.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref, onMounted } from 'vue';
import { router, useForm } from '@inertiajs/vue3';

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

const navigationItems = computed(() => [
    {
        label: 'Overview',
        href: route('dashboard'),
        active: route().current('dashboard'),
    },
    {
        label: 'Clinic Master Schedule',
        href: route('clinic.master.schedule'),
        active: route().current('clinic.master.schedule'),
    },
]);

const metricsConfig = [
    {
        key: 'pendingRequests',
        label: 'Pending Requests',
        subtitle: 'Online queue',
        icon: '⏳',
        bgClass: 'bg-amber-600',
    },
    {
        key: 'upcomingAppointments',
        label: 'Upcoming Appointments',
        subtitle: 'Soon',
        icon: '📅',
        bgClass: 'bg-sky-600',
    },
    {
        key: 'rejectedRequests',
        label: 'Rejected Requests',
        subtitle: 'Staff remarks',
        icon: '🚫',
        bgClass: 'bg-rose-600',
    },
    {
        key: 'activeStaff',
        label: 'Active Staff',
        subtitle: 'On duty',
        icon: '👥',
        bgClass: 'bg-emerald-600',
    },
];

const formatDateTime = (value: string | null) => {
    if (!value) {
        return 'TBA';
    }

    const date = new Date(value);
    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const requestStatusClasses = (status: string) => {
    if (status === 'rejected') {
        return 'bg-rose-100 text-rose-700';
    }
    if (status === 'pending') {
        return 'bg-amber-100 text-amber-700';
    }

    return 'bg-slate-100 text-slate-700';
};

const remarkForm = useForm({ remark: '' });
const activeRejecting = ref<number | null>(null);

// Calendar state for master schedule availability
const currentMonth = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
const calendarDays = computed(() => {
    const startOfMonth = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
    const startOffset = startOfMonth.getDay();
    const gridStart = new Date(startOfMonth);
    gridStart.setDate(startOfMonth.getDate() - startOffset);

    return Array.from({ length: 42 }, (_, index) => {
        const date = new Date(gridStart);
        date.setDate(gridStart.getDate() + index);
        return date;
    });
});

type SlotInfo = { open: boolean; booked: number };
type Availability = { is_open: boolean; id?: number; reason?: string; slots?: Record<string, SlotInfo> };
const availabilities = ref<Record<string, Availability>>({});

const loadAvailabilities = async (start?: string, end?: string) => {
    const params: Record<string, string> = {};
    if (start) params.start = start;
    if (end) params.end = end;

    try {
        const res = await fetch(route('clinic.availabilities.index', params));
        const json = await res.json();
            const map: Record<string, Availability> = {};
            json.forEach((a: any) => {
                map[a.date] = { is_open: !!a.is_open, id: a.id, reason: a.reason, slots: a.slots };
            });
        availabilities.value = map;
    } catch (e) {
        // ignore load error for now
    }
};

onMounted(() => {
    // preload availabilities for current month range
    const start = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
    const end = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + 1, 0);
    loadAvailabilities(start.toISOString(), end.toISOString());
});

const monthLabel = computed(() => {
    return currentMonth.value.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
});

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const toggleAvailability = async (date: Date) => {
    const dateKey = date.toISOString().slice(0, 10);
    const existing = availabilities.value[dateKey];
    const payload = { date: dateKey, is_open: existing ? !existing.is_open : false, reason: existing?.reason ?? null, slots: existing && existing.slots ? Object.keys(existing.slots) : [] };

    try {
        const res = await fetch(route('clinic.availabilities.store'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (!res.ok) {
            return;
        }

        const start = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
        const end = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + 1, 0);
        await loadAvailabilities(start.toISOString(), end.toISOString());
    } catch (error) {
        // Keep UI responsive even if API fails.
    }
};

// Week navigation and manage mode
const currentWeekStart = ref<Date>(getMonday(new Date()));
const manageMode = ref(false);
const selectedSlots = ref<Record<string, Record<string, boolean>>>({});

function getMonday(d: Date) {
    const date = new Date(d);
    const day = date.getDay();
    const diff = (day === 0 ? -6 : 1) - day; // shift so Monday is start
    date.setDate(date.getDate() + diff);
    date.setHours(0,0,0,0);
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
    currentWeekStart.value = new Date(currentWeekStart.value.getFullYear(), currentWeekStart.value.getMonth(), currentWeekStart.value.getDate() + delta * 7);
    // load availabilities for the week range
    const start = new Date(currentWeekStart.value.getFullYear(), currentWeekStart.value.getMonth(), currentWeekStart.value.getDate());
    const end = new Date(start);
    end.setDate(start.getDate() + 4);
    loadAvailabilities(start.toISOString(), end.toISOString());
};

// Modal state for viewing/editing slots on a day
const modalOpen = ref(false);
const modalDate = ref<string | null>(null);
const modalSlots = ref<Record<string, boolean>>({});
const slotKeys = ['09:00', '11:00', '13:00', '15:00'];

const openDayModal = (date: Date) => {
    const dow = date.getDay();
    if (dow === 0 || dow === 6) return;

    modalDate.value = date.toISOString().slice(0, 10);
    const avail = availabilities.value[modalDate.value];
    const map: Record<string, boolean> = {};
    slotKeys.forEach((k) => {
        map[k] = !!(avail && avail.slots && avail.slots[k] && avail.slots[k].open);
    });
    modalSlots.value = map;
    modalOpen.value = true;
};

// Toggle single slot (immediate) or select in manage mode
const toggleSlot = async (dateKey: string, time: string) => {
    // if manage mode -> toggle selection
    if (manageMode.value) {
        selectedSlots.value[dateKey] = selectedSlots.value[dateKey] || {};
        selectedSlots.value[dateKey][time] = !selectedSlots.value[dateKey][time];
        return;
    }

    // not manage mode -> immediate toggle
    const avail = availabilities.value[dateKey];
    const currentOpen = !!(avail && avail.slots && avail.slots[time] && avail.slots[time].open);
    const booked = avail?.slots?.[time]?.booked ?? 0;

    if (currentOpen && booked > 0) {
        const ok = window.confirm(`This slot has ${booked} booking(s). Close it and notify patient(s)?`);
        if (!ok) return;
        // write reason to indicate notification intent
    }

    // build new slots array for the date after toggle
    const newSlots: string[] = [];
    const existingSlots = avail?.slots ? Object.keys(avail.slots).filter((k) => avail.slots![k].open) : [];
    // if toggling on, add; if toggling off, remove
    if (!currentOpen) {
        newSlots.push(...existingSlots, time);
    } else {
        newSlots.push(...existingSlots.filter((s) => s !== time));
    }

    await saveAvailabilityForDate(dateKey, newSlots, booked > 0 ? 'Closed by staff (notify)' : '');
};

const saveAvailabilityForDate = async (dateKey: string, slots: string[], reason: string|null = null) => {
    try {
        const payload = { date: dateKey, is_open: slots.length > 0, slots, reason };
        const res = await fetch(route('clinic.availabilities.store'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });
        if (!res.ok) return;
        const json = await res.json();
        // reload week availabilities
        const start = new Date(currentWeekStart.value);
        const end = new Date(start);
        end.setDate(start.getDate() + 4);
        await loadAvailabilities(start.toISOString(), end.toISOString());
    } catch (e) {}
};

// Save manage-mode selections: apply per-date
const saveManageSelections = async () => {
    const dates = Object.keys(selectedSlots.value);
    for (const dateKey of dates) {
        const dateMap = selectedSlots.value[dateKey] || {};
        // build slots array: merge with existing opens but toggle those selected
        const avail = availabilities.value[dateKey];
        const existing = avail?.slots ? Object.keys(avail.slots).filter((k) => avail.slots![k].open) : [];
        // compute target slots: for times where selected true -> set open; false -> set closed
        const targetSet = new Set(existing);
        for (const [time, val] of Object.entries(dateMap)) {
            if (val) targetSet.add(time); else targetSet.delete(time);
        }
        await saveAvailabilityForDate(dateKey, Array.from(targetSet), null);
    }
    selectedSlots.value = {};
    manageMode.value = false;
};

const toggleSelectAll = (checked: boolean) => {
    slotKeys.forEach((k) => (modalSlots.value[k] = checked));
};

const saveModal = async () => {
    if (!modalDate.value) return;
    const selected = slotKeys.filter((k) => modalSlots.value[k]);
    const payload = { date: modalDate.value, is_open: selected.length > 0, slots: selected, reason: '' };

    try {
        const res = await fetch(route('clinic.availabilities.store'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });
        if (!res.ok) return;
        const start = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
        const end = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + 1, 0);
        await loadAvailabilities(start.toISOString(), end.toISOString());
        modalOpen.value = false;
    } catch (e) {}
};

const approveRequest = async (id: number) => {
    try {
        const res = await fetch(route('clinic.appointments.approve', id), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({}),
        });

        if (!res.ok) {
            return;
        }
        router.reload();
    } catch (error) {
        // no-op
    }
};

const openReject = (id: number) => {
    activeRejecting.value = id;
    remarkForm.remark = '';
};

const submitRejection = async () => {
    if (!activeRejecting.value) return;

    try {
        const res = await fetch(route('clinic.appointments.reject', activeRejecting.value), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ remark: remarkForm.remark }),
        });

        if (!res.ok) {
            return;
        }

        activeRejecting.value = null;
        router.reload();
    } catch (error) {
        // no-op
    }
};
</script>

<template>
    <Head title="Clinic Master Schedule" />

    <ClinicPortalLayout
        brand-title="ADU Dental Clinic"
        brand-tagline="Staff Portal"
        :home-href="route('dashboard')"
        :navigation-items="navigationItems"
        :user-name="currentStaff.name || 'Clinic Staff'"
        :user-meta="currentStaff.employee_id ? `ID ${currentStaff.employee_id}` : null"
        :logout-href="route('logout')"
        :profile-href="route('profile.edit')"
        access-label="Clinic Access"
    >
        <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-500">Clinic Master Schedule</p>
                        <h1 class="mt-1 text-3xl font-semibold text-slate-900">Online Appointment Requests</h1>
                    </div>
                    <p class="rounded-full bg-sky-50 px-4 py-1 text-xs font-semibold text-sky-700">
                        {{ currentStaff.position || 'Clinic Team' }}
                    </p>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article
                        v-for="metric in metricsConfig"
                        :key="metric.key"
                        :class="[
                            metric.bgClass,
                            'relative overflow-hidden rounded-3xl p-5 text-white shadow-lg',
                        ]"
                    >
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide opacity-90">{{ metric.label }}</p>
                                <p class="mt-3 text-4xl font-bold">{{ summary[metric.key as keyof typeof summary] }}</p>
                                <p class="mt-2 text-sm opacity-80">{{ metric.subtitle }}</p>
                            </div>
                            <IconPlaceholder :icon="metric.icon" custom-class="bg-white text-slate-900" />
                        </div>
                    </article>
                </div>
            </section>

            <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,0.85fr)]">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">Clinic Schedule Overview</h2>
                            <p class="mt-1 text-sm text-slate-500">Upcoming appointments and request distribution</p>
                        </div>
                        <span class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-500">
                            Updated just now
                        </span>
                    </div>

                    <div class="mt-6 space-y-4">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-medium text-slate-700">Pending Requests</p>
                            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ summary.pendingRequests }}</p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-medium text-slate-700">Rejected Requests</p>
                            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ summary.rejectedRequests }}</p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-medium text-slate-700">Upcoming Appointments</p>
                            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ summary.upcomingAppointments }}</p>
                        </div>
                        
                        <div class="mt-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm font-medium text-slate-700">Master Schedule — Week view</p>
                                    <p class="text-xs text-slate-500">Click a slot to open/close it. Hover opened slot to disable.</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50" @click="changeWeek(-1)">&lt;</button>
                                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50" @click="currentWeekStart = getMonday(new Date())">This Week</button>
                                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50" @click="changeWeek(1)">&gt;</button>
                                    <button type="button" class="ml-3 rounded-md bg-sky-600 px-3 py-1.5 text-sm text-white" @click="manageMode = !manageMode">{{ manageMode ? 'Exit Manage' : 'Manage Availability' }}</button>
                                </div>
                            </div>

                            <div class="mt-3 overflow-x-auto">
                                <div class="inline-grid grid-cols-6 gap-2 min-w-[800px]">
                                    <div class="col-span-1"></div>
                                    <div v-for="day in weekDays" :key="day.toISOString()" class="text-center text-sm font-semibold text-slate-700">
                                        <div class="text-xs text-slate-500">{{ day.toLocaleDateString('en-US', { weekday: 'short' }) }}</div>
                                        <div class="text-sm font-semibold">{{ day.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) }}</div>
                                    </div>

                                    <template v-for="time in slotKeys" :key="time">
                                        <div class="col-span-1 flex items-center justify-start pl-4 text-sm text-slate-600">{{ time === '13:00' ? '01:00 PM' : time === '15:00' ? '03:00 PM' : time === '09:00' ? '09:00 AM' : time }}</div>
                                        <div v-for="day in weekDays" :key="day.toISOString() + time" class="col-span-1">
                                            <div
                                                :class="[
                                                    'rounded-lg border-dashed border-2 p-3 min-h-[56px] flex items-center justify-center relative transition',
                                                    (availabilities[day.toISOString().slice(0,10)]?.slots?.[time]?.open) ? (availabilities[day.toISOString().slice(0,10)]?.slots?.[time]?.booked ?? 0) > 0 ? 'bg-sky-600 text-white border-transparent' : 'bg-white text-slate-700 border-sky-200' : 'bg-white text-slate-400 border-slate-200'
                                                ]"
                                                @click="toggleSlot(day.toISOString().slice(0,10), time)"
                                                @mouseover="$event && $event.currentTarget && ($event.currentTarget as HTMLElement).classList.add('shadow')"
                                                @mouseleave="$event && $event.currentTarget && ($event.currentTarget as HTMLElement).classList.remove('shadow')"
                                            >
                                                <div class="pointer-events-none text-sm">
                                                    <template v-if="availabilities[day.toISOString().slice(0,10)]?.slots?.[time]?.open">
                                                        <div class="font-medium">Open</div>
                                                        <div class="text-xs">{{ availabilities[day.toISOString().slice(0,10)]?.slots?.[time]?.booked ?? 0 }} booked</div>
                                                    </template>
                                                    <template v-else>
                                                        <div class="text-slate-400">+ Open Slot</div>
                                                    </template>
                                                </div>

                                                <!-- disable (x) when hovering and slot is open -->
                                                <button v-if="availabilities[day.toISOString().slice(0,10)]?.slots?.[time]?.open" @click.stop="toggleSlot(day.toISOString().slice(0,10), time)" class="absolute -top-1 -right-1 rounded-full bg-white border p-0.5 text-xs hidden group-hover:block">
                                                    ✕
                                                </button>

                                                <!-- manage selection overlay -->
                                                <div v-if="manageMode && selectedSlots[day.toISOString().slice(0,10)] && selectedSlots[day.toISOString().slice(0,10)][time]" class="absolute inset-0 bg-sky-100/60 rounded-lg"></div>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                <div class="mt-3 flex items-center gap-2">
                                    <button v-if="manageMode" type="button" class="rounded-md bg-sky-600 px-3 py-1.5 text-sm text-white" @click="saveManageSelections">Save</button>
                                    <button v-if="manageMode" type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm" @click="(selectedSlots = {}, manageMode = false)">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">Pending Online Requests</h2>
                            <p class="mt-1 text-sm text-slate-500">Requests waiting for staff review</p>
                        </div>
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700">
                            {{ pendingRequests.length }} waiting
                        </span>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div v-if="pendingRequests.length === 0" class="rounded-2xl border border-dashed border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                            There are no pending online requests at the moment.
                        </div>

                        <div
                            v-for="request in pendingRequests"
                            :key="request.id"
                            class="rounded-3xl border border-slate-200 p-4 shadow-sm"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="text-sm font-semibold text-slate-900">{{ request.full_name || 'Unnamed Patient' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ request.id_number || 'No ID provided' }}</p>
                                </div>
                                <span :class="['rounded-full px-2.5 py-1 text-xs font-semibold', requestStatusClasses(request.status)]">
                                    {{ request.status.toUpperCase() }}
                                </span>
                            </div>
                            <p class="mt-3 text-sm text-slate-700">{{ formatDateTime(request.scheduled_at) }} • {{ request.appointment_type || 'General' }}</p>
                            <p class="mt-2 text-sm text-slate-500">{{ request.clinic_branch || 'Unassigned branch' }}</p>
                            <div class="mt-4 flex items-center gap-2">
                                <button
                                    type="button"
                                    class="rounded-md border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100"
                                    @click="approveRequest(request.id)"
                                >
                                    Approve
                                </button>

                                <button
                                    type="button"
                                    class="rounded-md border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                    @click="openReject(request.id)"
                                >
                                    Reject
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="mt-8 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <h3 class="text-sm font-semibold text-slate-900">Rejected Requests</h3>
                        <p class="mt-1 text-sm text-slate-500">These patients were notified with the staff remark.</p>

                        <div class="mt-4 space-y-3">
                            <div v-if="rejectedRequests.length === 0" class="text-sm text-slate-600">
                                No rejected requests yet.
                            </div>

                            <div
                                v-for="request in rejectedRequests"
                                :key="request.id"
                                class="rounded-2xl border border-rose-200 bg-white p-3"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-900">{{ request.full_name || 'Unnamed Patient' }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ formatDateTime(request.scheduled_at) }}</p>
                                    </div>
                                    <IconPlaceholder icon="🚫" custom-class="bg-rose-200 text-rose-700" />
                                </div>
                                <p class="mt-3 text-sm text-slate-700">{{ request.appointment_type || 'General appointment' }}</p>
                                <p class="mt-3 rounded-2xl bg-rose-50 p-3 text-sm text-rose-700">
                                    {{ request.rejection_note || 'No remark provided.' }}
                                </p>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
        <!-- Reject remark modal -->
        <div v-if="activeRejecting" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Reject Appointment</h3>
                <p class="mt-1 text-sm text-slate-500">Add a remark that will be sent to the patient portal.</p>

                <div class="mt-4">
                    <label class="block text-sm font-medium text-slate-700">Remark</label>
                    <textarea v-model="remarkForm.remark" rows="4" class="mt-2 w-full rounded-md border border-slate-300 p-2"></textarea>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm" @click="activeRejecting = null">Cancel</button>
                    <button type="button" class="rounded-md bg-rose-600 px-3 py-1.5 text-sm text-white" @click="submitRejection">Send Rejection</button>
                </div>
            </div>
        </div>
        <!-- Day slots modal -->
        <div v-if="modalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-slate-900">Slots for {{ modalDate }}</h3>
                <p class="mt-1 text-sm text-slate-500">Select timeslots to open for booking. Booked slots are disabled.</p>

                <div class="mt-4 space-y-3">
                    <div class="flex items-center gap-3">
                        <input id="selectAll" type="checkbox" @change="(e:any) => toggleSelectAll(e.target.checked)" class="h-4 w-4" />
                        <label for="selectAll" class="text-sm text-slate-700">Select all</label>
                    </div>

                    <div v-for="time in slotKeys" :key="time" class="flex items-center justify-between gap-3 rounded-lg border p-3">
                        <div class="flex items-center gap-3">
                            <input type="checkbox" :id="`slot-${time}`" v-model="modalSlots[time]" :disabled="(availabilities[modalDate || '']?.slots?.[time]?.booked ?? 0) > 0" class="h-4 w-4" />
                            <label :for="`slot-${time}`" class="text-sm text-slate-700">{{ time === '13:00' ? '01:00 PM' : time === '15:00' ? '03:00 PM' : time === '09:00' ? '09:00 AM' : time }}</label>
                        </div>
                        <div class="text-sm text-slate-500">
                            <span v-if="availabilities[modalDate || '']?.slots?.[time]">Booked: {{ availabilities[modalDate || '']?.slots?.[time]?.booked }}</span>
                            <span v-else>Closed</span>
                        </div>
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm" @click="modalOpen = false">Cancel</button>
                    <button type="button" class="rounded-md bg-blue-700 px-3 py-1.5 text-sm text-white" @click="saveModal">Save</button>
                </div>
            </div>
        </div>
    </ClinicPortalLayout>
</template>
