<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ExpandableCard from '@/Components/ExpandableCard.vue';
import InputError from '@/Components/InputError.vue';
import Pagination, { type PaginatorLink } from '@/Components/Pagination.vue';
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import { useClinicApi } from '@/composables/useClinicApi';
import {
    usePatientLinks,
    usePatientNavigation,
} from '@/composables/usePatientNavigation';
import { useToast } from '@/composables/useToast';
import { statusTone } from '@/statusTones';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

type Appointment = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string;
    reason: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    rejection_note?: string | null;
};

type ClinicBranch = {
    name: string;
    services: string[];
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    appointments: {
        data: Appointment[];
        links: PaginatorLink[];
        from: number | null;
        to: number | null;
        total: number;
        last_page: number;
    };
    // Set when the patient arrived from a notification: the calendar is then a
    // read-only view of that one booking.
    focusedBooking: Appointment | null;
    focusedBookingMissing: boolean;
    allBookedTimes: Record<string, string[]>;
    bookingHorizonDays: number;
    clinicBranches: ClinicBranch[];
    status?: string;
    notificationCount: number;
    apeEligible?: boolean;
}>();

const routeName = (name: string) => `${props.patientType}.${name}`;

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

const appointmentTypes = ['Cleaning', 'Pasta', 'General'] as const;
const timeSlots = ['09:00', '11:00', '13:00', '15:00'] as const;

const viewingBooking = computed(() => props.focusedBooking !== null);

const focusedDateKey = computed<string>(() => {
    const at = props.focusedBooking?.scheduled_at;
    return at ? formatDateInput(parseAppointmentDate(at)) : '';
});

const initialType = appointmentTypes.find(
    (t) => t === props.focusedBooking?.appointment_type,
);
const selectedType = ref<(typeof appointmentTypes)[number]>(
    initialType ?? 'Cleaning',
);
const selectedBranch = ref<string>(props.focusedBooking?.clinic_branch ?? '');
const selectedTime = ref<(typeof timeSlots)[number]>('11:00');
const selectedDate = ref<string>('');
const initialMonthDate = props.focusedBooking?.scheduled_at
    ? parseAppointmentDate(props.focusedBooking.scheduled_at)
    : new Date();
const currentMonth = ref(
    new Date(initialMonthDate.getFullYear(), initialMonthDate.getMonth(), 1),
);

// --- Service -> Satellite flow: a satellite is pickable only if it offers the selected service. ---
const isBranchAvailableForType = (branch: ClinicBranch): boolean => {
    return branch.services.includes(selectedType.value);
};

const availableBranchesForType = computed(() =>
    props.clinicBranches.filter(isBranchAvailableForType),
);

watch(
    selectedType,
    () => {
        const current = props.clinicBranches.find(
            (b) => b.name === selectedBranch.value,
        );
        if (!current || !isBranchAvailableForType(current)) {
            selectedBranch.value =
                availableBranchesForType.value[0]?.name ?? '';
        }
    },
    { immediate: true },
);

const form = useForm({
    full_name: props.studentName ?? '',
    id_number: String(props.studentNumber),
    scheduled_at: '',
    appointment_type: selectedType.value,
    clinic_branch: selectedBranch.value,
    reason: '',
});

// --- Availability API (Closed-by-Default): clinic.availabilities.index only, scoped to the selected satellite ---
const { availabilities, loadAvailabilities } = useClinicApi(
    () => selectedBranch.value || null,
);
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

const bookedTimesForBranch = computed<string[]>(
    () => props.allBookedTimes[selectedBranch.value] ?? [],
);

const bookedTimesForDate = (dateKey: string): Set<string> => {
    const times = new Set<string>();
    bookedTimesForBranch.value.forEach((dateTime: string) => {
        const d = parseAppointmentDate(dateTime);
        if (formatDateInput(d) === dateKey) {
            times.add(
                `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`,
            );
        }
    });
    return times;
};

const isDaySelectable = (date: Date) => {
    // Notification view is read-only: no date can be picked.
    if (viewingBooking.value) return false;
    if (!selectedBranch.value) return false;
    if (availabilityLoadPending.value || !availabilitiesReady.value)
        return false;
    if (!isCurrentMonth(date)) return false;
    if (isPastDay(date)) return false;
    if (isBeyondHorizon(date)) return false;
    const dateKey = formatDateInput(date);
    const booked = bookedTimesForDate(dateKey);
    return timeSlots.some(
        (slot) => isTimeOpenFromApi(dateKey, slot) && !booked.has(slot),
    );
};

const isTimeSelectable = (slot: string) => {
    if (!selectedDate.value) return false;
    if (availabilityLoadPending.value || !availabilitiesReady.value)
        return false;
    if (!isTimeOpenFromApi(selectedDate.value, slot)) return false;
    return !isTimeBooked(slot);
};

const monthLabel = computed(() => {
    return currentMonth.value.toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
    });
});

const weekdayLabels = ['Mo', 'Tu', 'We', 'Th', 'Fr'];

const isCurrentMonth = (date: Date) => {
    return (
        date.getMonth() === currentMonth.value.getMonth() &&
        date.getFullYear() === currentMonth.value.getFullYear()
    );
};

/**
 * Monday-Friday grid only: build full weeks from the API, drop Sat/Sun (day 0 and 6),
 * then null-out any cell outside the selected month so only that month's dates render
 * (leading/trailing weeks show as blank cells instead of adjacent-month dates).
 */
const calendarDays = computed(() => {
    const startOfMonth = new Date(
        currentMonth.value.getFullYear(),
        currentMonth.value.getMonth(),
        1,
    );
    const startOffset = startOfMonth.getDay();
    const gridStart = new Date(startOfMonth);

    gridStart.setDate(startOfMonth.getDate() - startOffset);

    return Array.from({ length: 42 }, (_, index) => {
        const date = new Date(gridStart);
        date.setDate(gridStart.getDate() + index);
        return date;
    })
        .filter((date) => date.getDay() !== 0 && date.getDay() !== 6)
        .map((date) => (isCurrentMonth(date) ? date : null));
});

/** Poll interval while this page is open — picks up staff opening slots without a manual refresh. */
const AVAILABILITY_POLL_MS = 15_000;

function reconcileSelectionAfterAvailabilityChange() {
    if (
        selectedDate.value &&
        !isDayOpenFromApi(new Date(selectedDate.value + 'T00:00:00'))
    ) {
        selectedDate.value = '';
        selectedTime.value = timeSlots[0];
    } else if (
        selectedDate.value &&
        !isTimeOpenFromApi(selectedDate.value, selectedTime.value)
    ) {
        const firstOpen = timeSlots.find((s) =>
            isTimeOpenFromApi(selectedDate.value, s),
        );
        selectedTime.value = (firstOpen ??
            timeSlots[0]) as (typeof timeSlots)[number];
    }
}

/** Bumped on every call so a superseded request's own resolution can't clobber UI state set by a newer one. */
let availabilityRequestToken = 0;

async function refreshAvailability(showFullSpinner: boolean) {
    if (!selectedBranch.value) return;
    // A silent background refresh (poll/focus/visibility) must never cut in front of
    // an in-flight foreground load — bumping the token here would orphan that load's
    // own token check below, leaving availabilityLoadPending stuck true forever (the
    // calendar stays hidden under the spinner overlay until something else, like the
    // user changing months, happens to resolve with an uncontested token).
    if (!showFullSpinner && availabilityLoadPending.value) return;
    const days = calendarDays.value.filter((d): d is Date => d !== null);
    if (!days.length) return;

    const startKey = formatDateInput(days[0]);
    const endKey = formatDateInput(days[days.length - 1]);

    const requestToken = ++availabilityRequestToken;

    if (showFullSpinner) {
        availabilityLoadPending.value = true;
        availabilitiesReady.value = false;
        availabilityLoadError.value = null;
    }

    const ok = await loadAvailabilities(startKey, endKey);

    // A newer refreshAvailability call has started (e.g. the branch changed again
    // mid-flight) — its own resolution owns the UI state from here, not this one.
    if (requestToken !== availabilityRequestToken) return;

    if (showFullSpinner) {
        availabilitiesReady.value = ok;
        availabilityLoadPending.value = false;
        if (!ok) {
            availabilityLoadError.value =
                'Could not load clinic hours. Dates stay unavailable until this succeeds.';
        }
    }

    if (ok) {
        availabilityLoadError.value = null;
        reconcileSelectionAfterAvailabilityChange();
    }
}

watch(currentMonth, () => void refreshAvailability(true), { immediate: true });

/** Selected satellite changed: the calendar must only ever reflect that satellite's own schedule. */
watch(selectedBranch, () => {
    selectedDate.value = '';
    availabilities.value = {};
    void refreshAvailability(true);
});

let availabilityPollTimer: ReturnType<typeof setInterval> | null = null;
let availabilityFocusDebounce: ReturnType<typeof setTimeout> | null = null;

function onAvailabilityVisibilityChange() {
    if (document.visibilityState !== 'visible') return;
    void refreshAvailability(false);
}

function onAvailabilityWindowFocus() {
    if (availabilityFocusDebounce) clearTimeout(availabilityFocusDebounce);
    availabilityFocusDebounce = setTimeout(() => {
        if (document.visibilityState === 'visible')
            void refreshAvailability(false);
    }, 400);
}

onMounted(() => {
    availabilityPollTimer = setInterval(() => {
        if (document.visibilityState !== 'visible') return;
        void refreshAvailability(false);
    }, AVAILABILITY_POLL_MS);
    document.addEventListener(
        'visibilitychange',
        onAvailabilityVisibilityChange,
    );
    window.addEventListener('focus', onAvailabilityWindowFocus);
});

onUnmounted(() => {
    if (availabilityPollTimer !== null) clearInterval(availabilityPollTimer);
    document.removeEventListener(
        'visibilitychange',
        onAvailabilityVisibilityChange,
    );
    window.removeEventListener('focus', onAvailabilityWindowFocus);
    if (availabilityFocusDebounce) clearTimeout(availabilityFocusDebounce);
});

const canSubmit = computed(() => {
    if (viewingBooking.value) return false;
    return selectedBranch.value !== '' && selectedDate.value !== '';
});

// Every appointment on this page, whatever its status; the card previews the first three.
const appointmentRows = computed(() => props.appointments.data);
const expandedView = ref(false);

const bookedCountByDate = computed(() => {
    const counts = new Map<string, number>();
    bookedTimesForBranch.value.forEach((dateTime: string) => {
        const date = parseAppointmentDate(dateTime);
        const formatted = formatDateInput(date);
        const current = counts.get(formatted) ?? 0;
        counts.set(formatted, current + 1);
    });
    return counts;
});

const dayBookingState = (
    date: Date,
): 'open' | 'partial' | 'full' | 'closed' => {
    const dateKey = formatDateInput(date);
    const count = bookedCountByDate.value.get(dateKey) ?? 0;
    const dayAvail = availabilities.value[dateKey];
    const openSlotCount = dayAvail?.is_open
        ? timeSlots.filter((slot) => dayAvail.slots?.[slot]?.open).length
        : 0;

    if (openSlotCount === 0) return 'closed';
    if (count >= openSlotCount) return 'full';
    if (count > 0) return 'partial';
    return 'open';
};

const isFullDayBooked = (date: Date): boolean =>
    dayBookingState(date) === 'full';
const isPartiallyBookedDay = (date: Date): boolean =>
    dayBookingState(date) === 'partial';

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
    const normalized = dateTime.includes('T')
        ? dateTime.replace('T', ' ').slice(0, 19)
        : dateTime.slice(0, 19);
    const [datePart, timePart] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute, second] = (timePart ?? '00:00:00')
        .split(':')
        .map(Number);

    return new Date(
        year,
        (month ?? 1) - 1,
        day ?? 1,
        hour ?? 0,
        minute ?? 0,
        second ?? 0,
    );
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

const formatSlotLabel = (slot: string): string => {
    return parseAppointmentDate(`2000-01-01 ${slot}:00`).toLocaleTimeString(
        'en-US',
        {
            hour: '2-digit',
            minute: '2-digit',
            hour12: true,
        },
    );
};

const isPastDay = (date: Date): boolean => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return date < today;
};

/** Past the last day the server accepts (today + bookingHorizonDays). */
const isBeyondHorizon = (date: Date): boolean => {
    const lastDay = new Date();
    lastDay.setHours(0, 0, 0, 0);
    lastDay.setDate(lastDay.getDate() + props.bookingHorizonDays);
    return date > lastDay;
};

const isToday = (date: Date) => {
    const now = new Date();

    return (
        date.getDate() === now.getDate() &&
        date.getMonth() === now.getMonth() &&
        date.getFullYear() === now.getFullYear()
    );
};

const isSelectedDate = (date: Date) => {
    if (viewingBooking.value) return focusedDateKey.value === formatDateInput(date);
    return selectedDate.value === formatDateInput(date);
};

// --- Time Slot Modal: opens on picking an available date, replaces the old side panel ---
const isTimeModalOpen = ref(false);
const modalSelectedTime = ref<(typeof timeSlots)[number] | ''>('');

const selectDate = (date: Date) => {
    if (!isDaySelectable(date)) return;

    selectedDate.value = formatDateInput(date);

    const firstOpen = timeSlots.find(
        (s) => isTimeOpenFromApi(selectedDate.value, s) && !isTimeBooked(s),
    );
    modalSelectedTime.value = (firstOpen ??
        selectedTime.value) as (typeof timeSlots)[number];
    isTimeModalOpen.value = true;
};

const closeTimeModal = () => {
    isTimeModalOpen.value = false;
};

const saveTimeModal = () => {
    if (!modalSelectedTime.value) return;
    selectedTime.value = modalSelectedTime.value;
    isTimeModalOpen.value = false;
};

const changeMonth = (delta: number) => {
    currentMonth.value = new Date(
        currentMonth.value.getFullYear(),
        currentMonth.value.getMonth() + delta,
        1,
    );
};

const confirmingCancelId = ref<number | null>(null);
const { success: toastSuccess, error: toastError } = useToast();

const submit = () => {
    if (viewingBooking.value) return;
    form.post(route(routeName('appointments.store')), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('scheduled_at', 'reason');
            selectedDate.value = '';
            toastSuccess('Appointment booked successfully!');
        },
        onError: (errors) => {
            const first = Object.values(errors)[0];
            toastError(
                first ?? 'Failed to book appointment. Please try again.',
            );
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
            toastSuccess('Appointment cancelled.');
            router.reload();
        },
        onError: () => {
            toastError('Failed to cancel appointment.');
        },
    });
};
</script>

<template>
    <Head title="Book Appointment" />

    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="
            studentName || (patientType === 'employee' ? 'Employee' : 'Student')
        "
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <PortalPageTitle icon="calendar" title="Book Appointment" />
        <div class="min-w-0 flex-1">
            <div class="space-y-5 p-4 sm:p-6 lg:p-8">
                <ExpandableCard
                    v-if="!focusedBooking"
                    title="My Appointments"
                    heading-level="h3"
                    :expandable="appointments.total > 3"
                    @toggle="expandedView = $event"
                >
                    <template #header-extra>
                        <span
                            class="text-xs uppercase tracking-wide text-slate-500"
                            >Recent</span
                        >
                    </template>

                    <div
                        v-if="appointmentRows.length === 0"
                        class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500"
                    >
                        No scheduled appointments yet.
                    </div>

                    <ul v-else class="mt-4 space-y-3">
                        <li
                            v-for="appointment in expandedView ? appointmentRows : appointmentRows.slice(0, 3)"
                            :key="appointment.id"
                            class="rounded-lg border border-slate-200 px-4 py-3"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-3"
                            >
                                <div>
                                    <p
                                        class="text-sm font-semibold text-slate-800"
                                    >
                                        {{
                                            formatLongDate(
                                                appointment.scheduled_at,
                                            )
                                        }}
                                        at
                                        {{
                                            formatTime(appointment.scheduled_at)
                                        }}
                                    </p>
                                    <p class="text-xs text-slate-600">
                                        {{
                                            appointmentTypeLabel(
                                                appointment.appointment_type ||
                                                    'General',
                                            )
                                        }}
                                        |
                                        {{
                                            appointment.clinic_branch ||
                                            'Clinic'
                                        }}
                                    </p>
                                    <p
                                        v-if="appointment.full_name"
                                        class="text-xs text-slate-500"
                                    >
                                        {{ appointment.full_name }} ({{
                                            appointment.id_number ||
                                            studentNumber
                                        }})
                                    </p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <StatusBadge
                                        class="capitalize"
                                        :tone="statusTone(appointment.status)"
                                        >{{ appointment.status }}</StatusBadge
                                    >

                                    <button
                                        v-if="appointment.status === 'pending'"
                                        type="button"
                                        class="rounded-md border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100"
                                        @click="
                                            requestCancelAppointment(
                                                appointment.id,
                                            )
                                        "
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        </li>
                    </ul>
                    <template #expanded-footer>
                        <Pagination
                            :from="appointments.from"
                            :to="appointments.to"
                            :total="appointments.total"
                            :last-page="appointments.last_page"
                            :links="appointments.links"
                        />
                    </template>
                </ExpandableCard>

                <div
                    v-if="status"
                    class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800"
                >
                    {{ status }}
                </div>

                <div
                    v-if="focusedBookingMissing"
                    class="mt-5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-800"
                >
                    That booking is no longer available. You can book a new appointment below.
                </div>

                <section
                    v-if="focusedBooking"
                    class="mt-5 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">
                                Booking details
                            </h3>
                            <p class="mt-2 text-sm font-semibold text-slate-800">
                                {{ formatLongDate(focusedBooking.scheduled_at) }}
                                at
                                {{ formatTime(focusedBooking.scheduled_at) }}
                            </p>
                            <p class="text-xs text-slate-600">
                                {{ appointmentTypeLabel(focusedBooking.appointment_type || 'General') }}
                                |
                                {{ focusedBooking.clinic_branch || 'Clinic' }}
                            </p>
                            <p v-if="focusedBooking.reason" class="mt-1 text-xs text-slate-500">
                                {{ focusedBooking.reason }}
                            </p>
                        </div>
                        <StatusBadge
                            class="capitalize"
                            :tone="statusTone(focusedBooking.status)"
                            >{{ focusedBooking.status }}</StatusBadge
                        >
                    </div>
                    <p
                        v-if="focusedBooking.rejection_note"
                        class="mt-3 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-700 ring-1 ring-slate-200"
                    >
                        <span class="font-semibold">Clinic remark:</span>
                        {{ focusedBooking.rejection_note }}
                    </p>
                    <p class="mt-3 text-xs text-slate-500">
                        You are viewing this booking from a notification, so the calendar below is read-only.
                    </p>
                    <Link
                        :href="route(routeName('appointments.index'))"
                        class="mt-3 inline-flex rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Book a new appointment
                    </Link>
                </section>

                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <!-- Type of Appointment: selected first, drives which satellites are pickable -->
                    <div>
                        <p class="mb-2 text-sm font-semibold text-slate-700">
                            Type of Appointment
                        </p>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="type in appointmentTypes"
                                :key="type"
                                type="button"
                                :disabled="viewingBooking"
                                class="rounded-lg border px-3 py-2 text-sm font-semibold transition disabled:cursor-not-allowed"
                                :class="
                                    selectedType === type
                                        ? 'border-brand-700 bg-brand-700 text-white'
                                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                "
                                @click="selectedType = type"
                            >
                                {{ appointmentTypeLabel(type) }}
                            </button>
                        </div>
                        <InputError
                            class="mt-2"
                            :message="form.errors.appointment_type"
                        />
                    </div>

                    <!-- Clinic Satellite: moved above the calendar, dimmed when it doesn't offer the selected service -->
                    <div class="mt-5">
                        <p class="mb-2 text-sm font-semibold text-slate-700">
                            Clinic Satellite
                        </p>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="branch in props.clinicBranches"
                                :key="branch.name"
                                type="button"
                                :disabled="viewingBooking || !isBranchAvailableForType(branch)"
                                class="rounded-lg border px-2 py-2 text-sm font-semibold transition"
                                :class="[
                                    !isBranchAvailableForType(branch)
                                        ? 'cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400 opacity-50'
                                        : selectedBranch === branch.name
                                          ? 'border-brand-700 bg-brand-700 text-white'
                                          : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                ]"
                                :title="
                                    !isBranchAvailableForType(branch)
                                        ? `${branch.name} does not offer ${selectedType}`
                                        : branch.name
                                "
                                @click="selectedBranch = branch.name"
                            >
                                {{ branch.name }}
                            </button>
                        </div>
                        <p
                            v-if="availableBranchesForType.length === 0"
                            class="mt-2 text-xs font-medium text-amber-800"
                        >
                            No clinic satellite currently offers this service.
                        </p>
                        <InputError
                            class="mt-2"
                            :message="form.errors.clinic_branch"
                        />
                    </div>

                    <!-- Calendar legend -->
                    <div
                        class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-600"
                    >
                        <span class="flex items-center gap-1.5">
                            <span
                                class="h-3 w-3 rounded-full bg-blue-200 ring-1 ring-blue-300"
                            ></span>
                            Available
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span
                                class="h-3 w-3 rounded-full bg-amber-300 ring-1 ring-amber-400"
                            ></span>
                            Some slots booked
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span
                                class="h-3 w-3 rounded-full bg-red-300 ring-1 ring-red-400"
                            ></span>
                            Fully booked
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span
                                class="h-3 w-3 rounded-full bg-brand-700"
                            ></span>
                            Selected
                        </span>
                    </div>

                    <div class="mt-3">
                        <div
                            v-if="!selectedBranch"
                            class="rounded-md border border-dashed border-slate-300 px-3 py-6 text-center text-sm text-slate-500"
                        >
                            Select a clinic satellite to view its schedule.
                        </div>

                        <template v-else>
                            <div class="mb-2 flex items-center justify-between">
                                <button
                                    type="button"
                                    class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="availabilityLoadPending"
                                    @click="changeMonth(-1)"
                                >
                                    <
                                </button>
                                <p class="text-sm font-semibold text-slate-700">
                                    {{ monthLabel }}
                                </p>
                                <button
                                    type="button"
                                    class="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="availabilityLoadPending"
                                    @click="changeMonth(1)"
                                >
                                    >
                                </button>
                            </div>

                            <div
                                class="grid grid-cols-5 text-center text-sm font-semibold text-slate-500"
                            >
                                <span
                                    v-for="label in weekdayLabels"
                                    :key="label"
                                    >{{ label }}</span
                                >
                            </div>

                            <div
                                class="relative mt-2 grid grid-cols-5 overflow-hidden rounded-lg border border-slate-300"
                                :class="
                                    availabilityLoadPending
                                        ? 'pointer-events-none opacity-60'
                                        : ''
                                "
                            >
                                <div
                                    v-if="availabilityLoadPending"
                                    class="absolute inset-0 z-10 flex flex-col items-center justify-center bg-white/60 text-sm font-medium text-slate-700"
                                >
                                    <svg
                                        class="mb-2 h-6 w-6 animate-spin text-brand-700"
                                        xmlns="http://www.w3.org/2000/svg"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                    >
                                        <circle
                                            class="opacity-25"
                                            cx="12"
                                            cy="12"
                                            r="10"
                                            stroke="currentColor"
                                            stroke-width="4"
                                        ></circle>
                                        <path
                                            class="opacity-75"
                                            fill="currentColor"
                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                                        ></path>
                                    </svg>
                                    Loading clinic availability…
                                </div>
                                <template
                                    v-for="(day, index) in calendarDays"
                                    :key="
                                        day
                                            ? day.toISOString()
                                            : `blank-${index}`
                                    "
                                >
                                    <button
                                        v-if="day"
                                        type="button"
                                        class="relative flex min-h-[5rem] flex-col items-center justify-center border-b border-r border-slate-300 p-1.5 text-sm transition"
                                        :class="[
                                            isSelectedDate(day)
                                                ? 'bg-brand-700 text-white hover:bg-brand-800'
                                                : isToday(day) &&
                                                    !isSelectedDate(day)
                                                  ? 'font-semibold text-red-500'
                                                  : dayBookingState(day) ===
                                                      'full'
                                                    ? 'bg-red-50 text-slate-700'
                                                    : dayBookingState(day) ===
                                                        'partial'
                                                      ? 'bg-amber-50 text-slate-700'
                                                      : isDaySelectable(day)
                                                        ? 'bg-blue-50/50 text-slate-700'
                                                        : 'bg-white text-slate-700',
                                            viewingBooking
                                                ? isSelectedDate(day)
                                                    ? 'cursor-default'
                                                    : 'cursor-not-allowed bg-slate-100 opacity-50'
                                                : !isDaySelectable(day)
                                                  ? 'cursor-not-allowed opacity-60'
                                                  : 'hover:bg-slate-50',
                                        ]"
                                        :disabled="!isDaySelectable(day)"
                                        :aria-current="viewingBooking && isSelectedDate(day) ? 'date' : undefined"
                                        @click="selectDate(day)"
                                    >
                                        <span
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-full text-xs font-semibold"
                                            :class="[
                                                isSelectedDate(day)
                                                    ? 'bg-white/20 text-white ring-2 ring-white/40'
                                                    : viewingBooking
                                                      ? 'bg-slate-200 text-slate-400 ring-1 ring-slate-200'
                                                      : isFullDayBooked(day)
                                                      ? 'bg-red-200 text-red-800 ring-1 ring-red-300'
                                                      : !isDaySelectable(day)
                                                        ? 'bg-slate-200 text-slate-500 ring-1 ring-slate-200'
                                                        : isPartiallyBookedDay(
                                                                day,
                                                            )
                                                          ? 'bg-amber-200 text-amber-800 ring-1 ring-amber-300'
                                                          : 'bg-blue-100 text-blue-700 ring-1 ring-blue-200',
                                            ]"
                                        >
                                            {{ day.getDate() }}
                                        </span>
                                    </button>
                                    <div
                                        v-else
                                        class="min-h-[5rem] border-b border-r border-slate-300 bg-white"
                                    ></div>
                                </template>
                            </div>

                            <p
                                v-if="availabilityLoadError"
                                class="mt-2 text-xs font-medium text-amber-800"
                            >
                                {{ availabilityLoadError }}
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Only dates and times the clinic marks open in
                                the master schedule are selectable (closed by
                                default). Openings refresh automatically about
                                every 15 seconds while this page stays open.
                            </p>
                        </template>
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div
                            class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm"
                        >
                            <p class="font-semibold text-slate-700">
                                Appointed Schedule
                            </p>
                            <p class="mt-1 text-slate-600">
                                Date: {{ selectedDate || 'Not selected' }}
                            </p>
                            <p class="text-slate-600">
                                Time:
                                {{
                                    selectedDate ? selectedTime : 'Not selected'
                                }}
                            </p>
                            <p class="text-slate-600">
                                Type: {{ appointmentTypeLabel(selectedType) }}
                            </p>
                            <p class="text-slate-600">
                                Satellite:
                                {{ selectedBranch || 'Not selected' }}
                            </p>
                        </div>

                        <button
                            type="button"
                            class="h-fit w-full self-end rounded-lg bg-brand-700 px-3 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-800 disabled:opacity-40"
                            :disabled="form.processing || !canSubmit"
                            @click="submit"
                        >
                            Submit
                        </button>
                    </div>
                </section>
            </div>
        </div>

        <!-- Time Slot Modal: opened by picking a date on the calendar -->
        <div
            v-if="isTimeModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
        >
            <div class="w-full max-w-sm rounded-lg bg-white p-5 shadow-xl">
                <div class="flex items-start justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">
                            Select Time
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ selectedDate }} · {{ selectedBranch }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Close"
                        @click="closeTimeModal"
                    >
                        ✕
                    </button>
                </div>

                <div class="mt-4 space-y-2">
                    <button
                        v-for="slot in timeSlots"
                        :key="slot"
                        type="button"
                        :disabled="!isTimeSelectable(slot)"
                        class="w-full rounded-md border px-3 py-2 text-sm font-semibold transition"
                        :class="[
                            !isTimeSelectable(slot)
                                ? 'cursor-not-allowed border-slate-300 bg-slate-100 text-slate-400'
                                : modalSelectedTime === slot
                                  ? 'border-brand-700 bg-brand-700 text-white'
                                  : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                        ]"
                        @click="modalSelectedTime = slot"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span>{{ formatSlotLabel(slot) }}</span>
                            <span v-if="isTimeBooked(slot)" class="text-xs"
                                >Booked</span
                            >
                        </div>
                    </button>
                    <InputError
                        class="mt-2"
                        :message="form.errors.scheduled_at"
                    />
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        @click="closeTimeModal"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-40"
                        :disabled="!modalSelectedTime"
                        @click="saveTimeModal"
                    >
                        Save
                    </button>
                </div>
            </div>
        </div>

        <ConfirmDialog
            :show="confirmingCancelId !== null"
            title="Cancel this appointment?"
            message="The slot is released and the student is notified. This cannot be undone."
            confirm-label="Cancel appointment"
            cancel-label="Keep it"
            icon="x-circle"
            tone="warning"
            @confirm="confirmCancelAppointment"
            @cancel="confirmingCancelId = null"
        />
    </ClinicPortalLayout>
</template>
