<script setup lang="ts">
import InfoTip from '@/Components/Analytics/InfoTip.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import AppIcon from '@/Components/AppIcon.vue';
import {
    formatDay,
    OTHER_COLOR,
    symptomColor,
} from '@/composables/useAnalyticsFilters';
import { computed, defineAsyncComponent } from 'vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

export type CurveDay = {
    date: string;
    total: number;
    mean: number;
    threshold: number;
    counts: Record<string, number>;
    other: number;
};

export type CurveSymptom = { key: number; name: string; cases: number };

const props = defineProps<{
    days: CurveDay[];
    symptoms: CurveSymptom[];
    hidden: CurveSymptom[];
    total: number;
    rangeLabel: string;
    sourceText: string;
    emptyText: string;
}>();

const emit = defineEmits<{
    select: [payload: { date: string; symptom?: string }];
}>();

const TOTAL_COLOR = '#cbd5e1';
const MEAN_COLOR = '#475569';
const THRESHOLD_COLOR = '#dc2626';

const hasOther = computed(() => props.hidden.length > 0);

// Series order matters for click handling: 0 is the daily total, then one line
// per shown symptom, then "Other" (only when symptoms were grouped), then the
// seven-day mean and the outbreak threshold.
const series = computed(() => [
    {
        name: 'Daily cases',
        type: 'column',
        data: props.days.map((d) => d.total),
    },
    ...props.symptoms.map((s) => ({
        name: s.name,
        type: 'line',
        data: props.days.map((d) => d.counts[s.key] ?? 0),
    })),
    ...(hasOther.value
        ? [
              {
                  name: 'Other',
                  type: 'line',
                  data: props.days.map((d) => d.other),
              },
          ]
        : []),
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
                const index = cfg.seriesIndex - 1;
                const symptom =
                    index >= 0 && index < props.symptoms.length
                        ? props.symptoms[index].name
                        : undefined;
                emit('select', { date: day.date, symptom });
            },
        },
    },
    colors: [
        TOTAL_COLOR,
        ...props.symptoms.map((s) => symptomColor(s.key)),
        ...(hasOther.value ? [OTHER_COLOR] : []),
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

const allSymptoms = computed(() =>
    [...props.symptoms, ...props.hidden].sort(
        (a, b) => b.cases - a.cases || a.name.localeCompare(b.name),
    ),
);
</script>

<template>
    <article
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
        aria-labelledby="epidemic-curve-title"
    >
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <h2
                        id="epidemic-curve-title"
                        class="text-base font-semibold text-slate-900"
                    >
                        Epidemic curve
                    </h2>
                    <WidgetInfo
                        label="About the epidemic curve"
                        :source="sourceText"
                    >
                        Bars are distinct cases per day and lines are cases per
                        symptom. A case is a completed consultation with a
                        tracked symptom, counted once per illness episode (same
                        patient and symptom within 7 days), and never a
                        follow-up visit. The mean and the outbreak threshold use
                        the previous seven days of daily cases: mean plus 3
                        standard deviations, with at least 3 cases on the day.
                    </WidgetInfo>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Cases per day, {{ rangeLabel }}: {{ total }} total. Select a
                    day or a symptom line to see the records.
                </p>
            </div>
            <div
                v-if="hasOther"
                class="flex shrink-0 items-center gap-1 text-xs text-slate-500"
            >
                <span>All symptoms</span>
                <InfoTip label="List every symptom in this range" align="end">
                    <p class="font-semibold text-slate-700">
                        Symptoms in this range
                    </p>
                    <ul class="mt-1 max-h-48 space-y-0.5 overflow-y-auto">
                        <li
                            v-for="s in allSymptoms"
                            :key="s.key"
                            class="flex justify-between gap-3"
                        >
                            <span class="truncate">{{ s.name }}</span>
                            <span class="tabular-nums">{{ s.cases }}</span>
                        </li>
                    </ul>
                    <p class="mt-2">
                        The least frequent symptoms are grouped as Other in the
                        chart.
                    </p>
                </InfoTip>
            </div>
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
                <div class="sr-only">
                    <table>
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
                </div>
            </template>
        </div>
    </article>
</template>
