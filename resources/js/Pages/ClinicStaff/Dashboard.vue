<script setup lang="ts">
import ActiveOutbreaksDetail from '@/Components/Analytics/ActiveOutbreaksDetail.vue';
import AnalyticsDetailModal from '@/Components/Analytics/AnalyticsDetailModal.vue';
import AnalyticsFilterBar from '@/Components/Analytics/AnalyticsFilterBar.vue';
import AttackRateAlertDetail from '@/Components/Analytics/AttackRateAlertDetail.vue';
import CasesDetail from '@/Components/Analytics/CasesDetail.vue';
import ConsultationsTodayDetail from '@/Components/Analytics/ConsultationsTodayDetail.vue';
import DrillThroughModal from '@/Components/Analytics/DrillThroughModal.vue';
import MetricGlyph, {
    type MetricGlyphName,
} from '@/Components/Analytics/MetricGlyph.vue';
import OutbreakStatusStrip from '@/Components/Analytics/OutbreakStatusStrip.vue';
import SymptomClustersCard, {
    type Cluster,
} from '@/Components/Analytics/SymptomClustersCard.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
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
    visit,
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
    pendingWarnings: number;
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
const clustersCard = ref<InstanceType<typeof SymptomClustersCard>>();
const reviewWarnings = () => clustersCard.value?.openWithStatus('Warning');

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

// ─── Modals ──────────────────────────────────────────────────────────────
// The drill-through list and each metric card's detail view are popups on
// this same page: opening one never navigates away, so the dashboard's own
// filters, scroll position and chart state are untouched when it closes.

type CardModal = 'today' | 'cases' | 'outbreaks' | 'attack' | null;
const activeCardModal = ref<CardModal>(null);
const closeCardModal = () => (activeCardModal.value = null);

const drill = ref<{
    filters: AnalyticsFilterState;
    extras: Record<string, string | undefined>;
} | null>(null);

const openDrill = (
    filters: AnalyticsFilterState,
    extras: Record<string, string | undefined> = {},
) => {
    closeCardModal();
    drill.value = { filters, extras };
};
const closeDrill = () => (drill.value = null);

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

// From inside the Cases detail modal: drill into one symptom or one unit.
const onCasesSelectSymptom = (symptom: string) =>
    openDrill({ ...props.filters, symptom: [symptom] });
const onCasesSelectUnit = (item: AffiliationCase) => onAffiliationSelect(item);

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
    iconBox: string; // size and position of the large background icon (Figma)
    glyph: MetricGlyphName;
    action: () => void;
    actionLabel: string;
};

const metricCards = computed<MetricCard[]>(() => {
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
            cardBg: 'bg-[#eef0f9]',
            cardBorder: 'border-[#8790ce]',
            iconColor: 'text-[#8790ce]',
            iconBox: 'h-[120px] w-[120px] -right-[19px] -top-[15px]',
            glyph: 'stethoscope',
            action: () => (activeCardModal.value = 'today'),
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
            cardBg: 'bg-[#f2f9fe]',
            cardBorder: 'border-[#91d1f8]',
            iconColor: 'text-[#6e9cc6]',
            iconBox: 'h-[108px] w-[108px] -right-[23px] -top-[17px]',
            glyph: 'wave-signal',
            action: () => (activeCardModal.value = 'cases'),
            actionLabel: 'Show cases',
        },
        {
            key: 'outbreaks',
            label: 'Active Outbreaks',
            value: props.tiles.activeOutbreaks,
            note:
                props.tiles.pendingWarnings === 0
                    ? 'No warnings pending'
                    : `${props.tiles.pendingWarnings} warning${props.tiles.pendingWarnings === 1 ? '' : 's'} pending`,
            source: periodSource.value,
            infoLabel: 'About active outbreaks',
            info: 'Clusters (one symptom in one college or office) that reached Outbreak status in the date range: at least 3 cases on a day and at least the mean plus 3 standard deviations of the previous seven days.',
            cardBg: 'bg-[#fcf2f2]',
            cardBorder: 'border-[#f0a9a7]',
            iconColor: 'text-[#d4807e]',
            iconBox: 'h-[92px] w-[92px] -right-[3px] -top-[3px]',
            glyph: 'triangle-alert',
            action: () => (activeCardModal.value = 'outbreaks'),
            actionLabel: 'Show active outbreaks',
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
            cardBg: 'bg-[#fefbed]',
            cardBorder: 'border-[#f5d565]',
            iconColor: 'text-[#f5d565]',
            iconBox: 'h-[87px] w-[87px] -right-[2px] -top-[20px]',
            glyph: 'trend-up',
            action: () => (activeCardModal.value = 'attack'),
            actionLabel: 'Show attack rate detail',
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
    cardBg: 'bg-[#eef0f9]',
    cardBorder: 'border-[#cdd5e0]',
    iconColor: 'text-[#70758a]',
    iconBox: 'h-[87px] w-[87px] -right-[5px] -top-[18px]',
    glyph: 'users' as MetricGlyphName,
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

            <OutbreakStatusStrip
                :clusters="clusters"
                @review="reviewWarnings"
            />

            <section
                class="grid gap-3 md:grid-cols-2 xl:grid-cols-5"
                aria-label="Key figures"
            >
                <!-- Clickable cards. The whole card is the click target (the button
                     stretches over it); the info icon sits above it so it keeps its
                     own tooltip. Hover and keyboard focus lift the card slightly. -->
                <article
                    v-for="card in metricCards"
                    :key="card.key"
                    :class="[
                        'relative flex min-h-[121px] flex-col rounded-[10px] border px-3 py-[17px] text-[#6e7191] shadow-sm',
                        'transition duration-200 ease-out',
                        'hover:z-10 hover:scale-[1.03] hover:shadow-md',
                        'focus-within:z-10 focus-within:scale-[1.03] focus-within:shadow-md',
                        'active:scale-100',
                        'motion-reduce:transform-none motion-reduce:transition-none',
                        card.cardBg,
                        card.cardBorder,
                    ]"
                >
                    <div
                        class="pointer-events-none absolute inset-0 overflow-hidden rounded-[10px]"
                        aria-hidden="true"
                    >
                        <MetricGlyph
                            :name="card.glyph"
                            :class="['absolute', card.iconBox, card.iconColor]"
                        />
                    </div>
                    <div class="relative flex items-start gap-1">
                        <p
                            class="text-sm leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
                        >
                            {{ card.label }}
                        </p>
                        <span class="relative z-10 mt-0.5 shrink-0">
                            <WidgetInfo
                                :label="card.infoLabel"
                                :source="card.source"
                                >{{ card.info }}</WidgetInfo
                            >
                        </span>
                    </div>
                    <button
                        type="button"
                        class="mt-1.5 w-full flex-1 cursor-pointer text-left after:absolute after:inset-0 after:rounded-[10px] focus:outline-none focus-visible:after:ring-2 focus-visible:after:ring-brand-500"
                        :aria-label="`${card.label}: ${card.value}${card.suffix ?? ''}. ${card.actionLabel}`"
                        @click="card.action()"
                    >
                        <p
                            class="text-[40px] font-semibold leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
                        >
                            {{ card.value }}{{ card.suffix ?? '' }}
                        </p>
                        <p class="mt-1 text-[11px] leading-snug text-[#6e7191]">
                            {{ card.note }}
                        </p>
                    </button>
                </article>

                <!-- Active Staff has no drill destination, so it gets the same look
                     but no hover lift: motion would suggest it can be clicked. -->
                <article
                    :class="[
                        'relative flex min-h-[121px] flex-col rounded-[10px] border px-3 py-[17px] text-[#6e7191] shadow-sm',
                        activeStaffCard.cardBg,
                        activeStaffCard.cardBorder,
                    ]"
                >
                    <div
                        class="pointer-events-none absolute inset-0 overflow-hidden rounded-[10px]"
                        aria-hidden="true"
                    >
                        <MetricGlyph
                            :name="activeStaffCard.glyph"
                            :class="[
                                'absolute',
                                activeStaffCard.iconBox,
                                activeStaffCard.iconColor,
                            ]"
                        />
                    </div>
                    <p
                        class="relative text-sm leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
                    >
                        {{ activeStaffCard.label }}
                    </p>
                    <div class="relative mt-1.5">
                        <p
                            class="text-[40px] font-semibold leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
                        >
                            {{ activeStaffCard.value }}
                        </p>
                        <p class="mt-1 text-[11px] leading-snug text-[#6e7191]">
                            {{ activeStaffCard.note }}
                        </p>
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
                        ref="clustersCard"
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

    <AnalyticsDetailModal
        :show="activeCardModal === 'today'"
        title="Consultations today"
        @close="closeCardModal"
    >
        <ConsultationsTodayDetail
            :show="activeCardModal === 'today'"
            :filters="filters"
            :total="tiles.consultationsToday"
            :today-label="formatDay(window.today)"
        />
        <template #footer>
            <button
                type="button"
                class="rounded-lg border border-slate-900 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                @click="openDrill(filters, { metric: 'today' })"
            >
                View all records
            </button>
        </template>
    </AnalyticsDetailModal>

    <AnalyticsDetailModal
        :show="activeCardModal === 'cases'"
        :title="`Cases, ${window.label}`"
        @close="closeCardModal"
    >
        <CasesDetail
            :clusters="clusters"
            :cases-by-affiliation="casesByAffiliation"
            :total="tiles.cases"
            :range-label="window.label"
            @select-symptom="onCasesSelectSymptom"
            @select-unit="onCasesSelectUnit"
        />
        <template #footer>
            <button
                type="button"
                class="rounded-lg border border-slate-900 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                @click="openDrill(filters)"
            >
                View all records
            </button>
        </template>
    </AnalyticsDetailModal>

    <AnalyticsDetailModal
        :show="activeCardModal === 'outbreaks'"
        title="Active outbreaks"
        @close="closeCardModal"
    >
        <ActiveOutbreaksDetail
            :clusters="clusters"
            :range-label="window.label"
            @select="onClusterSelect"
        />
    </AnalyticsDetailModal>

    <AnalyticsDetailModal
        :show="activeCardModal === 'attack'"
        title="Attack rate alert"
        @close="closeCardModal"
    >
        <AttackRateAlertDetail
            :cases-by-affiliation="casesByAffiliation"
            :range-label="window.label"
            :threshold-percent="attackRateThreshold"
            @select-unit="onCasesSelectUnit"
        />
    </AnalyticsDetailModal>

    <DrillThroughModal
        :show="drill !== null"
        :filters="drill?.filters ?? filters"
        :extras="drill?.extras ?? {}"
        @close="closeDrill"
    />
</template>
