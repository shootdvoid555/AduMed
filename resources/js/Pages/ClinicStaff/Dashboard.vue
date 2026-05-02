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

type ClusterNode = {
    label: string;
    meta: string;
    className: string;
};

const formatLongDate = (value: Date) =>
    new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    }).format(value);

const formatShortDate = (value: Date) =>
    new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
    }).format(value);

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

const currentWindow = computed(() => {
    const end = new Date();
    const start = new Date(end);
    start.setDate(end.getDate() - 6);

    return `${formatLongDate(start)} – ${formatLongDate(end)}`;
});

const totalCasesInTrend = computed(() =>
    props.charts.dailyTrend.reduce((sum, item) => sum + item.total, 0),
);

const outbreakCards = computed(() => [
    {
        label: 'Total Cases (7 Days)',
        value: props.summary.todayAppointments,
        note: `${totalCasesInTrend.value} records in the current trend window`,
        accent: 'from-blue-600 to-blue-500',
        glyph: '∿',
    },
    {
        label: 'Active Clusters',
        value: props.summary.pendingAppointments,
        note: `${props.charts.appointmentsByBranch[0]?.label || 'No cluster data'} leading the window`,
        accent: 'from-red-600 to-red-500',
        glyph: '⚠',
    },
    {
        label: 'High-Risk Micro-Envs',
        value: props.summary.activeStaffCount,
        note: `${props.charts.appointmentsByType[0]?.label || 'No type data'} is highest in the dataset`,
        accent: 'from-violet-600 to-violet-500',
        glyph: '↗',
    },
    {
        label: 'Cleared Cases',
        value: props.summary.upcomingWeekAppointments,
        note: `${props.nextAppointments.length} upcoming records queued`,
        accent: 'from-teal-600 to-teal-500',
        glyph: '✓',
    },
]);

const outbreakLegends = computed(() => {
    const palette = ['bg-red-500', 'bg-amber-500', 'bg-violet-500', 'bg-sky-500', 'bg-emerald-500'];

    return props.charts.appointmentsByType.slice(0, 3).map((item, index) => ({
        label: item.label,
        color: palette[index % palette.length],
    }));
});

const clusterNodes = computed<ClusterNode[]>(() => {
    const centerLabel = props.charts.appointmentsByBranch[0]?.label || props.currentStaff.position || 'Current cluster';
    const centerMeta = `${props.summary.pendingAppointments} active cases`;

    const nodeTemplates = [
        {
            left: '26%',
            top: '58%',
            size: 'h-20 w-20',
            surface: 'bg-red-500 text-white border border-red-400/20',
        },
        {
            left: '46%',
            top: '22%',
            size: 'h-14 w-14',
            surface: 'bg-white text-red-600 border border-red-200',
        },
        {
            left: '48%',
            top: '70%',
            size: 'h-14 w-14',
            surface: 'bg-white text-red-600 border border-red-200',
        },
        {
            left: '72%',
            top: '18%',
            size: 'h-20 w-20',
            surface: 'bg-blue-600 text-white border border-blue-400/20',
        },
    ];

    const nodes: ClusterNode[] = [
        {
            label: centerLabel,
            meta: centerMeta,
            className: `${nodeTemplates[0].left} ${nodeTemplates[0].top} ${nodeTemplates[0].size} ${nodeTemplates[0].surface}`,
        },
    ];

    const relatedNodes = [
        ...(props.nextAppointments.slice(0, 2).map((appointment) => ({
            label: appointment.full_name || appointment.id_number || 'Unnamed record',
            meta: appointment.appointment_type || appointment.clinic_branch || 'Unassigned',
        }))),
        ...(props.charts.appointmentsByBranch.slice(1, 2).map((branch) => ({
            label: branch.label,
            meta: `${branch.total} cases`,
        }))),
        ...(props.charts.appointmentsByType.slice(0, 1).map((type) => ({
            label: type.label,
            meta: `${type.total} cases`,
        }))),
    ].slice(0, 3);

    relatedNodes.forEach((node, index) => {
        const template = nodeTemplates[index + 1];

        if (!template) {
            return;
        }

        nodes.push({
            label: node.label,
            meta: node.meta,
            className: `${template.left} ${template.top} ${template.size} ${template.surface}`,
        });
    });

    return nodes;
});

const clusterNodePositions = [
    { left: '26%', top: '63%' },
    { left: '46.5%', top: '39%' },
    { left: '48.5%', top: '88%' },
    { left: '72%', top: '38%' },
];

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
</script>

<template>
    <Head title="Outbreak Analytics" />

    <ClinicPortalLayout
        brand-title="Outbreak Analytics"
        brand-tagline="Campus Health Surveillance"
        :home-href="route('dashboard')"
        :navigation-items="navigationItems"
        :user-name="currentStaff.name || 'Clinic Staff'"
        :user-meta="currentStaff.employee_id ? `ID ${currentStaff.employee_id}` : null"
        :logout-href="route('logout')"
        :profile-href="route('profile.edit')"
        access-label="Surveillance Access"
    >
        <div class="min-w-0 flex-1 bg-slate-50/80 bg-[radial-gradient(circle_at_top_left,_rgba(59,130,246,0.10),_transparent_30%),radial-gradient(circle_at_top_right,_rgba(220,38,38,0.10),_transparent_28%),linear-gradient(180deg,_#f8fafc_0%,_#eef2ff_100%)] p-4 sm:p-6 lg:p-8">
            <div class="mx-auto flex max-w-7xl flex-col gap-5">
                <section class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                            <span>MedInfo</span>
                            <span class="text-slate-300">›</span>
                            <span class="text-slate-700">Outbreak Analytics</span>
                        </div>
                        <h1 class="mt-3 text-3xl font-semibold tracking-tight text-slate-900 sm:text-4xl">
                            Outbreak Analytics
                        </h1>
                        <p class="mt-2 text-sm text-slate-500 sm:text-base">
                            Campus Health Surveillance · Current window · {{ currentWindow }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-end justify-end gap-3">
                        <div class="rounded-full border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-600 shadow-sm">
                            <span class="mr-1 align-middle text-sm">⚠</span>
                            {{ props.summary.pendingAppointments }} active outbreaks
                        </div>
                        <div class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm">
                            {{ currentStaff.position || 'Surveillance Team' }}
                        </div>
                    </div>
                </section>

                <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <article
                        v-for="card in outbreakCards"
                        :key="card.label"
                        :class="['overflow-hidden rounded-2xl text-white shadow-lg ring-1 ring-black/5', `bg-gradient-to-br ${card.accent}`]"
                    >
                        <div class="flex items-start justify-between px-5 py-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-white/80">
                                    {{ card.label }}
                                </p>
                                <p class="mt-2 text-4xl font-semibold tracking-tight">{{ card.value }}</p>
                                <p class="mt-3 text-xs text-white/75">{{ card.note }}</p>
                            </div>
                            <div class="rounded-xl bg-white/15 px-3 py-2 text-2xl font-semibold text-white/90 backdrop-blur-sm">
                                {{ card.glyph }}
                            </div>
                        </div>
                    </article>
                </section>

                <section class="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-slate-900">Epidemic Curve</h2>
                                <p class="mt-1 text-xs text-slate-500">
                                    14-day case trend by disease — Mar 25 – Apr 7, 2026
                                </p>
                            </div>

                            <div class="flex flex-wrap justify-end gap-2">
                                <span
                                    v-for="legend in outbreakLegends"
                                    :key="legend.label"
                                    class="inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-xs font-semibold text-white shadow-sm"
                                    :class="legend.color"
                                >
                                    <span class="h-2 w-2 rounded-full bg-white/90" />
                                    {{ legend.label }}
                                </span>
                                <span v-if="outbreakLegends.length === 0" class="text-xs text-slate-400">
                                    No type data available.
                                </span>
                            </div>
                        </div>

                        <div class="mt-6 rounded-2xl border border-slate-100 bg-slate-50/70 p-4">
                            <div class="grid h-64 grid-cols-7 items-end gap-3">
                                <div
                                    v-for="day in charts.dailyTrend"
                                    :key="day.label"
                                    class="flex min-w-0 flex-1 flex-col items-center justify-end gap-2"
                                >
                                    <div class="flex w-full items-end justify-center">
                                        <div
                                            class="w-full max-w-14 rounded-t-full bg-gradient-to-t from-red-400 to-red-200 shadow-[0_0_0_1px_rgba(239,68,68,0.12)]"
                                            :style="{ height: `${Math.max((day.total / highestDaily) * 190, 8)}px` }"
                                        />
                                    </div>
                                    <div class="text-center">
                                        <p class="text-[11px] font-semibold text-slate-500">{{ day.label }}</p>
                                        <p class="text-[11px] text-slate-400">{{ day.total }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-slate-900">Cases by Affiliation</h2>
                                <p class="mt-1 text-xs text-slate-500">Top affected cohorts · current 14-day window</p>
                            </div>
                        </div>

                        <ul class="mt-6 space-y-4">
                            <li v-if="charts.appointmentsByBranch.length === 0" class="text-sm text-slate-500">
                                No recent branch data.
                            </li>

                            <li v-for="branch in charts.appointmentsByBranch" :key="branch.label" class="space-y-2">
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <span class="max-w-[10rem] text-right font-medium leading-tight text-slate-600">
                                        {{ branch.label }}
                                    </span>
                                    <span class="rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700">
                                        {{ branch.total }}
                                    </span>
                                </div>
                                <div class="h-3 rounded-full bg-slate-100">
                                    <div
                                        class="h-3 rounded-full bg-gradient-to-r from-blue-600 to-sky-400"
                                        :style="{ width: `${Math.max((branch.total / highestBranch) * 100, 5)}%` }"
                                    />
                                </div>
                            </li>
                        </ul>
                    </article>
                </section>

                <section class="grid gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,0.9fr)]">
                    <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-slate-900">Cluster Origin Node Map</h2>
                                <p class="mt-1 text-xs text-slate-500">
                                    Showing ITC Office gastroenteritis cluster · 3 affected patients
                                </p>
                            </div>

                            <span class="rounded-full border border-red-200 bg-red-50 px-3 py-1 text-xs font-semibold text-red-600">
                                Gastroenteritis · Active
                            </span>
                        </div>

                        <div class="relative mt-6 overflow-hidden rounded-2xl bg-slate-50 p-6 shadow-inner">
                            <div class="absolute left-[42%] top-[31%] h-px w-[24%] -rotate-[14deg] border-t border-dashed border-slate-300" />
                            <div class="absolute left-[40%] top-[50%] h-px w-[18%] rotate-2 border-t border-dashed border-slate-300" />
                            <div class="absolute left-[44%] top-[52%] h-px w-[24%] -rotate-[18deg] border-t border-dashed border-slate-300" />

                            <div class="relative h-[22rem]">
                                <div
                                    v-for="node in clusterNodes"
                                    :key="node.label"
                                    class="absolute flex items-center justify-center rounded-full text-center text-[10px] font-semibold leading-tight shadow-lg"
                                    :class="node.className"
                                >
                                    <span class="px-2 leading-tight">
                                        {{ node.label }}
                                        <span class="mt-0.5 block text-[9px] font-medium opacity-80">{{ node.meta }}</span>
                                    </span>
                                </div>

                                <div
                                    v-for="position in clusterNodePositions"
                                    :key="`${position.left}-${position.top}`"
                                    class="absolute h-px border-t border-dashed border-slate-300"
                                    :style="{ left: position.left, top: position.top, width: '20%' }"
                                />
                            </div>
                        </div>
                    </article>

                    <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-slate-900">Surveillance Queue</h2>
                                <p class="mt-1 text-xs text-slate-500">Upcoming appointments in the next 6 slots</p>
                            </div>
                        </div>

                        <ul class="mt-6 space-y-3">
                            <li v-if="nextAppointments.length === 0" class="text-sm text-slate-500">
                                No upcoming appointments.
                            </li>

                            <li
                                v-for="appointment in nextAppointments"
                                :key="appointment.id"
                                class="rounded-2xl border border-slate-200 px-4 py-3 shadow-sm"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-800">
                                            {{ appointment.full_name || 'Unnamed Student' }}
                                        </p>
                                        <p class="text-xs text-slate-500">
                                            {{ appointment.id_number || 'No ID' }} · {{ appointment.appointment_type || 'General' }}
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-sky-700">
                                        {{ appointment.status }}
                                    </span>
                                </div>
                                <p class="mt-2 text-xs text-slate-600">
                                    {{ formatDateTime(appointment.scheduled_at) }} · {{ appointment.clinic_branch || 'Unassigned' }}
                                </p>
                            </li>
                        </ul>
                    </article>
                </section>
            </div>
        </div>
    </ClinicPortalLayout>
</template>
