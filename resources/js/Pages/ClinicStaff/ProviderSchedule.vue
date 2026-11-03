<script setup lang="ts">
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import MonthCalendar from '@/Components/MonthCalendar.vue';
import { useProviderSchedule } from '@/composables/useProviderSchedule';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import type {
    AppointmentStatus,
    ProviderSummary,
    ScheduledAppointment,
    Specialty,
} from '@/types/schedule';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    specialty: Specialty;
    summary: ProviderSummary;
    clinicBranch: string | null;
}>();

const {
    currentMonth,
    selectedDate,
    appointmentsByDate,
    appointmentAtSlot,
    bookedCount,
    isLoading,
    slotTimes,
    parseScheduledAt,
} = useProviderSchedule(props.specialty);

const specialtyLabel = computed(() =>
    props.specialty === 'physician' ? 'Physician Schedule' : 'Dentist Schedule',
);

const specialtyIcon = computed(() =>
    props.specialty === 'physician' ? 'stethoscope' : 'tooth',
);

const selectedDayLabel = computed(() => {
    if (!selectedDate.value) return { weekday: '—', date: '—' };
    const [year, month, day] = selectedDate.value.split('-').map(Number);
    const d = new Date(year, (month ?? 1) - 1, day ?? 1);
    return {
        weekday: d.toLocaleDateString('en-US', { weekday: 'long' }),
        date: d.toLocaleDateString('en-US', {
            month: 'long',
            day: 'numeric',
            year: 'numeric',
        }),
    };
});

function formatSlotTime(slot: string): string {
    const [h, m] = slot.split(':').map(Number);
    const d = new Date(2000, 0, 1, h ?? 0, m ?? 0);
    return d.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

const DENTAL_APPOINTMENT_TYPES = ['Cleaning', 'Pasta'];

function goToConsultation(appointment: ScheduledAppointment): void {
    const isDental = DENTAL_APPOINTMENT_TYPES.includes(
        appointment.appointment_type ?? '',
    );
    const routeName = isDental
        ? 'clinic-staff.odontogram'
        : 'clinical.triage.index';

    router.visit(
        route(routeName, {
            student_number: appointment.student_number,
            appointment_id: appointment.id,
        }),
    );
}

const STATUS_OPTIONS: { value: AppointmentStatus; label: string }[] = [
    { value: 'approved', label: 'Approved' },
    { value: 'completed', label: 'Done' },
    { value: 'missed', label: 'Missed' },
];

const statusSaving = ref<number | null>(null);
// Id of the appointment whose last status update failed; shown inline.
const statusError = ref<number | null>(null);

function statusClass(status: AppointmentStatus): string {
    if (status === 'completed')
        return 'border-emerald-300 bg-emerald-100 text-emerald-800';
    if (status === 'missed') return 'border-rose-300 bg-rose-100 text-rose-800';
    return 'border-brand bg-brand text-white';
}

const statusOptionLabel = (status: AppointmentStatus): string =>
    STATUS_OPTIONS.find((option) => option.value === status)?.label ?? status;

const pendingStatusChange = ref<{
    appointment: ScheduledAppointment;
    next: AppointmentStatus;
} | null>(null);

function startStatusChange(
    appointment: ScheduledAppointment,
    event: Event,
): void {
    const select = event.target as HTMLSelectElement;
    const next = select.value as AppointmentStatus;
    // The select is bound to appointment.status, so simply not applying the
    // change leaves it showing the original value — no manual revert needed.
    if (next === appointment.status) return;
    pendingStatusChange.value = { appointment, next };
}

function cancelStatusChange(): void {
    if (statusSaving.value !== null) return;
    pendingStatusChange.value = null;
}

async function confirmStatusChange(): Promise<void> {
    const pending = pendingStatusChange.value;
    if (!pending) return;
    const { appointment, next } = pending;
    const csrf =
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? '';

    statusError.value = null;
    statusSaving.value = appointment.id;
    try {
        const res = await fetch(
            route('clinic.appointments.status', {
                studentAppointment: appointment.id,
            }),
            {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ status: next }),
            },
        );
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        appointment.status = next;
    } catch {
        // Left unchanged; the select still reflects the original status.
        statusError.value = appointment.id;
    } finally {
        statusSaving.value = null;
        pendingStatusChange.value = null;
    }
}
</script>

<template>
    <Head :title="specialtyLabel" />

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <!-- Header card (Clinic Master Schedule style) -->
        <section
            class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-4">
                    <div
                        class="flex h-14 w-14 items-center justify-center rounded-lg bg-brand text-white shadow"
                    >
                        <AppIcon :name="specialtyIcon" class="h-7 w-7" />
                    </div>
                    <div>
                        <h1
                            class="text-xl font-black tracking-tight text-ink sm:text-[28px]"
                        >
                            {{ specialtyLabel }}
                        </h1>
                        <p
                            v-if="props.clinicBranch"
                            class="mt-1 text-xs font-semibold text-slate-500"
                        >
                            Viewing: {{ props.clinicBranch }}
                        </p>
                    </div>
                </div>

                <!-- Stats chips -->
                <div class="flex items-center gap-3">
                    <div
                        class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-center shadow-sm"
                    >
                        <p class="text-2xl font-bold text-slate-800">
                            {{ summary.thisMonth }}
                        </p>
                        <p
                            class="mt-0.5 text-xs font-semibold uppercase tracking-wider text-slate-600"
                        >
                            This Month
                        </p>
                    </div>
                    <div
                        class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-center shadow-sm"
                    >
                        <p class="text-2xl font-bold text-brand">
                            {{ summary.today }}
                        </p>
                        <p
                            class="mt-0.5 text-xs font-semibold uppercase tracking-wider text-slate-600"
                        >
                            Today
                        </p>
                    </div>
                    <div
                        class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-center shadow-sm"
                    >
                        <p class="text-2xl font-bold text-amber-700">
                            {{ summary.pending }}
                        </p>
                        <p
                            class="mt-0.5 text-xs font-semibold uppercase tracking-wider text-amber-700"
                        >
                            Pending
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Calendar + Day Schedule grid -->
        <div
            class="mt-6 gap-6 lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start"
        >
            <!-- Left: Calendar -->
            <section
                class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
            >
                <MonthCalendar
                    v-model="selectedDate"
                    :current-month="currentMonth"
                    :appointments-by-date="appointmentsByDate"
                    :is-loading="isLoading"
                    @update:current-month="(m) => (currentMonth = m)"
                />
            </section>

            <!-- Right: Day schedule (scrolls internally) -->
            <section
                class="mt-6 max-h-[calc(100vh-16rem)] overflow-y-auto rounded-lg border border-slate-200 bg-white p-5 shadow-sm lg:mt-0"
            >
                <!-- Panel header -->
                <div class="mb-5 flex items-center gap-2">
                    <svg
                        class="h-4 w-4 text-slate-600"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        viewBox="0 0 24 24"
                    >
                        <rect
                            x="3"
                            y="4"
                            width="18"
                            height="18"
                            rx="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                        <line
                            x1="16"
                            y1="2"
                            x2="16"
                            y2="6"
                            stroke-linecap="round"
                        />
                        <line
                            x1="8"
                            y1="2"
                            x2="8"
                            y2="6"
                            stroke-linecap="round"
                        />
                        <line
                            x1="3"
                            y1="10"
                            x2="21"
                            y2="10"
                            stroke-linecap="round"
                        />
                    </svg>
                    <span
                        class="text-xs font-semibold uppercase tracking-widest text-slate-600"
                        >Day Schedule</span
                    >
                </div>

                <h2 class="text-2xl font-bold text-slate-900">
                    {{ selectedDayLabel.weekday }}
                </h2>
                <p class="mb-5 text-sm text-slate-500">
                    {{ selectedDayLabel.date }}
                </p>

                <!-- Time slots -->
                <div class="space-y-3">
                    <div v-for="slot in slotTimes" :key="slot">
                        <p class="mb-1.5 text-xs font-semibold text-slate-500">
                            {{ formatSlotTime(slot) }}
                        </p>

                        <!-- Appointment card -->
                        <div
                            v-if="appointmentAtSlot(slot)"
                            class="w-full rounded-lg border px-4 py-3 text-left transition"
                            :class="
                                appointmentAtSlot(slot)!.status === 'approved'
                                    ? 'cursor-pointer border-brand-sky bg-brand-tint hover:border-brand hover:bg-brand-sky/30'
                                    : 'border-slate-200 bg-slate-50'
                            "
                            @click="
                                appointmentAtSlot(slot)!.status ===
                                    'approved' &&
                                goToConsultation(appointmentAtSlot(slot)!)
                            "
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div
                                    class="min-w-0 rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                    :role="
                                        appointmentAtSlot(slot)!.status ===
                                        'approved'
                                            ? 'button'
                                            : undefined
                                    "
                                    :tabindex="
                                        appointmentAtSlot(slot)!.status ===
                                        'approved'
                                            ? 0
                                            : undefined
                                    "
                                    :aria-label="
                                        appointmentAtSlot(slot)!.status ===
                                        'approved'
                                            ? `Open consultation for ${appointmentAtSlot(slot)!.full_name}, ${formatSlotTime(slot)}`
                                            : undefined
                                    "
                                    @keydown.enter.prevent="
                                        appointmentAtSlot(slot)!.status ===
                                            'approved' &&
                                        goToConsultation(appointmentAtSlot(slot)!)
                                    "
                                    @keydown.space.prevent="
                                        appointmentAtSlot(slot)!.status ===
                                            'approved' &&
                                        goToConsultation(appointmentAtSlot(slot)!)
                                    "
                                >
                                    <p
                                        class="truncate text-sm font-semibold text-slate-900"
                                    >
                                        {{ appointmentAtSlot(slot)!.full_name }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ appointmentAtSlot(slot)!.id_number }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{
                                            appointmentAtSlot(slot)!
                                                .clinic_branch
                                        }}
                                        ·
                                        {{
                                            appointmentTypeLabel(
                                                appointmentAtSlot(slot)!
                                                    .appointment_type,
                                            )
                                        }}
                                    </p>
                                    <p
                                        v-if="appointmentAtSlot(slot)!.reason"
                                        class="mt-1 truncate text-xs italic text-slate-600"
                                    >
                                        {{ appointmentAtSlot(slot)!.reason }}
                                    </p>
                                </div>
                                <select
                                    :value="appointmentAtSlot(slot)!.status"
                                    :disabled="
                                        statusSaving ===
                                        appointmentAtSlot(slot)!.id
                                    "
                                    class="min-h-[44px] shrink-0 rounded-full border px-3 py-0.5 text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                    :class="
                                        statusClass(
                                            appointmentAtSlot(slot)!.status,
                                        )
                                    "
                                    :aria-label="`Status for ${appointmentAtSlot(slot)!.full_name}`"
                                    @click.stop
                                    @keydown.stop
                                    @change="
                                        startStatusChange(
                                            appointmentAtSlot(slot)!,
                                            $event,
                                        )
                                    "
                                >
                                    <option
                                        v-for="option in STATUS_OPTIONS"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </option>
                                </select>
                            </div>
                            <p
                                v-if="statusError === appointmentAtSlot(slot)!.id"
                                role="alert"
                                class="mt-2 text-xs font-semibold text-rose-800"
                            >
                                We couldn't update the status. Nothing was changed. Please try again.
                            </p>
                        </div>

                        <!-- Empty slot -->
                        <div
                            v-else
                            class="rounded-lg border border-slate-100 bg-slate-50 px-4 py-3 text-sm text-slate-600"
                        >
                            No appointment
                        </div>
                    </div>
                </div>

                <!-- Footer: slots booked -->
                <div
                    class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4"
                >
                    <span class="text-xs text-slate-500">Slots booked</span>
                    <div
                        class="flex items-center gap-1.5"
                        role="img"
                        :aria-label="`${bookedCount} of ${slotTimes.length} slots booked`"
                    >
                        <span
                            v-for="slot in slotTimes"
                            :key="slot"
                            class="h-2 w-8 rounded-full"
                            :class="
                                appointmentAtSlot(slot)
                                    ? 'bg-brand'
                                    : 'bg-slate-200'
                            "
                            :title="
                                appointmentAtSlot(slot)
                                    ? `${formatSlotTime(slot)} booked`
                                    : `${formatSlotTime(slot)} free`
                            "
                        />
                        <span class="ml-2 text-xs font-semibold text-slate-600"
                            >{{ bookedCount }}/{{ slotTimes.length }}</span
                        >
                    </div>
                </div>
            </section>
        </div>
    </div>

    <ConfirmDialog
        :show="pendingStatusChange !== null"
        :title="`Mark ${pendingStatusChange?.appointment.full_name ?? 'this appointment'} as ${pendingStatusChange ? statusOptionLabel(pendingStatusChange.next) : ''}?`"
        message="This updates the appointment's status for the patient and in reporting."
        icon="exclamation-triangle"
        tone="warning"
        confirm-label="Update status"
        :processing="statusSaving !== null"
        processing-label="Saving…"
        @confirm="confirmStatusChange"
        @cancel="cancelStatusChange"
    />
</template>
