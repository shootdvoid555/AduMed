<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

type SeriesPoint = { date: string; counts: Record<string, number> };

const props = defineProps<{
    conditions: string[];
    series: SeriesPoint[];
}>();

// Stable palette cycled across whatever real conditions the backend returns;
// "Other" is always pinned to a neutral gray.
const PALETTE = ['#ee4444', '#f59e0b', '#8b5cf6', '#0ea5e9', '#22c55e'];
const OTHER_COLOR = '#94a3b8';

const conditionColor = (condition: string, index: number) =>
    condition === 'Other' ? OTHER_COLOR : PALETTE[index % PALETTE.length];

const ranges = [
    { label: '3D',  days: 3  },
    { label: '7D',  days: 7  },
    { label: '14D', days: 14 },
    { label: '30D', days: 30 },
] as const;

type RangeLabel = (typeof ranges)[number]['label'];

const activeRange  = ref<RangeLabel>('14D');
const periodOffset = ref(0);

watch(activeRange, () => { periodOffset.value = 0; });

// ─── Real data from the backend, keyed by day ───────────────────────────────
type DayEntry = { date: number } & Record<string, number | null>;

const allData = computed<DayEntry[]>(() =>
    props.series.map((point) => {
        const [year, month, day] = point.date.split('-').map(Number);
        const entry: DayEntry = { date: new Date(year, month - 1, day).getTime() };
        for (const condition of props.conditions) {
            entry[condition] = point.counts[condition] ?? 0;
        }
        return entry;
    }),
);

// O(1) lookup by 'YYYY-MM-DD'
const dataByDate = computed(() => {
    const map = new Map<string, DayEntry>();
    for (const d of allData.value) {
        const dt  = new Date(d.date);
        const key = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
        map.set(key, d);
    }
    return map;
});

// ─── Month-view dataset (30D mode) ───────────────────────────────────────────
const monthData = computed<DayEntry[]>(() => {
    const anchor = new Date();
    anchor.setDate(1);
    anchor.setHours(0, 0, 0, 0);
    anchor.setMonth(anchor.getMonth() - periodOffset.value);

    const year        = anchor.getFullYear();
    const month       = anchor.getMonth();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const todayMs     = new Date(new Date().setHours(0, 0, 0, 0)).getTime();

    return Array.from({ length: daysInMonth }, (_, i) => {
        const d   = new Date(year, month, i + 1);
        const ts  = d.getTime();
        const key = `${year}-${String(month + 1).padStart(2, '0')}-${String(i + 1).padStart(2, '0')}`;
        const found    = dataByDate.value.get(key);
        const isFuture = ts > todayMs;

        const entry: DayEntry = { date: ts };
        for (const condition of props.conditions) {
            entry[condition] = isFuture ? null : (found?.[condition] ?? 0);
        }
        return entry;
    });
});

// ─── Sliding-window dataset (3D / 7D / 14D) ─────────────────────────────────
const activeDays = computed(() => ranges.find((r) => r.label === activeRange.value)?.days ?? 14);

const maxOffset = computed(() =>
    activeRange.value === '30D'
        ? 2
        : Math.floor((allData.value.length - activeDays.value) / activeDays.value),
);

const slicedData = computed<DayEntry[]>(() => {
    if (activeRange.value === '30D') return monthData.value;
    const end   = allData.value.length - periodOffset.value * activeDays.value;
    const start = Math.max(0, end - activeDays.value);
    return allData.value.slice(start, end);
});

// ─── Chart series ────────────────────────────────────────────────────────────
const activeSeries = computed(() =>
    props.conditions.map((condition) => ({
        name: condition,
        data: slicedData.value.map((d) => [d.date, d[condition]]),
    })),
);

const hasCases = computed(() =>
    slicedData.value.some((day) =>
        props.conditions.some((condition) => (day[condition] ?? 0) > 0),
    ),
);

// ─── Subtitle ────────────────────────────────────────────────────────────────
const formatShort = (d: Date) =>
    new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric' }).format(d);

const subtitle = computed(() => {
    const slice = slicedData.value;
    if (!slice.length) return '';

    const start = formatShort(new Date(slice[0].date));
    const end   = formatShort(new Date(slice[slice.length - 1].date));
    return `${activeDays.value}-day case trend by condition: ${start} – ${end}`;
});

// ─── x-axis max ──────────────────────────────────────────────────────────────
const xMax = computed(() => {
    const slice = slicedData.value;
    if (!slice.length) return undefined;

    if (activeRange.value === '30D') {
        // extend to first day of next month so the full month is visible
        const last = new Date(slice[slice.length - 1].date);
        return new Date(last.getFullYear(), last.getMonth() + 1, 1).getTime();
    }
    // 1 hour buffer — enough to show last label without dead space
    return slice[slice.length - 1].date + 3_600_000;
});

// ─── Chart options ───────────────────────────────────────────────────────────
const chartOptions = computed(() => ({
    chart: {
        type:        'area' as const,
        width:       '100%',
        height:      264,
        toolbar:     { show: false },
        zoom:        { enabled: false },
        animations:  { enabled: true, speed: 300 },
        fontFamily:  'inherit',
    },
    colors:      props.conditions.map(conditionColor),
    stroke:      { curve: 'smooth' as const, width: 2 },
    fill: {
        type:     'gradient',
        gradient: { shadeIntensity: 1, opacityFrom: 0.30, opacityTo: 0.03, stops: [0, 100] },
    },
    dataLabels:  { enabled: false },
    xaxis: {
        type:        'datetime' as const,
        min:         slicedData.value[0]?.date,
        max:         xMax.value,
        tickAmount:  activeRange.value === '30D' ? 10 : Math.min(activeDays.value, 10),
        labels: {
            style:             { fontSize: '11px', fontWeight: 600, colors: '#94a3b8' },
            offsetY:           4,
            datetimeUTC:       false,
            datetimeFormatter: {
                year:  'yyyy',
                month: "MMM 'yy",
                day:   'dd MMM',
                hour:  'dd MMM',   // prevents hour-level labels on short ranges
            },
        },
        axisBorder: { show: false },
        axisTicks:  { show: false },
    },
    yaxis: {
        min:        0,
        tickAmount: 4,
        labels: {
            style:     { fontSize: '11px', fontWeight: 600, colors: '#94a3b8' },
            offsetX:   -4,
            formatter: (val: number) => Math.round(val).toString(),
        },
    },
    grid: {
        borderColor:     '#f1f5f9',
        strokeDashArray: 4,
        xaxis:           { lines: { show: false } },
        yaxis:           { lines: { show: true  } },
        padding:         { top: 0, right: 8, bottom: 0, left: 0 },
    },
    tooltip: {
        shared:    true,
        intersect: false,
        x:         { format: 'dd MMM yyyy' },
        style:     { fontSize: '12px' },
    },
    legend:  { show: false },
    markers: { size: 0 },
}));

// ─── Legend ──────────────────────────────────────────────────────────────────
const legendItems = computed(() =>
    props.conditions.map((condition, index) => ({
        label: condition,
        color: conditionColor(condition, index),
    })),
);

const navBase     = 'flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition';
const navActive   = 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50';
const navDisabled = 'border-slate-100 bg-white text-slate-300 cursor-not-allowed';
</script>

<template>
    <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Epidemic Curve</h2>
                <p class="mt-1 text-xs text-slate-500">{{ subtitle }}</p>
            </div>

            <!-- Range selector -->
            <div class="flex items-center gap-2">
                <button
                    v-for="range in ranges"
                    :key="range.label"
                    type="button"
                    class="rounded-lg border px-3 py-1.5 text-xs font-semibold transition"
                    :class="
                        activeRange === range.label
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                    "
                    @click="activeRange = range.label"
                >
                    {{ range.label }}
                </button>
            </div>
        </div>

        <!-- Chart -->
        <div class="mt-5 w-full">
            <div
                v-if="!hasCases"
                class="flex h-[264px] flex-col items-center justify-center gap-2 text-center"
            >
                <AppIcon name="activity" class="h-8 w-8 text-slate-300" />
                <p class="text-sm font-medium text-slate-500">No cases recorded in this period</p>
                <p class="text-xs text-slate-400">Completed consultations will appear here.</p>
            </div>

            <VueApexCharts
                v-else
                type="area"
                width="100%"
                height="264"
                :options="chartOptions"
                :series="activeSeries"
            />
        </div>

        <!-- Bottom row: nav + legend -->
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <!-- Period navigation -->
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    :class="[navBase, periodOffset < maxOffset ? navActive : navDisabled]"
                    :disabled="periodOffset >= maxOffset"
                    @click="periodOffset < maxOffset && periodOffset++"
                >
                    <AppIcon name="chevron-left" class="h-3.5 w-3.5" /> Prev
                </button>
                <button
                    type="button"
                    :class="[navBase, periodOffset > 0 ? navActive : navDisabled]"
                    :disabled="periodOffset === 0"
                    @click="periodOffset = 0"
                >
                    Current
                </button>
                <button
                    type="button"
                    :class="[navBase, periodOffset > 0 ? navActive : navDisabled]"
                    :disabled="periodOffset === 0"
                    @click="periodOffset > 0 && periodOffset--"
                >
                    Next <AppIcon name="chevron-right" class="h-3.5 w-3.5" />
                </button>
            </div>

            <!-- Legend -->
            <div class="flex flex-wrap items-center gap-4">
                <div
                    v-for="item in legendItems"
                    :key="item.label"
                    class="flex items-center gap-2"
                >
                    <span
                        class="h-2.5 w-2.5 flex-shrink-0 rounded-full"
                        :style="{ backgroundColor: item.color }"
                    />
                    <span class="text-xs font-medium text-slate-600">{{ item.label }}</span>
                </div>
            </div>
        </div>
    </article>
</template>
