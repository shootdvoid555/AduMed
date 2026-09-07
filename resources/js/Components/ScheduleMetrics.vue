<script setup lang="ts">
import IconPlaceholder from '@/Components/IconPlaceholder.vue';
import type { IconName } from '@/Components/AppIcon.vue';

type ScheduleSummary = {
    pendingRequests: number;
    upcomingAppointments: number;
    rejectedRequests: number;
    activeStaff: number;
};

defineProps<{
    summary: ScheduleSummary;
}>();

const metricsConfig: { key: string; label: string; subtitle: string; icon: IconName; bgClass: string }[] = [
    {
        key: 'pendingRequests',
        label: 'Pending Requests',
        subtitle: 'Online queue',
        icon: 'hourglass',
        bgClass: 'bg-amber-600',
    },
    {
        key: 'upcomingAppointments',
        label: 'Upcoming Appointments',
        subtitle: 'Soon',
        icon: 'calendar',
        bgClass: 'bg-sky-600',
    },
    {
        key: 'rejectedRequests',
        label: 'Rejected Requests',
        subtitle: 'Staff remarks',
        icon: 'no-symbol',
        bgClass: 'bg-rose-600',
    },
    {
        key: 'activeStaff',
        label: 'Active Staff',
        subtitle: 'On duty',
        icon: 'users',
        bgClass: 'bg-emerald-600',
    },
];
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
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
</template>
