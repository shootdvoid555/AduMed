<script setup lang="ts">
import IconPlaceholder from '@/Components/IconPlaceholder.vue';
import type { IconName } from '@/Components/AppIcon.vue';

type ScheduleSummary = {
    pendingRequests: number;
    upcomingAppointments: number;
    rejectedRequests: number;
    approvedRequests: number;
};

defineProps<{
    summary: ScheduleSummary;
}>();

const metricsConfig: { key: string; label: string; subtitle: string; icon: IconName; cardBg: string; cardBorder: string; iconColor: string }[] = [
    {
        key: 'pendingRequests',
        label: 'Pending Requests',
        subtitle: 'Online queue',
        icon: 'hourglass',
        cardBg: 'bg-amber-50',
        cardBorder: 'border-amber-300',
        iconColor: 'text-amber-700',
    },
    {
        key: 'upcomingAppointments',
        label: 'Upcoming Appointments',
        subtitle: 'Soon',
        icon: 'calendar',
        cardBg: 'bg-brand-50',
        cardBorder: 'border-brand-300',
        iconColor: 'text-brand-700',
    },
    {
        key: 'rejectedRequests',
        label: 'Rejected Requests',
        subtitle: 'Staff remarks',
        icon: 'no-symbol',
        cardBg: 'bg-red-50',
        cardBorder: 'border-red-300',
        iconColor: 'text-red-700',
    },
    {
        key: 'approvedRequests',
        label: 'Approved Requests',
        subtitle: 'Confirmed',
        icon: 'users',
        cardBg: 'bg-green-50',
        cardBorder: 'border-green-300',
        iconColor: 'text-green-700',
    },
];
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <article
            v-for="metric in metricsConfig"
            :key="metric.key"
            :class="['rounded-2xl border p-4 shadow-sm', metric.cardBg, metric.cardBorder]"
        >
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ metric.label }}</p>
                    <p class="mt-3 text-4xl font-bold text-slate-900">{{ summary[metric.key as keyof typeof summary] }}</p>
                    <p class="mt-2 text-sm text-slate-500">{{ metric.subtitle }}</p>
                </div>
                <IconPlaceholder :icon="metric.icon" :custom-class="`bg-white ${metric.iconColor}`" />
            </div>
        </article>
    </div>
</template>
