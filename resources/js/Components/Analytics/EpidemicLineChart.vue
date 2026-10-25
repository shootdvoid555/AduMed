<script setup lang="ts">
import {
    attachChartClicks,
    BREAKPOINTS,
    buildOptions,
    CHART_UI,
    type ChartSeries,
} from '@/Components/Analytics/chartOptions';
import AppIcon from '@/Components/AppIcon.vue';
import { formatDay } from '@/composables/useAnalyticsFilters';
import {
    computed,
    defineAsyncComponent,
    h,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';

// The only place the epidemic curve is rendered. It receives prepared data,
// draws it with the options from chartOptions.ts, and reports interactions.
// It fetches nothing, computes no cases, and makes no styling decisions.

export type { ChartSeries };

const props = withDefaults(
    defineProps<{
        dates: string[];
        series: ChartSeries[];
        meanLine?: number | null;
        thresholdLine?: number | null;
        isolatedSymptomKey?: number | null;
        loading?: boolean;
        emptyText: string;
    }>(),
    {
        meanLine: null,
        thresholdLine: null,
        isolatedSymptomKey: null,
        loading: false,
    },
);

const emit = defineEmits<{
    isolate: [symptomKey: number | null];
    'point-select': [payload: { date: string; symptomKey: number }];
}>();

// Local registration: the library is only loaded where the chart is used.
const ChartSkeleton = () =>
    h('div', {
        class: CHART_UI.skeleton,
        role: 'status',
        'aria-label': 'Loading chart',
    });
const VueApexCharts = defineAsyncComponent({
    loader: () => import('vue3-apexcharts'),
    loadingComponent: ChartSkeleton,
    delay: 0,
});

// ─── State derived from props ────────────────────────────────────────────
const hasData = computed(() =>
    props.series.some((s) => s.counts.some((count) => (count ?? 0) > 0)),
);

// An isolation that names a symptom that is not in the data is ignored.
const isolatedKey = computed(() =>
    props.isolatedSymptomKey !== null &&
    props.series.some((s) => s.symptomKey === props.isolatedSymptomKey)
        ? props.isolatedSymptomKey
        : null,
);
const isIsolated = computed(() => isolatedKey.value !== null);

const visibleSeries = computed(() =>
    isIsolated.value
        ? props.series.filter((s) => s.symptomKey === isolatedKey.value)
        : props.series,
);

const isolatedLabel = computed(
    () =>
        props.series.find((s) => s.symptomKey === isolatedKey.value)?.label ??
        '',
);

// ─── Responsive ──────────────────────────────────────────────────────────
const isSmall = ref(false);
let media: MediaQueryList | null = null;
const onMedia = () => {
    isSmall.value = media?.matches ?? false;
};

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    if (typeof window.matchMedia !== 'function') return;
    media = window.matchMedia(`(max-width: ${BREAKPOINTS.small - 1}px)`);
    onMedia();
    media.addEventListener('change', onMedia);
});
onBeforeUnmount(() => {
    media?.removeEventListener('change', onMedia);
    document.removeEventListener('keydown', onKeydown);
});

// ─── Interactions ────────────────────────────────────────────────────────
// A click on a line or a legend item isolates that symptom (a second click
// restores). A click on a point opens the records. chartOptions.resolveClick
// gives points priority over lines, so one click never does both.

const toggleIsolate = (symptomKey: number) =>
    emit('isolate', isolatedKey.value === symptomKey ? null : symptomKey);

const onLineClick = (seriesIndex: number) => {
    const target = visibleSeries.value[seriesIndex];
    if (target) toggleIsolate(target.symptomKey);
};

const onPointSelect = (seriesIndex: number, dataPointIndex: number) => {
    const target = visibleSeries.value[seriesIndex];
    const date = props.dates[dataPointIndex];
    if (target && date)
        emit('point-select', { date, symptomKey: target.symptomKey });
};

const restoreAll = () => emit('isolate', null);

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && isIsolated.value) restoreAll();
}

// ─── Chart ───────────────────────────────────────────────────────────────
const built = computed(() =>
    buildOptions({
        dates: props.dates,
        series: visibleSeries.value,
        isolated: isIsolated.value,
        meanLine: props.meanLine,
        thresholdLine: props.thresholdLine,
        isSmall: isSmall.value,
        formatDate: formatDay,
        onRendered: (el) =>
            attachChartClicks(el, {
                onLine: onLineClick,
                onPoint: onPointSelect,
            }),
    }),
);

// A fresh chart whenever the visible set changes keeps ApexCharts in step with
// the props, so Vue stays the single source of truth for visibility.
const chartKey = computed(
    () =>
        `${visibleSeries.value.map((s) => s.symptomKey).join(',')}|${props.dates.length}|${isSmall.value}|${props.meanLine}|${props.thresholdLine}`,
);

// ─── Screen reader announcement ──────────────────────────────────────────
const announcement = ref('');
watch(isolatedKey, (now, before) => {
    if (now !== null) {
        announcement.value = `Showing only ${isolatedLabel.value}. Select again to show all.`;
    } else if (before !== null) {
        announcement.value = 'Showing all symptoms.';
    }
});
</script>

<template>
    <div data-epidemic-line-chart>
        <p class="sr-only" role="status" aria-live="polite">
            {{ announcement }}
        </p>

        <div
            v-if="loading"
            :class="CHART_UI.skeleton"
            role="status"
            aria-label="Loading chart"
        />

        <div v-else-if="!hasData" :class="CHART_UI.empty">
            <AppIcon name="activity" :class="CHART_UI.emptyIcon" />
            <p :class="CHART_UI.emptyText">{{ emptyText }}</p>
        </div>

        <template v-else>
            <div :class="CHART_UI.toolbar">
                <p :class="CHART_UI.toolbarNote">
                    <template v-if="isIsolated">
                        Showing only {{ isolatedLabel }}
                    </template>
                </p>
                <button
                    v-if="isIsolated"
                    type="button"
                    data-show-all
                    :class="CHART_UI.showAll"
                    @click="restoreAll"
                >
                    Show all
                </button>
            </div>

            <VueApexCharts
                :key="chartKey"
                type="line"
                width="100%"
                :height="built.options.chart?.height"
                :options="built.options"
                :series="built.series"
            />

            <ul :class="CHART_UI.legendList" aria-label="Symptoms">
                <li v-for="s in series" :key="s.symptomKey">
                    <button
                        type="button"
                        data-legend-item
                        :class="[
                            CHART_UI.legendItem,
                            isIsolated && s.symptomKey !== isolatedKey
                                ? CHART_UI.legendItemMuted
                                : '',
                        ]"
                        :aria-pressed="s.symptomKey === isolatedKey"
                        :aria-label="
                            s.symptomKey === isolatedKey
                                ? `Showing only ${s.label}. Select to show all`
                                : `Show only ${s.label}`
                        "
                        @click="toggleIsolate(s.symptomKey)"
                    >
                        <span
                            :class="CHART_UI.legendDot"
                            :style="{ backgroundColor: s.color }"
                            aria-hidden="true"
                        />
                        {{ s.label }}
                    </button>
                </li>
            </ul>
        </template>
    </div>
</template>
