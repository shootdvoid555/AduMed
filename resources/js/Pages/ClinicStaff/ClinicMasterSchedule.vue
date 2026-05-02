<script setup lang="ts">
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import IconPlaceholder from '@/Components/IconPlaceholder.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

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
    </ClinicPortalLayout>
</template>
