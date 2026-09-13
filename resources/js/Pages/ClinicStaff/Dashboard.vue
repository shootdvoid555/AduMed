<script setup lang="ts">
import CasesByAffiliationCard from '@/Components/CasesByAffiliationCard.vue';
import EpidemicCurveChart from '@/Components/EpidemicCurveChart.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';

defineOptions({ layout: ClinicStaffLayout });

type MetricSummary = {
    totalCases7d: number;
    activeOutbreaks: number;
    highestRiskArea: {
        college: string;
        department: string;
        attack_rate: number;
    } | null;
    activeStaffCount: number;
};

type AffiliationCase = {
    college: string | null;
    department: string | null;
    case_count: number;
};

const props = defineProps<{
    summary: MetricSummary;
    casesByAffiliation: AffiliationCase[];
    epidemicCurve: {
        conditions: string[];
        series: { date: string; counts: Record<string, number> }[];
    };
}>();

const outbreakCards = computed<{ label: string; value: number; suffix?: string; note: string; cardBg: string; cardBorder: string; iconColor: string; glyph: IconName }[]>(() => [
    {
        label: 'Total Cases (7 Days)',
        value: props.summary.totalCases7d,
        note: 'Students with a completed clinic visit',
        cardBg: 'bg-brand-50',
        cardBorder: 'border-brand-300',
        iconColor: 'text-brand-700',
        glyph: 'activity',
    },
    {
        label: 'Active Outbreaks',
        value: props.summary.activeOutbreaks,
        note: `${props.summary.highestRiskArea ? props.summary.highestRiskArea.college + ' ' + props.summary.highestRiskArea.department : 'No active outbreaks'} leading`,
        cardBg: 'bg-red-50',
        cardBorder: 'border-red-300',
        iconColor: 'text-red-700',
        glyph: 'exclamation-triangle',
    },
    {
        label: 'Attack Rate Alert',
        value: props.summary.highestRiskArea ? props.summary.highestRiskArea.attack_rate : 0,
        suffix: '%',
        note: `${props.summary.highestRiskArea ? props.summary.highestRiskArea.college : 'No data'} highest risk area`,
        cardBg: 'bg-amber-50',
        cardBorder: 'border-amber-300',
        iconColor: 'text-amber-700',
        glyph: 'trending-up',
    },
    {
        label: 'Active Staff',
        value: props.summary.activeStaffCount,
        note: 'Staff currently logged in',
        cardBg: 'bg-slate-50',
        cardBorder: 'border-slate-300',
        iconColor: 'text-slate-700',
        glyph: 'users',
    },
]);
</script>

<template>
    <Head title="Outbreak Analytics" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Outbreak Analytics</h1>
    </LayoutTeleport>

    <LayoutTeleport to="#layout-topbar-extra">
        <div class="rounded-full border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-600 shadow-sm">
            <AppIcon name="exclamation-triangle" class="mr-1 inline-block h-3.5 w-3.5 align-middle" />
            {{ props.summary.activeOutbreaks }} active outbreaks
        </div>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-4">
            <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <article
                    v-for="card in outbreakCards"
                    :key="card.label"
                    :class="['rounded-2xl border p-4 shadow-sm', card.cardBg, card.cardBorder]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                {{ card.label }}
                            </p>
                            <p class="mt-2 text-4xl font-semibold tracking-tight text-slate-900">{{ card.value }}{{ card.suffix ?? '' }}</p>
                            <p class="mt-3 text-xs text-slate-500">{{ card.note }}</p>
                        </div>
                        <div class="rounded-xl bg-white p-3 shadow-sm" :class="card.iconColor">
                            <AppIcon :name="card.glyph" class="h-6 w-6" />
                        </div>
                    </div>
                </article>
            </section>

            <section>
                <EpidemicCurveChart :conditions="epidemicCurve.conditions" :series="epidemicCurve.series" />
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <CasesByAffiliationCard :items="casesByAffiliation" />

                <article class="flex min-h-[14rem] w-full flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Campus Cluster Map</h2>
                    <p class="mt-1 text-sm text-slate-500">Coming soon</p>
                </article>
            </section>
        </div>
    </div>
</template>
