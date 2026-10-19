<script setup lang="ts">
import AnalyticsFilterBar from '@/Components/Analytics/AnalyticsFilterBar.vue';
import SymptomClustersCard, {
    type Cluster,
} from '@/Components/Analytics/SymptomClustersCard.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import CasesByAffiliationCard, {
    type AffiliationCase,
} from '@/Components/CasesByAffiliationCard.vue';
import EpidemicCurveChart from '@/Components/EpidemicCurveChart.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import {
    describeFilters,
    emptyMessage,
    findIsolated,
    formatDay,
    readIsolate,
    replaceIsolateInUrl,
    sourceLine,
    toChartSeries,
    toSearchParams,
    visit,
    withQuery,
    type AnalyticsFilterState,
    type CurveDay,
    type CurveSymptom,
    type FilterOptions,
    type Provenance,
    type WindowInfo,
} from '@/composables/useAnalyticsFilters';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type Tiles = {
    consultationsToday: number;
    cases: number;
    activeOutbreaks: number;
    attackRate: {
        rate: number;
        unit_name: string | null;
        patient_type: string | null;
        threshold: number;
    };
};

const props = defineProps<{
    summary: { activeStaffCount: number };
    tiles: Tiles;
    epidemicCurve: {
        days: CurveDay[];
        symptoms: CurveSymptom[];
        hidden: CurveSymptom[];
        total: number;
    };
    casesByAffiliation: AffiliationCase[];
    clusters: Cluster[];
    filters: AnalyticsFilterState;
    options: FilterOptions;
    window: WindowInfo;
    provenance: Provenance;
    attackRateThreshold: number;
}>();

const clusterSort = ref<'status' | 'attack_rate'>('status');

// ─── Isolating one symptom on the epidemic curve ────────────────────────────
// The isolated symptom lives in the URL (?isolate=cough) so a refresh or a shared
// link keeps it. It only controls what the chart shows; the symptom filter still
// decides which symptoms are in the data.
const page = usePage();
const isolate = ref<string | null>(readIsolate(page.url));
watch(
    () => page.url,
    (url) => {
        isolate.value = readIsolate(url);
    },
);

const setIsolate = (param: string | null) => {
    isolate.value = param;
    replaceIsolateInUrl(param);
};

// An isolation that is not in the data is cleared (from the page and the URL).
const dropStaleIsolate = () => {
    if (isolate.value === null) return;
    const curve = props.epidemicCurve;
    const series = toChartSeries(
        curve.days,
        curve.symptoms,
        curve.hidden.length > 0,
    );
    if (!findIsolated(isolate.value, series)) setIsolate(null);
};
// On first load Inertia rewrites the address bar after setup, so wait until mounted.
onMounted(dropStaleIsolate);
watch(() => props.epidemicCurve, dropStaleIsolate);

// Shows a skeleton while a filter or date change is loading.
const loadingCurve = ref(false);
const stopStart = router.on('start', () => (loadingCurve.value = true));
const stopFinish = router.on('finish', () => (loadingCurve.value = false));
onBeforeUnmount(() => {
    stopStart();
    stopFinish();
});

// ─── Navigation ──────────────────────────────────────────────────────────────
const changeFilters = (next: AnalyticsFilterState) => {
    clusterSort.value = 'status';
    visit(route('dashboard'), next, { isolate: isolate.value ?? undefined });
};

const openDrill = (
    filters: AnalyticsFilterState,
    extras: Record<string, string | undefined> = {},
) => {
    router.visit(
        withQuery(
            route('dashboard.drill-through.index'),
            toSearchParams(filters, extras),
        ),
    );
};

const showClusters = (sort: 'status' | 'attack_rate') => {
    clusterSort.value = sort;
    const el = document.getElementById('symptom-clusters');
    el?.scrollIntoView({ block: 'start' });
    el?.focus({ preventScroll: true });
};

const onCurveSelect = ({ date, symptom }: { date: string; symptom?: string }) =>
    openDrill(
        symptom ? { ...props.filters, symptom: [symptom] } : props.filters,
        { day: date },
    );

// A drill link selects exactly that unit: by its live college or department id
// when it has one, otherwise by its analytics key (unassigned or older units).
const unitFilter = (unit: {
    college_id: number | null;
    department_id: number | null;
    unit_key: number;
}): Pick<AnalyticsFilterState, 'college' | 'department' | 'unit'> =>
    unit.college_id !== null
        ? { college: [unit.college_id], department: [], unit: [] }
        : unit.department_id !== null
          ? { college: [], department: [unit.department_id], unit: [] }
          : { college: [], department: [], unit: [unit.unit_key] };

const onAffiliationSelect = (item: AffiliationCase) =>
    openDrill({ ...props.filters, ...unitFilter(item) });

const onClusterSelect = (cluster: Cluster) =>
    openDrill({
        ...props.filters,
        symptom: [cluster.symptom],
        ...unitFilter(cluster),
    });

// ─── Provenance ──────────────────────────────────────────────────────────────
const branchNames = computed(() =>
    (props.filters.branch ?? []).map(
        (key) =>
            props.options.branches.find((b) => b.key === key)?.name ??
            `Branch ${key}`,
    ),
);

const filterText = computed(() =>
    describeFilters(props.filters, props.options),
);

const periodSource = computed(() =>
    sourceLine({
        filterText: filterText.value,
        branchNames: branchNames.value,
        start: props.window.start,
        end: props.window.end,
        updatedAt: props.provenance.updated_at,
    }),
);
const periodSourceWithPopulation = computed(() =>
    sourceLine({
        filterText: filterText.value,
        branchNames: branchNames.value,
        start: props.window.start,
        end: props.window.end,
        updatedAt: props.provenance.updated_at,
        population: props.provenance.population_source,
    }),
);
// Consultations Today ignores the date range and the symptom filter.
const todaySource = computed(() =>
    sourceLine({
        filterText: describeFilters(
            { ...props.filters, symptom: [] },
            props.options,
        ),
        branchNames: branchNames.value,
        start: props.window.today,
        end: props.window.today,
        updatedAt: props.provenance.updated_at,
        today: true,
    }),
);

const emptyText = computed(() =>
    emptyMessage(props.provenance.last_consultation_at),
);
const rangeText = computed(
    () => `${formatDay(props.window.start)} to ${formatDay(props.window.end)}`,
);

// ─── Tiles ───────────────────────────────────────────────────────────────────
type MetricCard = {
    key: string;
    label: string;
    value: number;
    suffix?: string;
    note: string;
    source: string;
    info: string;
    infoLabel: string;
    cardBg: string;
    cardBorder: string;
    iconColor: string;
    glyph: IconName;
    action: () => void;
    actionLabel: string;
};

const metricCards = computed<MetricCard[]>(() => {
    const topOutbreak = props.clusters.find((c) => c.status === 'Outbreak');
    const alert = props.tiles.attackRate;

    return [
        {
            key: 'today',
            label: 'Consultations Today',
            value: props.tiles.consultationsToday,
            note:
                props.tiles.consultationsToday === 0
                    ? 'No completed consultations today'
                    : `Completed consultations on ${formatDay(props.window.today)}`,
            source: todaySource.value,
            infoLabel: 'About consultations today',
            info: 'All completed consultations today. It ignores the date range and the symptom filter, and follows the branch, patient type, college or office and source filters.',
            cardBg: 'bg-brand-50',
            cardBorder: 'border-brand-300',
            iconColor: 'text-brand-700',
            glyph: 'stethoscope',
            action: () => openDrill(props.filters, { metric: 'today' }),
            actionLabel: 'Show consultations today',
        },
        {
            key: 'cases',
            label: `Cases, ${props.window.label}`,
            value: props.tiles.cases,
            note:
                props.tiles.cases === 0
                    ? 'No cases in this range'
                    : 'Completed consultations with a tracked symptom',
            source: periodSource.value,
            infoLabel: 'About cases',
            info: 'A case is a completed consultation with at least one tracked symptom, counted once per illness episode. The same patient with the same symptom within 7 days is one case. Follow-up visits are not new cases.',
            cardBg: 'bg-sky-50',
            cardBorder: 'border-sky-300',
            iconColor: 'text-sky-700',
            glyph: 'activity',
            action: () => openDrill(props.filters),
            actionLabel: 'Show cases',
        },
        {
            key: 'outbreaks',
            label: 'Active Outbreaks',
            value: props.tiles.activeOutbreaks,
            note: !topOutbreak
                ? 'No clusters at outbreak level'
                : `${topOutbreak.symptom} in ${topOutbreak.unit_name} leading`,
            source: periodSource.value,
            infoLabel: 'About active outbreaks',
            info: 'Clusters (one symptom in one college or office) that reached Outbreak status in the date range: at least 3 cases on a day and at least the mean plus 3 standard deviations of the previous seven days.',
            cardBg: 'bg-red-50',
            cardBorder: 'border-red-300',
            iconColor: 'text-red-700',
            glyph: 'exclamation-triangle',
            action: () => showClusters('status'),
            actionLabel: 'Show symptom clusters',
        },
        {
            key: 'attack',
            label: 'Attack Rate Alert',
            value: alert.rate,
            suffix: '%',
            note: !alert.unit_name
                ? 'No college or office has cases in this range'
                : `${alert.unit_name} highest, alert at ${alert.threshold}%`,
            source: periodSourceWithPopulation.value,
            infoLabel: 'About attack rate',
            info: 'Attack rate is new cases divided by the population at risk, times 100. The population is the registered active accounts of that college or office. The tile shows the highest rate in the range.',
            cardBg: 'bg-amber-50',
            cardBorder: 'border-amber-300',
            iconColor: 'text-amber-700',
            glyph: 'trending-up',
            action: () => showClusters('attack_rate'),
            actionLabel: 'Show symptom clusters by attack rate',
        },
    ];
});

// Active Staff stays exactly as it was: it is not part of the analytics filters.
const activeStaffCard = computed(() => ({
    label: 'Active Staff',
    value: props.summary.activeStaffCount,
    note:
        props.summary.activeStaffCount === 0
            ? 'No staff currently logged in'
            : 'Staff currently logged in',
    cardBg: 'bg-slate-50',
    cardBorder: 'border-slate-300',
    iconColor: 'text-slate-700',
    glyph: 'users' as IconName,
}));
</script>

<template>
    <Head title="Outbreak Analytics" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            Outbreak Analytics
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-4">
            <AnalyticsFilterBar
                :filters="filters"
                :options="options"
                :window="window"
                @change="changeFilters"
            />

            <section
                class="grid gap-3 md:grid-cols-2 xl:grid-cols-5"
                aria-label="Key figures"
            >
                <article
                    v-for="card in metricCards"
                    :key="card.key"
                    :class="[
                        'flex flex-col rounded-lg border shadow-sm',
                        card.cardBg,
                        card.cardBorder,
                    ]"
                >
                    <div
                        class="flex items-start justify-between gap-3 px-4 pt-4"
                    >
                        <div class="flex min-h-[2.5rem] items-start gap-1.5">
                            <p
                                class="text-xs font-semibold uppercase leading-5 tracking-[0.1em] text-slate-500"
                            >
                                {{ card.label }}
                            </p>
                            <span class="mt-0.5">
                                <WidgetInfo
                                    :label="card.infoLabel"
                                    :source="card.source"
                                    >{{ card.info }}</WidgetInfo
                                >
                            </span>
                        </div>
                        <div
                            class="rounded-lg bg-white p-2.5 shadow-sm"
                            :class="card.iconColor"
                        >
                            <AppIcon :name="card.glyph" class="h-5 w-5" />
                        </div>
                    </div>
                    <button
                        type="button"
                        class="w-full flex-1 rounded-b-lg px-4 pb-4 pt-1 text-left hover:bg-white/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        :aria-label="`${card.label}: ${card.value}${card.suffix ?? ''}. ${card.actionLabel}`"
                        @click="card.action()"
                    >
                        <p
                            class="text-4xl font-semibold tracking-tight text-slate-900"
                        >
                            {{ card.value }}{{ card.suffix ?? '' }}
                        </p>
                        <p class="mt-2 text-xs text-slate-500">
                            {{ card.note }}
                        </p>
                    </button>
                </article>

                <article
                    :class="[
                        'rounded-lg border p-4 shadow-sm',
                        activeStaffCard.cardBg,
                        activeStaffCard.cardBorder,
                    ]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p
                                class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500"
                            >
                                {{ activeStaffCard.label }}
                            </p>
                            <p
                                class="mt-2 text-4xl font-semibold tracking-tight text-slate-900"
                            >
                                {{ activeStaffCard.value }}
                            </p>
                            <p class="mt-3 text-xs text-slate-500">
                                {{ activeStaffCard.note }}
                            </p>
                        </div>
                        <div
                            class="rounded-lg bg-white p-3 shadow-sm"
                            :class="activeStaffCard.iconColor"
                        >
                            <AppIcon
                                :name="activeStaffCard.glyph"
                                class="h-6 w-6"
                            />
                        </div>
                    </div>
                </article>
            </section>

            <section>
                <EpidemicCurveChart
                    :days="epidemicCurve.days"
                    :symptoms="epidemicCurve.symptoms"
                    :hidden="epidemicCurve.hidden"
                    :total="epidemicCurve.total"
                    :range-label="window.label"
                    :source-text="periodSource"
                    :empty-text="emptyText"
                    :isolate="isolate"
                    :loading="loadingCurve"
                    @isolate="setIsolate"
                    @select="onCurveSelect"
                />
            </section>

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-5">
                <div class="min-w-0 lg:col-span-2">
                    <CasesByAffiliationCard
                        :items="casesByAffiliation"
                        :range-label="window.label"
                        :source-text="periodSourceWithPopulation"
                        :empty-text="emptyText"
                        @select="onAffiliationSelect"
                    />
                </div>
                <div class="min-w-0 lg:col-span-3">
                    <SymptomClustersCard
                        :clusters="clusters"
                        :range-text="rangeText"
                        :source-text="periodSourceWithPopulation"
                        :empty-text="emptyText"
                        :sort-by="clusterSort"
                        @select="onClusterSelect"
                    />
                </div>
            </section>
        </div>
    </div>
</template>
