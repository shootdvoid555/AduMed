<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { statusTone } from '@/statusTones';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { usePatientLinks, usePatientNavigation } from '@/composables/usePatientNavigation';
import { useToast } from '@/composables/useToast';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';

type NotificationItem = {
    // A notifications-table UUID, or "legacy-<appointment id>" for a remark
    // that predates real notification delivery.
    id: string;
    legacy: boolean;
    title: string;
    message: string;
    scheduled_at: string | null;
    appointment_id: number | null;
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
    apeEligible?: boolean;
}>();

const routeName = (name: string) => `${props.patientType}.${name}`;

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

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

const readForm = useForm({});

// Clicking the notification marks it read and opens the booking it is about.
const openNotification = (notif: NotificationItem) => {
    if (readForm.processing) return;
    if (notif.legacy && !notif.appointment_id) return;
    readForm.patch(route(routeName('appointments.read-notification'), notif.id));
};

const { success: toastSuccess, error: toastError } = useToast();

// Deleting removes only the notification; the appointment stays in Appointment History.
const deleting = ref<NotificationItem | null>(null);
const deleteProcessing = ref(false);

const requestDelete = (notif: NotificationItem) => {
    deleting.value = notif;
};

const confirmDelete = () => {
    const target = deleting.value;
    if (!target || deleteProcessing.value) return;
    deleteProcessing.value = true;
    router.delete(route(routeName('appointments.delete-notification'), target.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleting.value = null;
            toastSuccess('Notification deleted successfully.');
        },
        onError: () => {
            deleting.value = null;
            toastError('Unable to delete notification. Please try again.');
        },
        onFinish: () => {
            deleteProcessing.value = false;
        },
    });
};

// "Mark as read" only clears the unread state; the patient stays in the inbox.
const markAsRead = (notif: NotificationItem) => {
    readForm.patch(route(routeName('appointments.read-notification'), notif.id) + '?stay=1', {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Notifications" />

    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="studentName || (patientType === 'employee' ? 'Employee' : 'Student')"
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <PortalPageTitle icon="bell" title="Notifications" />
        <div class="min-w-0 flex-1">

            <div class="p-4 sm:p-6 lg:p-8">
                <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-semibold text-slate-900">Messages from the Clinic</h3>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">
                            {{ notificationCount }} notification{{ notificationCount !== 1 ? 's' : '' }}
                        </span>
                    </div>

                    <div
                        v-if="notifications.length === 0"
                        class="rounded-lg border border-dashed border-slate-200 bg-slate-50 p-8 text-center"
                    >
                        <p class="text-sm font-medium text-slate-500">No notifications yet.</p>
                        <p class="mt-1 text-xs text-slate-400">You'll see messages here when the clinic updates your appointment status.</p>
                    </div>

                    <ul v-else class="space-y-4">
                        <li
                            v-for="notif in notifications"
                            :key="notif.id"
                            class="cursor-pointer rounded-lg border bg-white p-4 shadow-sm transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-700"
                            :class="notif.read ? 'border-slate-200 opacity-70' : 'border-slate-300'"
                            role="link"
                            tabindex="0"
                            @click="openNotification(notif)"
                            @keydown.enter.self="openNotification(notif)"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        <span
                                            v-if="!notif.read"
                                            class="h-2 w-2 shrink-0 rounded-full bg-brand-700"
                                            aria-label="Unread"
                                        ></span>
                                        {{ notif.title }}
                                    </p>
                                    <p v-if="notif.scheduled_at" class="text-sm font-bold text-slate-900">
                                        {{ formatAppointmentDate(notif.scheduled_at) }}
                                    </p>
                                    <p v-if="notif.appointment_type || notif.clinic_branch" class="mt-0.5 text-xs text-slate-500">
                                        {{ appointmentTypeLabel(notif.appointment_type || 'General') }} &middot; {{ notif.clinic_branch || 'Clinic' }}
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <StatusBadge class="capitalize" :tone="statusTone(notif.status)">{{ notif.status }}</StatusBadge>
                                    <button
                                        v-if="!notif.read && !notif.legacy"
                                        type="button"
                                        class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-500 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700"
                                        :disabled="readForm.processing"
                                        @click.stop="markAsRead(notif)"
                                    >
                                        Mark as read
                                    </button>
                                    <button
                                        v-if="!notif.legacy"
                                        type="button"
                                        class="-my-1 -mr-1 inline-flex h-8 w-8 items-center justify-center rounded-md text-slate-500 hover:bg-slate-200 hover:text-red-700"
                                        title="Delete notification"
                                        aria-label="Delete notification"
                                        @click.stop="requestDelete(notif)"
                                        @keydown.enter.stop
                                    >
                                        <AppIcon name="x-mark" class="h-4 w-4" />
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
        </div>

        <ConfirmDialog
            :show="deleting !== null"
            title="Delete Notification?"
            message="Are you sure you want to delete this notification?"
            confirm-label="Delete"
            cancel-label="Cancel"
            icon="trash"
            tone="danger"
            :processing="deleteProcessing"
            processing-label="Deleting..."
            @confirm="confirmDelete"
            @cancel="deleting = null"
        >
            <template v-if="deleting">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    {{ deleting.title }}
                </p>
                <p v-if="deleting.scheduled_at" class="font-semibold text-slate-900">
                    {{ formatAppointmentDate(deleting.scheduled_at) }}
                </p>
                <p v-if="deleting.appointment_type || deleting.clinic_branch" class="text-xs text-slate-600">
                    {{ appointmentTypeLabel(deleting.appointment_type || 'General') }} &middot; {{ deleting.clinic_branch || 'Clinic' }}
                </p>
                <p class="mt-2 text-slate-700">{{ deleting.message }}</p>
                <p class="mt-3 text-xs text-slate-500">
                    Deleting this notification will remove it from your notifications. You can still view the associated appointment in Appointment History.
                </p>
            </template>
        </ConfirmDialog>
    </ClinicPortalLayout>
</template>
