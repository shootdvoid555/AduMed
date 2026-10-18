<script setup lang="ts">
import WidgetSource from '@/Components/Analytics/WidgetSource.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { formatDay } from '@/composables/useAnalyticsFilters';
import { computed, defineAsyncComponent } from 'vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

export type CurveDay = {
    date: string;
    total: number;
    mean: number;
    threshold: number;
    counts: Record<string, number>;
};

const props = defineProps<{
    days: CurveDay[];
    symptoms: string[];
    total: number;
    rangeLabel: string;
    sourceText: string;
    emptyText: string;
}>();

const emit = defineEmits<{
    select: [payload: { date: string; symptom?: string }];
}>();

const SYMPTOM_COLORS: Record<string, string> = {
    Fever: '#ee4444',
    'Muscle Aches': '#f59e0b',
    Cough: '#8b5cf6',
    Colds: '#0ea5e9',
    Headache: '#22c55e',
    Other: '#64748b',
};
const TOTAL_COLOR = '#cbd5e1';
const MEAN_COLOR = '#475569';
const THRESHOLD_COLOR = '#dc2626';

const symptomColor = (name: string) => SYMPTOM_COLORS[name] ?? '#64748b';

// Series order matters: index 0 is the daily total, then one line per symptom,
// then the seven-day mean and the outbreak threshold.
const series = computed(() => [
    {
        name: 'Daily cases',
        type: 'column',
        data: props.days.map((d) => d.total),
    },
    ...props.symptoms.map((s) => ({
        name: s,
        type: 'line',
        data: props.days.map((d) => d.counts[s] ?? 0),
    })),
    {
        name: 'Seven-day mean',
        type: 'line',
        data: props.days.map((d) => d.mean),
    },
    {
        name: 'Outbreak threshold',
        type: 'line',
        data: props.days.map((d) => d.threshold),
    },
]);

const meanIndex = computed(() => series.value.length - 2);

const chartOptions = computed(() => ({
    chart: {
        type: 'line' as const,
        height: 280,
        toolbar: { show: false },
        zoom: { enabled: false },
        animations: { enabled: false },
        fontFamily: 'inherit',
        events: {
            dataPointSelection: (
                _e: unknown,
                _ctx?: unknown,
                cfg?: { seriesIndex: number; dataPointIndex: number },
            ) => {
                if (!cfg) return;
                const day = props.days[cfg.dataPointIndex];
                if (!day) return;
                const symptomIndex = cfg.seriesIndex - 1;
                const symptom =
                    symptomIndex >= 0 && symptomIndex < props.symptoms.length
                        ? props.symptoms[symptomIndex]
                        : undefined;
                emit('select', { date: day.date, symptom });
            },
        },
    },
    colors: [
        TOTAL_COLOR,
        ...props.symptoms.map(symptomColor),
        MEAN_COLOR,
        THRESHOLD_COLOR,
    ],
    // Straight lines only, so every point is a real daily count.
    stroke: {
        curve: 'straight' as const,
        width: series.value.map((s, i) =>
            s.type === 'column' ? 0 : i >= meanIndex.value ? 2 : 2.5,
        ),
        dashArray: series.value.map((_, i) => (i >= meanIndex.value ? 6 : 0)),
    },
    plotOptions: { bar: { columnWidth: '55%', borderRadius: 2 } },
    markers: {
        size: series.value.map((_, i) =>
            i >= 1 && i < meanIndex.value ? 4 : 0,
        ),
        hover: { sizeOffset: 2 },
    },
    dataLabels: { enabled: false },
    xaxis: {
        // One category per day, so the axis covers exactly the selected range.
        categories: props.days.map((d) => formatDay(d.date)),
        tickPlacement: 'on',
        labels: {
            style: { fontSize: '11px', fontWeight: 600, colors: '#64748b' },
            rotate: props.days.length > 14 ? -45 : 0,
            hideOverlappingLabels: true,
        },
        axisBorder: { show: false },
        axisTicks: { show: false },
    },
    yaxis: {
        min: 0,
        forceNiceScale: true,
        labels: {
            style: { fontSize: '11px', fontWeight: 600, colors: '#64748b' },
            formatter: (v: number) =>
                Number.isInteger(v) ? String(v) : v.toFixed(1),
        },
    },
    grid: {
        borderColor: '#f1f5f9',
        strokeDashArray: 4,
        xaxis: { lines: { show: false } },
    },
    tooltip: {
        shared: true,
        intersect: false,
        y: {
            formatter: (v: number) =>
                Number.isInteger(v) ? String(v) : v.toFixed(1),
        },
    },
    legend: {
        show: true,
        position: 'bottom' as const,
        fontSize: '12px',
        markers: { size: 5 },
        itemMargin: { horizontal: 8 },
    },
}));
</script>

<template>
    <article
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
        aria-labelledby="epidemic-curve-title"
    >
        <div>
            <h2
                id="epidemic-curve-title"
                class="text-base font-semibold text-slate-900"
            >
                Epidemic curve
            </h2>
            <p class="mt-1 text-xs text-slate-500">
                Cases per day, {{ rangeLabel }}: {{ total }} total. Select a day
                or a symptom line to see the records.
            </p>
        </div>

        <div class="mt-4 w-full">
            <div
                v-if="total === 0"
                class="flex h-[280px] flex-col items-center justify-center gap-2 px-4 text-center"
            >
                <AppIcon name="activity" class="h-8 w-8 text-slate-300" />
                <p class="text-sm font-medium text-slate-500">
                    {{ emptyText }}
                </p>
            </div>

            <template v-else>
                <VueApexCharts
                    type="line"
                    width="100%"
                    height="280"
                    :options="chartOptions"
                    :series="series"
                />
                <table class="sr-only">
                    <caption>
                        Cases per day
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Cases</th>
                            <th scope="col">Seven-day mean</th>
                            <th scope="col">Outbreak threshold</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="day in days" :key="day.date">
                            <th scope="row">{{ formatDay(day.date) }}</th>
                            <td>{{ day.total }}</td>
                            <td>{{ day.mean }}</td>
                            <td>{{ day.threshold }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>
        </div>

        <div class="mt-3 border-t border-slate-100 pt-3">
            <WidgetSource
                :line="sourceText"
                info-label="About the epidemic curve"
            >
                Bars are distinct cases per day and lines are cases per symptom.
                A case is a completed consultation with a tracked symptom,
                counted once per illness episode (same patient and symptom
                within 7 days), and never a follow-up visit. The mean and the
                outbreak threshold use the previous seven days of daily cases:
                mean plus 3 standard deviations, with at least 3 cases on the
                day.
            </WidgetSource>
        </div>
    </article>
</template>
