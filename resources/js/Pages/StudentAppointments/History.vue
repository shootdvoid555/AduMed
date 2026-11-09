<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import Pagination, { type PaginatorLink } from '@/Components/Pagination.vue';
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import SelectInput from '@/Components/SelectInput.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import {
    usePatientLinks,
    usePatientNavigation,
} from '@/composables/usePatientNavigation';
import { useToast } from '@/composables/useToast';
import { statusTone } from '@/statusTones';
import { Head, router, useForm } from '@inertiajs/vue3';
import { nextTick, onMounted, ref } from 'vue';

type Appointment = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string;
    reason: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    rejection_note: string | null;
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    appointments: Appointment[];
    pagination: {
        links: PaginatorLink[];
        from: number | null;
        to: number | null;
        total: number;
        last_page: number;
    };
    selectedStatus: string;
    // Set when the patient arrived from a notification.
    focusedId: number | null;
    focusMissing: boolean;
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

const statuses = [
    'all',
    'pending',
    'approved',
    'rejected',
    'rescheduled',
    'cancelled',
    'completed',
    'missed',
] as const;
const statusLabels: Record<string, string> = {
    all: 'All',
    pending: 'Pending',
    approved: 'Approved',
    rejected: 'Rejected',
    rescheduled: 'Rescheduled',
    cancelled: 'Cancelled',
    completed: 'Completed',
};

const selectedStatus = ref<string>(props.selectedStatus);

// Filtering is done on the server so it covers every page, not just this one.
const applyStatus = (status: string) => {
    selectedStatus.value = status;
    router.get(
        route(routeName('appointments.history')),
        status === 'all' ? {} : { status },
        { preserveScroll: true, preserveState: true },
    );
};

// Rows the patient has opened. The record opened from a notification starts open.
const expandedIds = ref<Set<number>>(
    new Set(props.focusedId !== null ? [props.focusedId] : []),
);
const isExpanded = (id: number) => expandedIds.value.has(id);
const toggleRow = (id: number) => {
    const next = new Set(expandedIds.value);
    if (!next.delete(id)) next.add(id);
    expandedIds.value = next;
};

const highlightedId = ref<number | null>(null);

onMounted(async () => {
    if (props.focusedId === null) return;
    highlightedId.value = props.focusedId;
    await nextTick();
    document
        .getElementById(`appointment-${props.focusedId}`)
        ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(() => (highlightedId.value = null), 3500);
});

const parseAppointmentDate = (dateTime: string): Date => {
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
};

const formatLongDate = (dateTime: string) => {
    return parseAppointmentDate(dateTime).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const formatTime = (dateTime: string) => {
    return parseAppointmentDate(dateTime).toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
};

const cancelForm = useForm({});
const confirmingCancelId = ref<number | null>(null);
const { success, error: toastError } = useToast();

const requestCancelAppointment = (appointmentId: number) => {
    confirmingCancelId.value = appointmentId;
};

const confirmCancelAppointment = async () => {
    if (!confirmingCancelId.value) return;
    const id = confirmingCancelId.value;
    confirmingCancelId.value = null;

    try {
        await cancelForm.patch(route(routeName('appointments.cancel'), id), {
            onSuccess: () => {
                success('Appointment cancelled successfully.');
                router.reload();
            },
            onError: () => {
                toastError('Failed to cancel appointment. Please try again.');
                confirmingCancelId.value = id;
            },
        });
    } catch (err) {
        console.error('Cancel failed:', err);
        toastError('Failed to cancel appointment. Please try again.');
        confirmingCancelId.value = id;
    }
};
</script>

<template>
    <Head title="Appointment History" />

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
        <PortalPageTitle icon="hourglass" title="Appointment History" />
        <div class="min-w-0 flex-1">
            <div class="p-4 sm:p-6 lg:p-8">
                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <!-- Compact filter on phones -->
                    <div class="mb-4 flex items-center gap-3 sm:hidden">
                        <label
                            for="history-status-filter"
                            class="text-sm font-medium text-slate-700"
                            >Filter</label
                        >
                        <SelectInput
                            id="history-status-filter"
                            v-model="selectedStatus"
                            class="min-w-0 flex-1"
                            @update:model-value="applyStatus(String($event))"
                        >
                            <option
                                v-for="status in statuses"
                                :key="status"
                                :value="status"
                            >
                                {{ statusLabels[status] || status }}
                            </option>
                        </SelectInput>
                    </div>

                    <div class="mb-6 hidden flex-wrap gap-2 sm:flex">
                        <button
                            v-for="status in statuses"
                            :key="status"
                            type="button"
                            @click="applyStatus(status)"
                            :class="[
                                'rounded-full px-4 py-1.5 text-sm font-semibold transition-colors',
                                selectedStatus === status
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                            ]"
                        >
                            {{ statusLabels[status] || status }}
                        </button>
                    </div>

                    <div
                        v-if="focusMissing"
                        class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-800"
                        role="status"
                    >
                        That appointment is no longer available.
                    </div>

                    <div
                        v-if="appointments.length === 0"
                        class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500"
                    >
                        No appointments found.
                    </div>

                    <ul v-else class="mt-4 space-y-3">
                        <li
                            v-for="appointment in appointments"
                            :id="`appointment-${appointment.id}`"
                            :key="appointment.id"
                            class="rounded-lg border px-4 py-3 transition-colors duration-700 motion-reduce:transition-none"
                            :class="
                                highlightedId === appointment.id
                                    ? 'border-brand-700 bg-brand-50 ring-2 ring-brand-700/30'
                                    : 'border-slate-200'
                            "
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
                                        @click.prevent="
                                            requestCancelAppointment(
                                                appointment.id,
                                            )
                                        "
                                        :disabled="cancelForm.processing"
                                    >
                                        Cancel
                                    </button>

                                    <button
                                        type="button"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-md text-brand-700 hover:bg-slate-100"
                                        :aria-expanded="isExpanded(appointment.id)"
                                        :aria-controls="`appointment-details-${appointment.id}`"
                                        :aria-label="
                                            isExpanded(appointment.id)
                                                ? 'Hide appointment details'
                                                : 'Show appointment details'
                                        "
                                        @click="toggleRow(appointment.id)"
                                    >
                                        <svg
                                            class="h-5 w-5"
                                            viewBox="0 0 24 24"
                                            fill="currentColor"
                                            aria-hidden="true"
                                        >
                                            <path
                                                v-if="isExpanded(appointment.id)"
                                                d="M16.293 14.707 12 10.414l-4.293 4.293-1.414-1.414L12 7.586l5.707 5.707z"
                                            />
                                            <path
                                                v-else
                                                d="M16.293 9.293 12 13.586 7.707 9.293l-1.414 1.414L12 16.414l5.707-5.707z"
                                            />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <div
                                :id="`appointment-details-${appointment.id}`"
                                class="grid transition-[grid-template-rows] duration-300 ease-out motion-reduce:transition-none"
                                :class="
                                    isExpanded(appointment.id)
                                        ? 'grid-rows-[1fr]'
                                        : 'grid-rows-[0fr]'
                                "
                            >
                                <div class="min-h-0 overflow-hidden">
                                    <dl
                                        class="mt-3 grid gap-x-4 gap-y-1 text-xs text-slate-600 sm:grid-cols-2"
                                    >
                                        <div v-if="appointment.full_name">
                                            <dt class="font-semibold">Patient</dt>
                                            <dd>
                                                {{ appointment.full_name }} ({{
                                                    appointment.id_number ||
                                                    studentNumber
                                                }})
                                            </dd>
                                        </div>
                                        <div v-if="appointment.reason">
                                            <dt class="font-semibold">Reason</dt>
                                            <dd>{{ appointment.reason }}</dd>
                                        </div>
                                    </dl>

                            <div
                                v-if="
                                    appointment.rejection_note &&
                                    (appointment.status === 'rejected' ||
                                        appointment.status === 'rescheduled')
                                "
                                class="mt-2 rounded-md px-3 py-2 text-xs ring-1"
                                :class="
                                    appointment.status === 'rejected'
                                        ? 'bg-rose-50 text-rose-700 ring-rose-200'
                                        : 'bg-amber-50 text-amber-700 ring-amber-200'
                                "
                            >
                                <span class="font-semibold"
                                    >Clinic remark:</span
                                >
                                {{ appointment.rejection_note }}
                            </div>
                                </div>
                            </div>
                        </li>
                    </ul>

                    <Pagination
                        :from="pagination.from"
                        :to="pagination.to"
                        :total="pagination.total"
                        :last-page="pagination.last_page"
                        :links="pagination.links"
                    />
                </section>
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
