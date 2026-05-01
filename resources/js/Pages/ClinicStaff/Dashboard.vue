<script setup lang="ts">
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

type MetricSummary = {
    todayAppointments: number;
    pendingAppointments: number;
    activeStaffCount: number;
    upcomingWeekAppointments: number;
};

type ChartDatum = {
    label: string;
    total: number;
};

type AppointmentItem = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
};

const props = defineProps<{
    summary: MetricSummary;
    charts: {
        dailyTrend: ChartDatum[];
        appointmentsByBranch: ChartDatum[];
        appointmentsByType: ChartDatum[];
    };
    nextAppointments: AppointmentItem[];
    currentStaff: {
        name: string | null;
        position: string | null;
        employee_id: string | null;
    };
}>();

const navigationItems = computed(() => [
    {
        label: 'Dashboard',
        href: route('dashboard'),
        active: route().current('dashboard'),
    },
]);

const highestDaily = computed(() => {
    const values = props.charts.dailyTrend.map((item) => item.total);
    return Math.max(...values, 1);
});

const highestBranch = computed(() => {
    const values = props.charts.appointmentsByBranch.map((item) => item.total);
    return Math.max(...values, 1);
});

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

const metricsConfig = [
    {
        key: 'todayAppointments',
        label: 'Today Appointments',
        subtitle: 'Scheduled',
        bgClass: 'bg-blue-600',
        icon: '📅',
    },
    {
        key: 'pendingAppointments',
        label: 'Pending Queue',
        subtitle: 'Awaiting',
        bgClass: 'bg-red-600',
        icon: '⏳',
    },
    {
        key: 'activeStaffCount',
        label: 'Active Staff',
        subtitle: 'On duty',
        bgClass: 'bg-purple-600',
        icon: '👥',
    },
    {
        key: 'upcomingWeekAppointments',
        label: 'Next 7 Days',
        subtitle: 'Booked',
        bgClass: 'bg-teal-600',
        icon: '📊',
    },
];
</script>

<template>
    <Head title="Clinic Dashboard" />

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
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-500">Clinic Overview</p>
                        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Default Staff Dashboard</h1>
                    </div>
                    <p class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700">
                        {{ currentStaff.position || 'Clinic Team' }}
                    </p>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article
                        v-for="metric in metricsConfig"
                        :key="metric.key"
                        :class="[
                            metric.bgClass,
                            'relative rounded-xl p-5 text-white shadow-md transition-transform hover:scale-105',
                        ]"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide opacity-90">{{ metric.label }}</p>
                                <p class="mt-3 text-4xl font-bold">{{ summary[metric.key as keyof typeof summary] }}</p>
                                <p class="mt-2 text-xs opacity-75">{{ metric.subtitle }}</p>
                            </div>
                            <div class="text-3xl">{{ metric.icon }}</div>
                        </div>
                    </article>
                </div>
            </section>

            <section class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)]">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-slate-900">7-Day Appointment Trend</h2>
                        <span class="text-xs uppercase tracking-wide text-slate-500">Live</span>
                    </div>

                    <div class="mt-6 flex h-44 items-end gap-3">
                        <div
                            v-for="day in charts.dailyTrend"
                            :key="day.label"
                            class="flex min-w-0 flex-1 flex-col items-center gap-2"
                        >
                            <div class="w-full rounded-t-md bg-sky-500/85 transition-all"
                                :style="{ height: `${Math.max((day.total / highestDaily) * 160, 6)}px` }"
                            />
                            <p class="text-xs font-semibold text-slate-600">{{ day.label }}</p>
                            <p class="text-xs text-slate-500">{{ day.total }}</p>
                        </div>
                    </div>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-slate-900">By Branch (30d)</h2>
                        <span class="text-xs uppercase tracking-wide text-slate-500">Top 5</span>
                    </div>

                    <ul class="mt-5 space-y-3">
                        <li v-if="charts.appointmentsByBranch.length === 0" class="text-sm text-slate-500">
                            No recent branch data.
                        </li>

                        <li v-for="branch in charts.appointmentsByBranch" :key="branch.label" class="space-y-1">
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-medium text-slate-700">{{ branch.label }}</span>
                                <span class="text-slate-500">{{ branch.total }}</span>
                            </div>
                            <div class="h-2 rounded-full bg-slate-100">
                                <div
                                    class="h-2 rounded-full bg-emerald-500"
                                    :style="{ width: `${Math.max((branch.total / highestBranch) * 100, 5)}%` }"
                                />
                            </div>
                        </li>
                    </ul>
                </article>
            </section>

            <section class="mt-5 grid gap-5 xl:grid-cols-2">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-slate-900">Appointment Types</h2>
                        <span class="text-xs uppercase tracking-wide text-slate-500">30 Days</span>
                    </div>

                    <ul class="mt-4 space-y-3">
                        <li v-if="charts.appointmentsByType.length === 0" class="text-sm text-slate-500">
                            No recent type data.
                        </li>

                        <li
                            v-for="type in charts.appointmentsByType"
                            :key="type.label"
                            class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2"
                        >
                            <span class="text-sm font-medium text-slate-700">{{ type.label }}</span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                {{ type.total }}
                            </span>
                        </li>
                    </ul>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-slate-900">Upcoming Appointments</h2>
                        <span class="text-xs uppercase tracking-wide text-slate-500">Next 6</span>
                    </div>

                    <ul class="mt-4 space-y-3">
                        <li v-if="nextAppointments.length === 0" class="text-sm text-slate-500">
                            No upcoming appointments.
                        </li>

                        <li
                            v-for="appointment in nextAppointments"
                            :key="appointment.id"
                            class="rounded-lg border border-slate-200 px-3 py-2.5"
                        >
                            <p class="text-sm font-semibold text-slate-800">
                                {{ appointment.full_name || 'Unnamed Student' }}
                                <span class="font-normal text-slate-500">({{ appointment.id_number || 'No ID' }})</span>
                            </p>
                            <p class="mt-0.5 text-xs text-slate-600">
                                {{ formatDateTime(appointment.scheduled_at) }}
                                • {{ appointment.appointment_type || 'General' }}
                                • {{ appointment.clinic_branch || 'Unassigned' }}
                            </p>
                        </li>
                    </ul>
                </article>
            </section>
        </div>
    </ClinicPortalLayout>
</template>
