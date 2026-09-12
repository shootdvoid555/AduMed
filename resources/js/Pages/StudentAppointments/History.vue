<script setup lang="ts">
import { computed, ref } from 'vue';
import ClinicPortalLayout, { type NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { Head, router, useForm } from '@inertiajs/vue3';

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

const statuses = ['all', 'pending', 'approved', 'rejected', 'rescheduled', 'cancelled', 'completed'] as const;
const statusLabels: Record<string, string> = {
    all: 'All',
    pending: 'Pending',
    approved: 'Approved',
    rejected: 'Rejected',
    rescheduled: 'Rescheduled',
    cancelled: 'Cancelled',
    completed: 'Completed',
};

const selectedStatus = ref<string>('all');

const filteredAppointments = computed(() => {
    if (selectedStatus.value === 'all') return props.appointments;
    return props.appointments.filter(a => a.status === selectedStatus.value);
});

const parseAppointmentDate = (dateTime: string): Date => {
    const normalized = dateTime.includes('T') ? dateTime.replace('T', ' ').slice(0, 19) : dateTime.slice(0, 19);
    const [datePart, timePart] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute, second] = (timePart ?? '00:00:00').split(':').map(Number);

    return new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0, second ?? 0);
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
                router.reload();
            },
            onError: () => {
                confirmingCancelId.value = id;
            },
        });
    } catch (error) {
        console.error('Cancel failed:', error);
        confirmingCancelId.value = id;
    }
};
</script>

<template>
    <Head title="Appointment History" />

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
                        Patient Portal <span class="mx-2">></span> <span class="font-semibold text-slate-700">Appointment History</span>
                    </p>
                    <div class="text-sm text-slate-600">ID {{ studentNumber }}</div>
                </div>
                <p class="mt-2 text-lg font-semibold text-slate-800">Your Appointments.</p>
            </header>

            <div class="p-4 sm:p-6 lg:p-8">
                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-base font-semibold text-slate-900">Appointment History</h3>
                    </div>

                    <div class="flex flex-wrap gap-2 mb-6">
                        <button
                            v-for="status in statuses"
                            :key="status"
                            type="button"
                            @click="selectedStatus = status"
                            :class="[
                                'rounded-full px-4 py-1.5 text-sm font-semibold transition-colors',
                                selectedStatus === status
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                            ]"
                        >
                            {{ statusLabels[status] || status }}
                        </button>
                    </div>

                    <div v-if="filteredAppointments.length === 0" class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500">
                        No appointments found.
                    </div>

                    <ul v-else class="mt-4 space-y-3">
                        <li
                            v-for="appointment in filteredAppointments"
                            :key="appointment.id"
                            class="rounded-lg border border-slate-200 px-4 py-3"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">
                                        {{ formatLongDate(appointment.scheduled_at) }} at {{ formatTime(appointment.scheduled_at) }}
                                    </p>
                                    <p class="text-xs text-slate-600">{{ appointment.appointment_type || 'General' }} | {{ appointment.clinic_branch || 'Clinic' }}</p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <span
                                        class="rounded-full px-2 py-1 text-xs font-semibold"
                                        :class="{
                                            'bg-red-100 text-red-700': appointment.status === 'cancelled' || appointment.status === 'rejected',
                                            'bg-amber-100 text-amber-700': appointment.status === 'pending' || appointment.status === 'rescheduled',
                                            'bg-green-100 text-green-700': appointment.status === 'approved' || appointment.status === 'completed',
                                        }"
                                    >
                                        {{ appointment.status }}
                                    </span>

                                    <button
                                        v-if="appointment.status === 'pending'"
                                        type="button"
                                        class="rounded-md border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100"
                                        @click.prevent="requestCancelAppointment(appointment.id)"
                                        :disabled="cancelForm.processing"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="appointment.rejection_note && (appointment.status === 'rejected' || appointment.status === 'rescheduled')"
                                class="mt-2 rounded-md px-3 py-2 text-xs ring-1"
                                :class="appointment.status === 'rejected' ? 'bg-rose-50 text-rose-700 ring-rose-200' : 'bg-amber-50 text-amber-700 ring-amber-200'"
                            >
                                <span class="font-semibold">Clinic remark:</span> {{ appointment.rejection_note }}
                            </div>
                        </li>
                    </ul>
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
    </ClinicPortalLayout>
</template>
