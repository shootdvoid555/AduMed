<script setup lang="ts">
import FilterChips, {
    type ExtraChip,
} from '@/Components/Analytics/FilterChips.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import ExportMenu from '@/Components/Reports/ExportMenu.vue';
import AppIcon from '@/Components/AppIcon.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import Pagination, { type PaginatorLink } from '@/Components/Pagination.vue';
import {
    describeFilters,
    emptyMessage,
    formatDateTime,
    formatDay,
    normalizeSymptom,
    OTHER_COLOR,
    SOURCE_LABELS,
    sourceLine,
    symptomColor,
    toSearchParams,
    TYPE_LABELS,
    withQuery,
    type AnalyticsFilterState,
    type FilterOptions,
    type Provenance,
} from '@/composables/useAnalyticsFilters';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type Row = {
    consultation_id: number;
    consulted_at: string;
    patient_id: string;
    patient_id_full?: string | null;
    patient_type: 'student' | 'employee';
    unit: string;
    symptoms: string[];
    branch: string | null;
    source: 'online' | 'walk_in';
    staff: string | null;
    is_follow_up: boolean;
};

type Paginated = {
    data: Row[];
    links: PaginatorLink[];
    from: number | null;
    to: number | null;
    total: number;
    last_page: number;
};

const props = defineProps<{
    title: string;
    rows: Paginated;
    filters: AnalyticsFilterState;
    drill: { metric: 'cases' | 'today'; day: string | null };
    rangeLabel: string;
    window: { start: string; end: string };
    options: FilterOptions;
    sort: string;
    dir: 'asc' | 'desc';
    revealed: boolean;
    canReveal: boolean;
    canOpenRecord: boolean;
    provenance: Provenance;
    approvers: { list: { id: number; name: string; role_label: string }[]; default_id: number | null };
}>();

const drillExtras = (extra: Record<string, string | undefined> = {}) => ({
    metric: props.drill.metric === 'today' ? 'today' : undefined,
    day: props.drill.day ?? undefined,
    ...extra,
});

const url = (
    filters: AnalyticsFilterState,
    extra: Record<string, string | undefined> = {},
) =>
    withQuery(
        route('dashboard.drill-through.index'),
        toSearchParams(filters, drillExtras(extra)),
    );

const go = (
    filters: AnalyticsFilterState,
    extra: Record<string, string | undefined> = {},
) =>
    router.visit(url(filters, { sort: props.sort, dir: props.dir, ...extra }), {
        preserveScroll: true,
    });

// Back to the dashboard with the same filters and date window.
const dashboardHref = computed(() =>
    withQuery(route('dashboard'), toSearchParams(props.filters)),
);

const exportParams = computed(() =>
    toSearchParams(
        props.filters,
        drillExtras({
            sort: props.sort,
            dir: props.dir,
            reveal: props.revealed ? '1' : undefined,
        }),
    ),
);

// The export URL already carries its own query string (the drill-through
// filters), so ExportMenu appends its page-setup params with "&" rather than
// assuming a bare base URL.
const exportUrl = (format: 'pdf' | 'xlsx') =>
    withQuery(route('dashboard.drill-through.export'), new URLSearchParams({ format }));

const toggleReveal = () =>
    go(props.filters, { reveal: props.revealed ? undefined : '1' });

const extraChips = computed<ExtraChip[]>(() => {
    const chips: ExtraChip[] = [];
    if (props.drill.metric === 'today') {
        chips.push({ key: 'today', label: 'Today, all consultations' });
    } else if (props.drill.day) {
        chips.push({
            key: 'day',
            label: formatDay(props.drill.day),
            remove: () =>
                router.visit(
                    withQuery(
                        route('dashboard.drill-through.index'),
                        toSearchParams(props.filters, {
                            sort: props.sort,
                            dir: props.dir,
                        }),
                    ),
                ),
        });
    } else {
        chips.push({
            key: 'range',
            label:
                props.rangeLabel.charAt(0).toUpperCase() +
                props.rangeLabel.slice(1),
        });
    }
    return chips;
});

const columns = [
    { key: 'consulted_at', label: 'Date and time', sortable: true },
    { key: 'consultation_id', label: 'Consultation ID', sortable: true },
    { key: 'patient', label: 'Patient ID', sortable: false },
    { key: 'patient_type', label: 'Patient type', sortable: true },
    { key: 'unit', label: 'College or office', sortable: true },
    { key: 'symptoms', label: 'Symptoms', sortable: false },
    { key: 'branch', label: 'Branch', sortable: true },
    { key: 'source', label: 'Source', sortable: true },
    { key: 'staff', label: 'Attending staff', sortable: true },
] as const;

const sortBy = (key: string) => {
    const dir = props.sort === key && props.dir === 'desc' ? 'asc' : 'desc';
    router.visit(
        url(props.filters, {
            sort: key,
            dir,
            reveal: props.revealed ? '1' : undefined,
        }),
        { preserveScroll: true },
    );
};

const ariaSort = (key: string) =>
    props.sort === key
        ? props.dir === 'asc'
            ? 'ascending'
            : 'descending'
        : 'none';

const branchNames = computed(() =>
    (props.filters.branch ?? []).map(
        (k) =>
            props.options.branches.find((b) => b.key === k)?.name ??
            `Branch ${k}`,
    ),
);

const sourceText = computed(() => {
    const day = props.drill.day;
    return sourceLine({
        branchNames: branchNames.value,
        start: day ?? props.window.start,
        end: day ?? props.window.end,
        updatedAt: props.provenance.updated_at,
        today: props.drill.metric === 'today',
        filterText: describeFilters(
            props.drill.metric === 'today'
                ? { ...props.filters, symptom: [] }
                : props.filters,
            props.options,
        ),
    });
});

// The same symptom has the same colour here as on the chart (colour comes from its key).
const symptomKeys = computed(
    () =>
        new Map(
            props.options.symptoms.map((s) => [
                normalizeSymptom(s.name),
                s.key,
            ]),
        ),
);
const colorFor = (name: string): string => {
    const key = symptomKeys.value.get(normalizeSymptom(name));
    return key === undefined ? OTHER_COLOR : symptomColor(key);
};

const patientIdText = (row: Row) =>
    props.revealed && row.patient_id_full
        ? row.patient_id_full
        : row.patient_id;
</script>

<template>
    <Head :title="title" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            Outbreak Analytics
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-4">
            <nav
                aria-label="Breadcrumb"
                class="flex items-center gap-1.5 text-sm text-slate-500"
            >
                <Link
                    :href="dashboardHref"
                    class="flex items-center gap-1 font-medium text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                >
                    <AppIcon name="arrow-left" class="h-4 w-4" /> Outbreak
                    Analytics
                </Link>
                <AppIcon name="chevron-right" class="h-3.5 w-3.5" />
                <span aria-current="page" class="font-medium text-slate-700">{{
                    title
                }}</span>
            </nav>

            <article
                class="rounded-lg border border-slate-200 bg-white shadow-sm"
            >
                <div
                    class="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5"
                >
                    <div>
                        <div class="flex items-center gap-1.5">
                            <h2 class="text-base font-semibold text-slate-900">
                                {{ title }}
                            </h2>
                            <WidgetInfo
                                label="About this list"
                                :source="sourceText"
                            >
                                Each row is one completed consultation behind
                                the number you selected, using the same filters.
                                Patient IDs are masked for most roles: first
                                four and last two characters. Only the Director
                                and super admin can show full IDs, and every
                                reveal and export is logged.
                            </WidgetInfo>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ rows.total }} record{{
                                rows.total === 1 ? '' : 's'
                            }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="canReveal"
                            type="button"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                            :aria-pressed="revealed"
                            @click="toggleReveal"
                        >
                            {{ revealed ? 'Hide full IDs' : 'Show full IDs' }}
                        </button>
                        <ExportMenu
                            :url="exportUrl"
                            :params="exportParams"
                            :approvers="approvers"
                            default-orientation="landscape"
                        />
                    </div>
                </div>

                <div class="px-4 pb-3 sm:px-5">
                    <FilterChips
                        :filters="filters"
                        :options="options"
                        :extra="extraChips"
                        @change="go($event)"
                    />
                    <p
                        v-if="revealed"
                        class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800"
                        role="status"
                    >
                        Full patient IDs are visible. Viewing and exporting them
                        is logged.
                    </p>
                </div>

                <div
                    v-if="rows.total === 0"
                    class="px-4 pb-6 pt-2 text-center sm:px-5"
                >
                    <p class="py-6 text-sm text-slate-500">
                        {{
                            emptyMessage(
                                provenance.last_consultation_at,
                                'No records match these filters.',
                            )
                        }}
                    </p>
                </div>

                <div v-else class="relative overflow-x-auto">
                    <table class="w-full min-w-[60rem] text-left text-sm">
                        <caption class="sr-only">
                            {{
                                title
                            }}. Patient IDs are
                            {{
                                revealed ? 'shown in full' : 'masked'
                            }}.
                        </caption>
                        <thead>
                            <tr
                                class="border-y border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"
                            >
                                <th
                                    v-for="col in columns"
                                    :key="col.key"
                                    scope="col"
                                    class="px-4 py-2"
                                    :aria-sort="
                                        col.sortable
                                            ? ariaSort(col.key)
                                            : undefined
                                    "
                                >
                                    <button
                                        v-if="col.sortable"
                                        type="button"
                                        class="inline-flex items-center gap-1 uppercase tracking-wide hover:text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                        @click="sortBy(col.key)"
                                    >
                                        {{ col.label }}
                                        <span aria-hidden="true">{{
                                            sort === col.key
                                                ? dir === 'asc'
                                                    ? '▲'
                                                    : '▼'
                                                : ''
                                        }}</span>
                                    </button>
                                    <template v-else>{{ col.label }}</template>
                                </th>
                                <th
                                    v-if="canOpenRecord"
                                    scope="col"
                                    class="px-4 py-2"
                                >
                                    <span class="sr-only">Record</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in rows.data"
                                :key="row.consultation_id"
                                class="border-b border-slate-100 last:border-0 hover:bg-slate-50"
                            >
                                <td
                                    class="whitespace-nowrap px-4 py-2.5 text-slate-700"
                                >
                                    {{ formatDateTime(row.consulted_at) }}
                                </td>
                                <td
                                    class="px-4 py-2.5 tabular-nums text-slate-700"
                                >
                                    {{ row.consultation_id }}
                                </td>
                                <td
                                    class="px-4 py-2.5 font-mono text-slate-800"
                                >
                                    {{ patientIdText(row) }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    {{ TYPE_LABELS[row.patient_type] }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    {{ row.unit }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    <template v-if="row.symptoms.length">
                                        <span
                                            v-for="(name, i) in row.symptoms"
                                            :key="name"
                                            class="whitespace-nowrap"
                                        >
                                            <span
                                                class="mr-1 inline-block h-2 w-2 rounded-full align-middle"
                                                :style="{
                                                    backgroundColor:
                                                        colorFor(name),
                                                }"
                                                aria-hidden="true"
                                            />{{ name
                                            }}<template
                                                v-if="
                                                    i < row.symptoms.length - 1
                                                "
                                                >,
                                            </template>
                                        </span>
                                    </template>
                                    <template v-else>None recorded</template>
                                    <span
                                        v-if="row.is_follow_up"
                                        class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500"
                                        >Follow-up</span
                                    >
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    {{ row.branch ?? 'Not recorded' }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    {{ SOURCE_LABELS[row.source] }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    {{ row.staff ?? 'Not recorded' }}
                                </td>
                                <td
                                    v-if="canOpenRecord"
                                    class="px-4 py-2.5 text-right"
                                >
                                    <Link
                                        :href="
                                            route(
                                                'dashboard.drill-through.record',
                                                {
                                                    consultation:
                                                        row.consultation_id,
                                                },
                                            )
                                        "
                                        class="text-xs font-semibold text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                        :aria-label="`Open record for consultation ${row.consultation_id}`"
                                    >
                                        Open record
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    :from="rows.from"
                    :to="rows.to"
                    :total="rows.total"
                    :last-page="rows.last_page"
                    :links="rows.links"
                />
            </article>
        </div>
    </div>
</template>
