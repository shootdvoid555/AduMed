<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const SYMPTOM_COLORS = {
    fever: '#ee4444',
    conjunctivitis: '#f59e0b',
    gastroenteritis: '#8b5cf6',
};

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

// ─── Dummy data: 90 days anchored to today ──────────────────────────────────
const allData = (() => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const fever = [
        1,1,2,3,4,6,7,8,7,6,5,4,3,2,1,1,2,3,5,7,8,7,6,5,4,3,2,1,1,2,
        3,4,5,6,7,6,5,4,3,2,2,3,4,6,8,7,6,5,4,3,2,2,3,4,5,5,4,3,2,1,
        1,2,3,4,5,6,7,8,7,6,5,4,3,2,2,3,5,7,8,7,6,5,4,3,2,2,1,2,3,2,
    ];
    const conjunctivitis = [
        0,1,1,2,3,3,4,3,3,2,2,1,1,0,0,1,1,2,3,4,4,3,2,2,1,1,0,0,1,1,
        2,2,3,3,4,3,3,2,2,1,1,2,3,4,4,3,3,2,2,1,0,1,2,3,3,2,2,1,1,0,
        0,1,1,2,2,3,3,4,3,3,2,2,1,1,0,1,2,3,4,4,3,2,2,1,1,0,1,1,2,1,
    ];
    const gastroenteritis = [
        0,0,1,1,2,3,3,4,5,4,3,3,2,1,1,1,2,3,4,5,4,4,3,2,1,1,0,1,1,2,
        2,3,4,5,5,4,3,2,2,1,1,2,3,4,5,5,4,3,2,1,1,1,2,3,4,3,3,2,1,1,
        0,0,1,1,2,3,3,4,5,4,3,3,2,1,1,2,3,4,5,4,4,3,2,1,1,0,1,2,1,0,
    ];

    return Array.from({ length: 90 }, (_, i) => {
        const d = new Date(today);
        d.setDate(today.getDate() - (89 - i));
        return {
            date: d.getTime(),
            fever:           fever[i]           ?? 0,
            conjunctivitis:  conjunctivitis[i]  ?? 0,
            gastroenteritis: gastroenteritis[i] ?? 0,
        };
    });
})();

// O(1) lookup by 'YYYY-MM-DD'
const dataByDate = new Map(
    allData.map((d) => {
        const dt  = new Date(d.date);
        const key = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
        return [key, d];
    }),
);

// ─── Month-view dataset (30D mode) ───────────────────────────────────────────
type DayEntry = { date: number; fever: number | null; conjunctivitis: number | null; gastroenteritis: number | null };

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
        const found    = dataByDate.get(key);
        const isFuture = ts > todayMs;
        return {
            date:            ts,
            fever:           isFuture ? null : (found?.fever           ?? 0),
            conjunctivitis:  isFuture ? null : (found?.conjunctivitis  ?? 0),
            gastroenteritis: isFuture ? null : (found?.gastroenteritis ?? 0),
        };
    });
});

// ─── Sliding-window dataset (3D / 7D / 14D) ─────────────────────────────────
const activeDays = computed(() => ranges.find((r) => r.label === activeRange.value)?.days ?? 14);

const maxOffset = computed(() =>
    activeRange.value === '30D'
        ? 2
        : Math.floor((allData.length - activeDays.value) / activeDays.value),
);

const slicedData = computed<DayEntry[]>(() => {
    if (activeRange.value === '30D') return monthData.value;
    const end   = allData.length - periodOffset.value * activeDays.value;
    const start = Math.max(0, end - activeDays.value);
    return allData.slice(start, end);
});

// ─── Chart series ────────────────────────────────────────────────────────────
const activeSeries = computed(() => [
    { name: 'Fever',           data: slicedData.value.map((d) => [d.date, d.fever]) },
    { name: 'Conjunctivitis',  data: slicedData.value.map((d) => [d.date, d.conjunctivitis]) },
    { name: 'Gastroenteritis', data: slicedData.value.map((d) => [d.date, d.gastroenteritis]) },
]);

// ─── Subtitle ────────────────────────────────────────────────────────────────
const formatShort = (d: Date) =>
    new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric' }).format(d);

const subtitle = computed(() => {
    const slice = slicedData.value;
    if (!slice.length) return '';

    if (activeRange.value === '30D') {
        const first     = new Date(slice[0].date);
        const last      = new Date(slice[slice.length - 1].date);
        const monthName = first.toLocaleString('en-US', { month: 'long', year: 'numeric' });
        return `${monthName} — ${formatShort(first)} – ${formatShort(last)}`;
    }

    const start = formatShort(new Date(slice[0].date));
    const end   = formatShort(new Date(slice[slice.length - 1].date));
    return `${activeDays.value}-day case trend by disease — ${start} – ${end}`;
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
    colors:      [SYMPTOM_COLORS.fever, SYMPTOM_COLORS.conjunctivitis, SYMPTOM_COLORS.gastroenteritis],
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
            style:             { fontSize: '11px', colors: '#94a3b8' },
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
            style:     { fontSize: '11px', colors: '#94a3b8' },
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
const legendItems = [
    { label: 'Fever',           color: SYMPTOM_COLORS.fever },
    { label: 'Conjunctivitis',  color: SYMPTOM_COLORS.conjunctivitis },
    { label: 'Gastroenteritis', color: SYMPTOM_COLORS.gastroenteritis },
];

const navBase     = 'flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition';
const navActive   = 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50';
const navDisabled = 'border-slate-100 bg-white text-slate-300 cursor-not-allowed';
</script>

<template>
    <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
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
            <VueApexCharts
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
