<script setup lang="ts">
import { computed, ref } from 'vue';
import ClinicPortalLayout, { type NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { Head, useForm } from '@inertiajs/vue3';

type NotificationItem = {
    // A notifications-table UUID, or "legacy-<appointment id>" for a remark
    // that predates real notification delivery.
    id: string;
    legacy: boolean;
    title: string;
    message: string;
    scheduled_at: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    read: boolean;
    updated_at: string | null;
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    notifications: NotificationItem[];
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

const parseDate = (value: string | null): Date | null => {
    if (!value) return null;
    const normalized = value.includes('T') ? value.replace('T', ' ').slice(0, 19) : value.slice(0, 19);
    const [datePart, timePart] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute] = (timePart ?? '00:00').split(':').map(Number);
    return new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0);
};

const formatAppointmentDate = (value: string | null) => {
    const d = parseDate(value);
    if (!d) return 'Unknown date';
    return (
        d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) +
        ' at ' +
        d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true })
    );
};

const formatSentTime = (value: string | null) => {
    if (!value) return '';
    const d = new Date(value);
    const now = new Date();
    const diffMs = now.getTime() - d.getTime();
    const diffMins = Math.floor(diffMs / 60000);
    if (diffMins < 1) return 'just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    const diffHours = Math.floor(diffMins / 60);
    if (diffHours < 24) return `${diffHours}h ago`;
    const diffDays = Math.floor(diffHours / 24);
    if (diffDays < 7) return `${diffDays}d ago`;
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
};

const dismissForm = useForm({});
const confirmingDismissId = ref<string | null>(null);

const requestDismiss = (id: string) => {
    confirmingDismissId.value = id;
};

const confirmDismiss = () => {
    if (confirmingDismissId.value === null) return;
    const id = confirmingDismissId.value;
    confirmingDismissId.value = null;
    dismissForm.delete(route(routeName('appointments.dismiss-notification'), id));
};
</script>

<template>
    <Head title="Notifications" />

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
                        Patient Portal <span class="mx-2">></span>
                        <span class="font-semibold text-slate-700">Notifications</span>
                    </p>
                    <div class="text-sm text-slate-600">ID {{ studentNumber }}</div>
                </div>
                <p class="mt-2 text-lg font-semibold text-slate-800">Clinic Notifications</p>
            </header>

            <div class="p-4 sm:p-6 lg:p-8">
                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900">Messages from the Clinic</h3>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">
                            {{ notificationCount }} notification{{ notificationCount !== 1 ? 's' : '' }}
                        </span>
                    </div>

                    <div
                        v-if="notifications.length === 0"
                        class="rounded-xl border border-dashed border-slate-200 bg-slate-50 p-8 text-center"
                    >
                        <p class="text-sm font-medium text-slate-500">No notifications yet.</p>
                        <p class="mt-1 text-xs text-slate-400">You'll see messages here when the clinic updates your appointment status.</p>
                    </div>

                    <ul v-else class="space-y-4">
                        <li
                            v-for="notif in notifications"
                            :key="notif.id"
                            class="rounded-xl border bg-white p-4 shadow-sm"
                            :class="notif.read ? 'border-slate-200 opacity-70' : 'border-slate-300'"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ notif.title }}</p>
                                    <p v-if="notif.scheduled_at" class="text-sm font-bold text-slate-900">
                                        {{ formatAppointmentDate(notif.scheduled_at) }}
                                    </p>
                                    <p v-if="notif.appointment_type || notif.clinic_branch" class="mt-0.5 text-xs text-slate-500">
                                        {{ notif.appointment_type || 'General' }} &middot; {{ notif.clinic_branch || 'Clinic' }}
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-bold uppercase"
                                        :class="notif.status === 'rejected' ? 'bg-red-100 text-red-700' : notif.status === 'approved' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
                                    >
                                        {{ notif.status }}
                                    </span>
                                    <button
                                        v-if="!notif.read && !notif.legacy"
                                        type="button"
                                        class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-500 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700"
                                        :disabled="dismissForm.processing"
                                        @click="requestDismiss(notif.id)"
                                    >
                                        Dismiss
                                    </button>
                                </div>
                            </div>

                            <div class="mt-3 rounded-md border border-slate-100 bg-slate-50 p-3 text-sm text-slate-700">
                                {{ notif.message }}
                            </div>

                            <p class="mt-2 text-xs text-slate-400">
                                Sent {{ formatSentTime(notif.updated_at) }}
                            </p>
                        </li>
                    </ul>
                </section>
            </div>
        </main>

        <ConfirmDialog
            :show="confirmingDismissId !== null"
            title="Dismiss Notification"
            message="Mark this notification as read? It stays in your history, just no longer counted as new."
            confirm-label="Yes, dismiss it"
            cancel-label="Keep it"
            :danger="false"
            @confirm="confirmDismiss"
            @cancel="confirmingDismissId = null"
        />
    </ClinicPortalLayout>
</template>
