<script setup lang="ts">
import { CHART_UI } from '@/Components/Analytics/chartOptions';
import EpidemicLineChart from '@/Components/Analytics/EpidemicLineChart.vue';
import InfoTip from '@/Components/Analytics/InfoTip.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import {
    findIsolated,
    formatDay,
    isolateParamFor,
    toChartSeries,
    type CurveDay,
    type CurveSymptom,
} from '@/composables/useAnalyticsFilters';
import { computed, ref, watch } from 'vue';

export type { CurveDay, CurveSymptom };

// The card around the chart: title, info, symptom list and a text table for
// screen readers. Drawing is done by EpidemicLineChart with the shared options.

const props = defineProps<{
    days: CurveDay[];
    symptoms: CurveSymptom[];
    hidden: CurveSymptom[];
    total: number;
    rangeLabel: string;
    sourceText: string;
    emptyText: string;
    /** The isolate value from the URL (normalized name), or null. */
    isolate: string | null;
    loading: boolean;
}>();

const emit = defineEmits<{
    select: [payload: { date: string; symptom?: string }];
    isolate: [param: string | null];
}>();

// "Top N" only ever re-partitions symptoms the server already sent (it is
// capped server-side at CURVE_SYMPTOM_LIMIT), so "All" shows the same data as
// "Top 8": there is nothing further to fetch or decompose per day beyond that
// limit (symptoms past it only exist as the daily "other" aggregate).
const TOP_N_OPTIONS = [
    { value: '5', label: 'Top 5' },
    { value: '8', label: 'Top 8' },
    { value: 'all', label: 'All' },
] as const;
type TopNValue = (typeof TOP_N_OPTIONS)[number]['value'];
const topN = ref<TopNValue>('8');

const topNLimit = computed(() =>
    topN.value === '5' ? 5 : props.symptoms.length,
);
const shownSymptoms = computed(() => props.symptoms.slice(0, topNLimit.value));
const foldedByTopN = computed(() => props.symptoms.slice(topNLimit.value));
const hasOther = computed(
    () => props.hidden.length > 0 || foldedByTopN.value.length > 0,
);
const dates = computed(() => props.days.map((d) => d.date));
const series = computed(() =>
    toChartSeries(
        props.days,
        shownSymptoms.value,
        hasOther.value,
        foldedByTopN.value,
    ),
);
const isolatedKey = computed(
    () => findIsolated(props.isolate, series.value)?.symptomKey ?? null,
);

// Narrowing Top N can drop the symptom the URL currently isolates. Mirrors
// Dashboard.vue's dropStaleIsolate, but for this component's own local state
// rather than a change in the fetched data.
watch(series, (current) => {
    if (props.isolate && !findIsolated(props.isolate, current)) {
        emit('isolate', null);
    }
});

// Reference lines describe the end of the window: its seven-day mean and the
// Outbreak threshold. They are computed by the query layer, not here.
const lastDay = computed(() => props.days[props.days.length - 1]);
const meanLine = computed(() => lastDay.value?.mean ?? null);
const thresholdLine = computed(() => lastDay.value?.threshold ?? null);

const onIsolate = (key: number | null) => {
    const target = series.value.find((s) => s.symptomKey === key);
    emit(
        'isolate',
        target ? isolateParamFor(target.symptomKey, target.label) : null,
    );
};

const onPointSelect = ({
    date,
    symptomKey,
}: {
    date: string;
    symptomKey: number;
}) => {
    const target = series.value.find((s) => s.symptomKey === symptomKey);
    // "Other" has no single symptom to filter on, so it opens that day's cases.
    const named = props.symptoms.some((s) => s.key === symptomKey);
    emit('select', { date, symptom: named ? target?.label : undefined });
};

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
                        Lines are cases per day for each symptom. A case is a
                        completed consultation with a tracked symptom, counted
                        once per illness episode (same patient and symptom
                        within 7 days), and never a follow-up visit. The dashed
                        lines are the seven-day mean and the Outbreak threshold:
                        mean plus 3 standard deviations of the previous seven
                        days, with at least 3 cases on the day. They use all
                        cases, so they are hidden while one symptom is shown.
                    </WidgetInfo>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Cases per day, {{ rangeLabel }}: {{ total }} total. Select a
                    line or a legend item to show one symptom. Select a point to
                    see the records.
                </p>
            </div>
            <div class="flex shrink-0 flex-col items-end gap-1.5">
                <div
                    v-if="symptoms.length > 5"
                    :class="CHART_UI.topNGroup"
                    role="group"
                    aria-label="Symptoms shown on the chart"
                >
                    <button
                        v-for="option in TOP_N_OPTIONS"
                        :key="option.value"
                        type="button"
                        :class="[
                            CHART_UI.topNButton,
                            topN === option.value
                                ? CHART_UI.topNButtonOn
                                : CHART_UI.topNButtonIdle,
                        ]"
                        :aria-pressed="topN === option.value"
                        @click="topN = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <div
                    v-if="hasOther"
                    class="flex items-center gap-1 text-xs text-slate-500"
                >
                    <span>All symptoms</span>
                    <InfoTip
                        label="List every symptom in this range"
                        align="end"
                    >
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
                            The least frequent symptoms are grouped as Other in
                            the chart.
                        </p>
                    </InfoTip>
                </div>
            </div>
        </div>

        <div class="mt-4 w-full">
            <EpidemicLineChart
                :dates="dates"
                :series="series"
                :mean-line="meanLine"
                :threshold-line="thresholdLine"
                :isolated-symptom-key="isolatedKey"
                :loading="loading"
                :empty-text="emptyText"
                @isolate="onIsolate"
                @point-select="onPointSelect"
            />

            <div v-if="total > 0" class="sr-only">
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
        </div>
    </article>
</template>
