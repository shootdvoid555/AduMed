<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import ClinicPortalLayout, { type NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ToastContainer from '@/Components/ToastContainer.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useClinicApi } from '@/composables/useClinicApi';

type Appointment = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string;
    reason: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    appointments: Appointment[];
    allBookedTimes: string[];
    status?: string;
    notificationCount: number;
}>();

const routeName = (name: string) => `${props.patientType}.${name}`;

const navigationItems = computed<NavigationItem[]>(() => [
    {
        label: 'Book Appointment',
        href: route(routeName('appointments.index')),
        active: route().current(routeName('appointments.index')),
        icon: 'calendar',
    },
    {
        label: 'Appointment History',
        href: route(routeName('appointments.history')),
        active: route().current(routeName('appointments.history')),
        icon: 'hourglass',
    },
    {
        label: 'Notifications',
        href: route(routeName('appointments.notifications')),
        active: route().current(routeName('appointments.notifications')),
        count: props.notificationCount,
        icon: 'bell',
    },
]);

const appointmentTypes = ['Cleaning', 'Pasta', 'General'] as const;
const clinicBranches = ['ST Clinic', 'SV Clinic', 'CS Clinic'] as const;
const timeSlots = ['09:00', '11:00', '13:00', '15:00'] as const;

const selectedType = ref<(typeof appointmentTypes)[number]>('Cleaning');
const selectedBranch = ref<(typeof clinicBranches)[number]>('ST Clinic');
const selectedTime = ref<(typeof timeSlots)[number]>('11:00');
const selectedDate = ref<string>('');
const currentMonth = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));

const form = useForm({
    full_name: props.studentName ?? '',
    id_number: String(props.studentNumber),
    scheduled_at: '',
    appointment_type: selectedType.value,
    clinic_branch: selectedBranch.value,
    reason: '',
});

// --- Availability API (Closed-by-Default): clinic.availabilities.index only ---
const { availabilities, loadAvailabilities } = useClinicApi();
/** True only after a successful index response for the visible calendar range */
const availabilitiesReady = ref(false);
const availabilityLoadPending = ref(true);
const availabilityLoadError = ref<string | null>(null);

const dateKeyFromDate = (date: Date) => formatDateInput(date);

/** Slot bookable only when API marks the day open and that slot open (see ClinicMasterScheduleApiController index). */
const isTimeOpenFromApi = (dateKey: string, slot: string) => {
    const day = availabilities.value[dateKey];
    if (!day) return false;
    return Boolean(day.is_open && day.slots?.[slot]?.open);
};

const isDayOpenFromApi = (date: Date) => {
    const dateKey = dateKeyFromDate(date);
    return timeSlots.some((slot) => isTimeOpenFromApi(dateKey, slot));
};

const bookedTimesForDate = (dateKey: string): Set<string> => {
    const times = new Set<string>();
    props.allBookedTimes.forEach((dateTime: string) => {
        const d = parseAppointmentDate(dateTime);
        if (formatDateInput(d) === dateKey) {
            times.add(`${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`);
        }
    });
    return times;
};

const isDaySelectable = (date: Date) => {
    if (availabilityLoadPending.value || !availabilitiesReady.value) return false;
    if (!isCurrentMonth(date)) return false;
    if (isPastDay(date)) return false;
    const dateKey = formatDateInput(date);
    const booked = bookedTimesForDate(dateKey);
    return timeSlots.some((slot) => isTimeOpenFromApi(dateKey, slot) && !booked.has(slot));
};

const isTimeSelectable = (slot: string) => {
    if (!selectedDate.value) return false;
    if (availabilityLoadPending.value || !availabilitiesReady.value) return false;
    if (!isTimeOpenFromApi(selectedDate.value, slot)) return false;
    return !isTimeBooked(slot);
};

const monthLabel = computed(() => {
    return currentMonth.value.toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
    });
});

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

/** Poll interval while this page is open — picks up staff opening slots without a manual refresh. */
const AVAILABILITY_POLL_MS = 15_000;

function reconcileSelectionAfterAvailabilityChange() {
    if (selectedDate.value && !isDayOpenFromApi(new Date(selectedDate.value + 'T00:00:00'))) {
        selectedDate.value = '';
        selectedTime.value = timeSlots[0];
    } else if (selectedDate.value && !isTimeOpenFromApi(selectedDate.value, selectedTime.value)) {
        const firstOpen = timeSlots.find((s) => isTimeOpenFromApi(selectedDate.value, s));
        selectedTime.value = (firstOpen ?? timeSlots[0]) as (typeof timeSlots)[number];
    }
}

async function refreshAvailability(showFullSpinner: boolean) {
    const days = calendarDays.value;
    if (!days.length) return;

    const startKey = formatDateInput(days[0]);
    const endKey = formatDateInput(days[days.length - 1]);

    if (showFullSpinner) {
        availabilityLoadPending.value = true;
        availabilitiesReady.value = false;
        availabilityLoadError.value = null;
    }

    const ok = await loadAvailabilities(startKey, endKey);

    if (showFullSpinner) {
        availabilitiesReady.value = ok;
        availabilityLoadPending.value = false;
        if (!ok) {
            availabilityLoadError.value = 'Could not load clinic hours. Dates stay unavailable until this succeeds.';
        }
    }

    if (ok) {
        availabilityLoadError.value = null;
        reconcileSelectionAfterAvailabilityChange();
    }
}

watch(currentMonth, () => void refreshAvailability(true), { immediate: true });

let availabilityPollTimer: ReturnType<typeof setInterval> | null = null;
let availabilityFocusDebounce: ReturnType<typeof setTimeout> | null = null;

function onAvailabilityVisibilityChange() {
    if (document.visibilityState !== 'visible') return;
    void refreshAvailability(false);
}

function onAvailabilityWindowFocus() {
    if (availabilityFocusDebounce) clearTimeout(availabilityFocusDebounce);
    availabilityFocusDebounce = setTimeout(() => {
        if (document.visibilityState === 'visible') void refreshAvailability(false);
    }, 400);
}

onMounted(() => {
    availabilityPollTimer = setInterval(() => {
        if (document.visibilityState !== 'visible') return;
        void refreshAvailability(false);
    }, AVAILABILITY_POLL_MS);
    document.addEventListener('visibilitychange', onAvailabilityVisibilityChange);
    window.addEventListener('focus', onAvailabilityWindowFocus);
});

onUnmounted(() => {
    if (availabilityPollTimer !== null) clearInterval(availabilityPollTimer);
    document.removeEventListener('visibilitychange', onAvailabilityVisibilityChange);
    window.removeEventListener('focus', onAvailabilityWindowFocus);
    if (availabilityFocusDebounce) clearTimeout(availabilityFocusDebounce);
});

const canSubmit = computed(() => {
    return form.full_name.trim().length > 0 && form.id_number.trim().length > 0 && selectedDate.value !== '';
});

const upcomingAppointments = computed(() => {
    return props.appointments.filter((appointment) => appointment.status !== 'cancelled').slice(0, 3);
});

const bookedCountByDate = computed(() => {
    const counts = new Map<string, number>();
    props.allBookedTimes.forEach((dateTime: string) => {
        const date = parseAppointmentDate(dateTime);
        const formatted = formatDateInput(date);
        const current = counts.get(formatted) ?? 0;
        counts.set(formatted, current + 1);
    });
    return counts;
});

const dayBookingState = (date: Date): 'open' | 'partial' | 'full' => {
    const dateKey = formatDateInput(date);
    const count = bookedCountByDate.value.get(dateKey) ?? 0;
    const dayAvail = availabilities.value[dateKey];
    const openSlotCount = dayAvail?.is_open
        ? timeSlots.filter((slot) => dayAvail.slots?.[slot]?.open).length
        : 0;

    if (openSlotCount > 0 && count >= openSlotCount) return 'full';
    if (count > 0) return 'partial';
    return 'open';
};

const isFullDayBooked = (date: Date): boolean => dayBookingState(date) === 'full';
const isPartiallyBookedDay = (date: Date): boolean => dayBookingState(date) === 'partial';

const bookedTimesOnSelectedDate = computed(() => {
    if (!selectedDate.value) return new Set<string>();
    return bookedTimesForDate(selectedDate.value);
});

const isTimeBooked = (slot: string): boolean => {
    return bookedTimesOnSelectedDate.value.has(slot);
};

watch([selectedType, selectedBranch], () => {
    form.appointment_type = selectedType.value;
    form.clinic_branch = selectedBranch.value;
});

watch([selectedDate, selectedTime], () => {
    if (selectedDate.value === '') {
        form.scheduled_at = '';
        return;
    }

    form.scheduled_at = `${selectedDate.value} ${selectedTime.value}:00`;
});

function formatDateInput(date: Date) {
    const year = date.getFullYear();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function parseAppointmentDate(dateTime: string): Date {
    const normalized = dateTime.includes('T') ? dateTime.replace('T', ' ').slice(0, 19) : dateTime.slice(0, 19);
    const [datePart, timePart] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute, second] = (timePart ?? '00:00:00').split(':').map(Number);

    return new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0, second ?? 0);
}

const formatLongDate = (dateTime: string) => {
    return parseAppointmentDate(dateTime).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const formatTime = (dateTime: string) => {
    return parseAppointmentDate(dateTime).toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    });
};

const isCurrentMonth = (date: Date) => {
    return date.getMonth() === currentMonth.value.getMonth() && date.getFullYear() === currentMonth.value.getFullYear();
};

const isPastDay = (date: Date): boolean => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return date < today;
};

const dayLabel = (date: Date): { main: string; sub: string; cls: string } | null => {
    if (!isCurrentMonth(date)) return null;
    if (!availabilitiesReady.value) return null;
    if (isPastDay(date)) return { main: 'Past', sub: 'Unavailable', cls: 'text-slate-400' };
    if (isDaySelectable(date)) return { main: 'Open', sub: 'Available', cls: 'text-blue-500' };
    if (isFullDayBooked(date)) return { main: 'Fully Booked', sub: 'Full', cls: 'text-red-400' };
    return { main: 'Not Open', sub: 'Unavailable', cls: 'text-slate-400' };
};

const isToday = (date: Date) => {
    const now = new Date();

    return date.getDate() === now.getDate() && date.getMonth() === now.getMonth() && date.getFullYear() === now.getFullYear();
};

const isSelectedDate = (date: Date) => {
    return selectedDate.value === formatDateInput(date);
};

const selectDate = (date: Date) => {
    if (!isDaySelectable(date)) return;

    selectedDate.value = formatDateInput(date);

    // pick first available/open slot for the selected date
    const firstOpen = timeSlots.find((s) => isTimeOpenFromApi(selectedDate.value, s));
    selectedTime.value = (firstOpen ?? timeSlots[0]) as (typeof timeSlots)[number];
};

const changeMonth = (delta: number) => {
    currentMonth.value = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + delta, 1);
};

const confirmingCancelId = ref<number | null>(null);
const toastContainer = ref<InstanceType<typeof ToastContainer> | null>(null);

const submit = () => {
    form.post(route(routeName('appointments.store')), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('scheduled_at', 'reason');
            selectedDate.value = '';
            toastContainer.value?.success('Appointment booked successfully!');
        },
        onError: (errors) => {
            const first = Object.values(errors)[0];
            toastContainer.value?.error(first ?? 'Failed to book appointment. Please try again.');
        },
    });
};

const requestCancelAppointment = (appointmentId: number) => {
    confirmingCancelId.value = appointmentId;
};

const confirmCancelAppointment = () => {
    if (!confirmingCancelId.value) return;
    const id = confirmingCancelId.value;
    confirmingCancelId.value = null;
    form.patch(route(routeName('appointments.cancel'), id), {
        onSuccess: () => {
            toastContainer.value?.success('Appointment cancelled.');
            router.reload();
        },
        onError: () => {
            toastContainer.value?.error('Failed to cancel appointment.');
        },
    });
};

</script>

<template>
    <Head title="Book Appointment" />

    <ClinicPortalLayout
        brand-title="ADU Dental Clinic"
        brand-tagline="Patient Portal"
        :home-href="route(routeName('appointments.index'))"
        :navigation-items="navigationItems"
        :user-name="studentName || (patientType === 'employee' ? 'Employee' : 'Student')"
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <main class="min-w-0 flex-1">
            <header class="border-b border-slate-200 bg-white px-4 py-4 shadow-sm sm:px-6 lg:px-8">
                <div class="flex items-center justify-between gap-4">
                    <p class="text-sm text-slate-500">
                        Patient Portal <span class="mx-2">></span> <span class="font-semibold text-slate-700">Book Appointment</span>
                    </p>
                    <div class="text-sm text-slate-600">ID {{ studentNumber }}</div>
                </div>
                <p class="mt-2 text-lg font-semibold text-slate-800">Hello, {{ studentName || (patientType === 'employee' ? 'Employee' : 'Student') }}.</p>
            </header>

            <div class="p-4 sm:p-6 lg:p-8">
                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900">My Appointments</h3>
                        <span class="text-xs uppercase tracking-wide text-slate-500">Recent</span>
                    </div>

                    <div v-if="upcomingAppointments.length === 0" class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500">
                        No scheduled appointments yet.
                    </div>

                    <ul v-else class="mt-4 space-y-3">
                        <li
                            v-for="appointment in upcomingAppointments"
                            :key="appointment.id"
                            class="rounded-lg border border-slate-200 px-4 py-3"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">
                                        {{ formatLongDate(appointment.scheduled_at) }} at {{ formatTime(appointment.scheduled_at) }}
                                    </p>
                                    <p class="text-xs text-slate-600">{{ appointment.appointment_type || 'General' }} | {{ appointment.clinic_branch || 'Clinic' }}</p>
                                    <p v-if="appointment.full_name" class="text-xs text-slate-500">{{ appointment.full_name }} ({{ appointment.id_number || studentNumber }})</p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <span
                                        class="rounded-full px-2 py-1 text-xs font-semibold"
                                        :class="appointment.status === 'cancelled' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700'"
                                    >
                                        {{ appointment.status }}
                                    </span>

                                    <button
                                        v-if="appointment.status === 'pending'"
                                        type="button"
                                        class="rounded-md border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100"
                                        @click="requestCancelAppointment(appointment.id)"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        </li>
                    </ul>
                </section>

                <div
                    v-if="status"
                    class="mt-5 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800"
                >
                    {{ status }}
                </div>

                <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <h2 class="text-base font-semibold text-slate-900">Personal Information</h2>

                    <p class="mt-1 text-xs text-slate-500">
                        These details are tied to your account and cannot be edited here.
                    </p>

                    <div class="mt-3 grid gap-4 md:grid-cols-2">
                        <div>
                            <InputLabel for="full_name" value="Full Name (Surname, First Name, M.I.)" />
                            <TextInput
                                id="full_name"
                                type="text"
                                class="mt-1 block w-full cursor-not-allowed bg-slate-100 text-slate-600"
                                v-model="form.full_name"
                                readonly
                                tabindex="-1"
                                aria-readonly="true"
                            />
                            <InputError class="mt-2" :message="form.errors.full_name" />
                        </div>

                        <div>
                            <InputLabel for="id_number" value="ID Number" />
                            <TextInput
                                id="id_number"
                                type="text"
                                inputmode="numeric"
                                pattern="\d{9,10}"
                                maxlength="10"
                                class="mt-1 block w-full cursor-not-allowed bg-slate-100 text-slate-600"
                                v-model="form.id_number"
                                readonly
                                tabindex="-1"
                                aria-readonly="true"
                            />
                            <InputError class="mt-2" :message="form.errors.id_number" />
                        </div>
                    </div>

                    <div class="mt-5 grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
                        <div>
                            <div class="mb-2 flex items-center justify-between">
                                <button
                                    type="button"
                                    class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50"
                                    @click="changeMonth(-1)"
                                >
                                    <
                                </button>
                                <p class="text-sm font-semibold text-slate-700">{{ monthLabel }}</p>
                                <button
                                    type="button"
                                    class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50"
                                    @click="changeMonth(1)"
                                >
                                    >
                                </button>
                            </div>

                            <div class="grid grid-cols-7 text-center text-sm font-semibold text-slate-500">
                                <span>Su</span>
                                <span>Mo</span>
                                <span>Tu</span>
                                <span>We</span>
                                <span>Th</span>
                                <span>Fr</span>
                                <span>Sa</span>
                            </div>

                            <div
                                class="relative mt-2 grid grid-cols-7 overflow-hidden rounded-xl border border-slate-300"
                                :class="availabilityLoadPending ? 'pointer-events-none opacity-60' : ''"
                            >
                                <div
                                    v-if="availabilityLoadPending"
                                    class="absolute inset-0 z-10 flex flex-col items-center justify-center bg-white/60 text-sm font-medium text-slate-700"
                                >
                                    <svg class="mb-2 h-6 w-6 animate-spin text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Loading clinic availability…
                                </div>
                                <button
                                    v-for="day in calendarDays"
                                    :key="day.toISOString()"
                                    type="button"
                                    class="flex min-h-[5rem] flex-col items-center justify-center border-b border-r border-slate-300 p-1.5 text-sm transition relative"
                                    :class="[
                                        isSelectedDate(day)
                                            ? 'bg-blue-700 text-white hover:bg-blue-700'
                                            : isToday(day) && !isSelectedDate(day)
                                            ? 'font-semibold text-red-500'
                                            : 'bg-white text-slate-700',
                                        !isDaySelectable(day)
                                            ? 'bg-slate-100 text-slate-400 opacity-60 cursor-not-allowed'
                                            : isDaySelectable(day)
                                            ? 'hover:bg-slate-50'
                                            : '',
                                    ]"
                                    :disabled="!isDaySelectable(day)"
                                    @click="selectDate(day)"
                                >
                                    <span
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-full text-xs font-semibold"
                                        :class="[
                                            isSelectedDate(day)
                                                ? 'bg-white/20 text-white ring-2 ring-white/40'
                                                : isFullDayBooked(day)
                                                ? 'bg-red-200 text-red-800 ring-1 ring-red-300'
                                                : !isDaySelectable(day)
                                                ? 'bg-slate-200 text-slate-500 ring-1 ring-slate-200'
                                                : isPartiallyBookedDay(day)
                                                ? 'bg-amber-200 text-amber-800 ring-1 ring-amber-300'
                                                : 'bg-blue-100 text-blue-700 ring-1 ring-blue-200',
                                        ]"
                                    >
                                        {{ day.getDate() }}
                                    </span>
                                    <span
                                        v-if="dayLabel(day)"
                                        class="mt-1 block text-center leading-none"
                                        :class="dayLabel(day)!.cls"
                                    >
                                        <span class="block text-xs font-semibold">{{ dayLabel(day)!.main }}</span>
                                        <span class="block text-xs font-normal opacity-80">({{ dayLabel(day)!.sub }})</span>
                                    </span>
                                </button>
                            </div>

                            <p v-if="availabilityLoadError" class="mt-2 text-xs font-medium text-amber-800">
                                {{ availabilityLoadError }}
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Only dates and times the clinic marks open in the master schedule are selectable (closed by default). Openings refresh automatically about every 15 seconds while this page stays open.
                            </p>
                        </div>

                        <aside class="space-y-4">
                            <div>
                                <p class="mb-2 text-sm font-semibold text-slate-700">Type of Appointment</p>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        v-for="(type, index) in appointmentTypes"
                                        :key="type"
                                        type="button"
                                        class="rounded-lg border px-3 py-2 text-sm font-semibold transition"
                                        :class="[
                                            selectedType === type ? 'border-blue-700 bg-blue-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                            index === appointmentTypes.length - 1 && appointmentTypes.length % 2 !== 0 ? 'col-span-2' : '',
                                        ]"
                                        @click="selectedType = type"
                                    >
                                        {{ type }}
                                    </button>
                                </div>
                                <InputError class="mt-2" :message="form.errors.appointment_type" />
                            </div>

                            <div :class="availabilityLoadPending || !availabilitiesReady ? 'pointer-events-none opacity-60' : ''">
                                <p class="mb-2 text-sm font-semibold text-slate-700">Select Time</p>
                                <div class="space-y-2">
                                    <button
                                        v-for="slot in timeSlots"
                                        :key="slot"
                                        type="button"
                                        :disabled="!isTimeSelectable(slot)"
                                        class="w-full rounded-md border px-3 py-2 text-sm font-semibold transition"
                                        :class="[
                                            !isTimeSelectable(slot)
                                                ? 'border-slate-300 bg-slate-100 text-slate-400 cursor-not-allowed'
                                                : selectedTime === slot
                                                ? 'border-blue-700 bg-blue-700 text-white'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                        ]"
                                        @click="selectedTime = slot"
                                    >
                                        <div class="flex items-center justify-between">
                                            <span>
                                                {{
                                                    slot === '13:00'
                                                        ? '01:00 PM'
                                                        : slot === '15:00'
                                                        ? '03:00 PM'
                                                        : `${slot} ${slot === '09:00' ? 'AM' : 'AM'}`
                                                }}
                                            </span>
                                            <span v-if="isTimeBooked(slot)" class="text-xs">Booked</span>
                                        </div>
                                    </button>
                                </div>

                                <p class="mt-2 text-xs text-slate-500">
                                    Timeslots are enabled only when the clinic marks them open.
                                </p>
                                <InputError class="mt-2" :message="form.errors.scheduled_at" />
                            </div>

                            <div>
                                <p class="mb-2 text-sm font-semibold text-slate-700">Clinic Branch</p>
                                <div class="grid grid-cols-3 gap-2">
                                    <button
                                        v-for="branch in clinicBranches"
                                        :key="branch"
                                        type="button"
                                        class="rounded-lg border px-2 py-2 text-sm font-semibold transition"
                                        :class="selectedBranch === branch ? 'border-blue-700 bg-blue-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                                        @click="selectedBranch = branch"
                                    >
                                        {{ branch }}
                                    </button>
                                </div>
                                <InputError class="mt-2" :message="form.errors.clinic_branch" />
                            </div>

                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                                <p class="font-semibold text-slate-700">Appointed Schedule</p>
                                <p class="mt-1 text-slate-600">Date: {{ selectedDate || 'Not selected' }}</p>
                                <p class="text-slate-600">Time: {{ selectedTime }}</p>
                                <p class="text-slate-600">Type: {{ selectedType }}</p>
                                <p class="text-slate-600">Branch: {{ selectedBranch }}</p>
                            </div>

                            <button
                                type="button"
                                class="w-full rounded-lg bg-blue-700 px-3 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-800 disabled:opacity-40"
                                :disabled="form.processing || !canSubmit"
                                @click="submit"
                            >
                                Submit
                            </button>
                        </aside>
                    </div>
                </section>
            </div>
        </main>

        <ConfirmDialog
            :show="confirmingCancelId !== null"
            title="Cancel Appointment"
            message="Are you sure you want to cancel this appointment?"
            confirm-label="Yes, cancel it"
            cancel-label="Keep it"
            :danger="true"
            @confirm="confirmCancelAppointment"
            @cancel="confirmingCancelId = null"
        />
        <ToastContainer ref="toastContainer" />
    </ClinicPortalLayout>
</template>
