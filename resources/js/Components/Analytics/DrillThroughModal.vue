<script setup lang="ts">
import AnalyticsDetailModal from '@/Components/Analytics/AnalyticsDetailModal.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import {
    formatDateTime,
    normalizeSymptom,
    OTHER_COLOR,
    SOURCE_LABELS,
    symptomColor,
    toSearchParams,
    TYPE_LABELS,
    withQuery,
    type AnalyticsFilterState,
    type FilterOptions,
} from '@/composables/useAnalyticsFilters';
import { computed, ref, watch } from 'vue';

// The drill-through list as a popup on the dashboard: it fetches the same
// payload the full DrillThrough.vue page renders (same controller, same
// query layer), via Accept: application/json instead of an Inertia visit, so
// opening it never navigates away or loses the dashboard's own state. The
// full page route keeps working unchanged for direct links and bookmarks.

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

type PaginatorLink = { url: string | null; label: string; active: boolean };

type Paginated = {
    data: Row[];
    links: PaginatorLink[];
    from: number | null;
    to: number | null;
    total: number;
    last_page: number;
};

type Payload = {
    title: string;
    rows: Paginated;
    rangeLabel: string;
    sort: string;
    dir: 'asc' | 'desc';
    revealed: boolean;
    canReveal: boolean;
    canOpenRecord: boolean;
    options: FilterOptions;
};

const props = defineProps<{
    show: boolean;
    filters: AnalyticsFilterState;
    extras?: Record<string, string | undefined>;
}>();

const emit = defineEmits<{ close: [] }>();

const loading = ref(false);
const error = ref<string | null>(null);
const payload = ref<Payload | null>(null);
const sort = ref('consulted_at');
const dir = ref<'asc' | 'desc'>('desc');
const revealed = ref(false);

const buildUrl = (overrides: Record<string, string | undefined> = {}) =>
    withQuery(
        route('dashboard.drill-through.index'),
        toSearchParams(props.filters, {
            ...props.extras,
            sort: sort.value,
            dir: dir.value,
            reveal: revealed.value ? '1' : undefined,
            ...overrides,
        }),
    );

async function load(url: string): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(String(response.status));
        payload.value = (await response.json()) as Payload;
        sort.value = payload.value.sort;
        dir.value = payload.value.dir;
        revealed.value = payload.value.revealed;
    } catch {
        error.value = 'Could not load these records. Try again.';
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        // A fresh visit each time the modal opens: start from the default
        // sort and no reveal, same as navigating to the page cold.
        sort.value = 'consulted_at';
        dir.value = 'desc';
        revealed.value = false;
        payload.value = null;
        load(
            buildUrl({ sort: 'consulted_at', dir: 'desc', reveal: undefined }),
        );
    },
);

const sortBy = (key: string) => {
    dir.value = sort.value === key && dir.value === 'desc' ? 'asc' : 'desc';
    sort.value = key;
    load(buildUrl());
};

const ariaSort = (key: string) =>
    sort.value === key
        ? dir.value === 'asc'
            ? 'ascending'
            : 'descending'
        : 'none';

const toggleReveal = () => {
    revealed.value = !revealed.value;
    load(buildUrl());
};

const exportHref = computed(() =>
    withQuery(
        route('dashboard.drill-through.export'),
        toSearchParams(props.filters, {
            ...props.extras,
            sort: sort.value,
            dir: dir.value,
            reveal: revealed.value ? '1' : undefined,
        }),
    ),
);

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

const symptomKeys = computed(
    () =>
        new Map(
            (payload.value?.options.symptoms ?? []).map((s) => [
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
    payload.value?.revealed && row.patient_id_full
        ? row.patient_id_full
        : row.patient_id;

const text = (label: string): string =>
    label.replace('&laquo; ', '‹ ').replace(' &raquo;', ' ›');
</script>

<template>
    <AnalyticsDetailModal
        :show="show"
        :title="payload?.title ?? 'Records'"
        :subtitle="
            payload
                ? `${payload.rows.total} record${payload.rows.total === 1 ? '' : 's'}`
                : undefined
        "
        max-width="4xl"
        @close="emit('close')"
    >
        <div
            v-if="loading && !payload"
            class="flex min-h-[12rem] items-center justify-center text-sm text-slate-500"
        >
            Loading records…
        </div>

        <div
            v-else-if="error"
            class="flex min-h-[12rem] flex-col items-center justify-center gap-2 text-center"
        >
            <p class="text-sm text-red-600">{{ error }}</p>
            <button
                type="button"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                @click="load(buildUrl())"
            >
                Try again
            </button>
        </div>

        <template v-else-if="payload">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <WidgetInfo
                    label="About this list"
                    :source="payload.rangeLabel"
                >
                    Each row is one completed consultation behind the number you
                    selected, using the same filters. Patient IDs are masked for
                    most roles.
                </WidgetInfo>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="payload.canReveal"
                        type="button"
                        class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        :aria-pressed="revealed"
                        @click="toggleReveal"
                    >
                        {{ revealed ? 'Hide full IDs' : 'Show full IDs' }}
                    </button>
                    <a
                        :href="exportHref"
                        class="rounded-lg border border-slate-900 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    >
                        Export CSV
                    </a>
                </div>
            </div>

            <p
                v-if="revealed"
                class="mb-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800"
                role="status"
            >
                Full patient IDs are visible. Viewing and exporting them is
                logged.
            </p>

            <div
                v-if="payload.rows.total === 0"
                class="flex min-h-[8rem] items-center justify-center text-sm text-slate-500"
            >
                No records match these filters.
            </div>

            <div v-else class="relative overflow-x-auto">
                <table class="w-full min-w-[56rem] text-left text-sm">
                    <caption class="sr-only">
                        {{
                            payload.title
                        }}
                    </caption>
                    <thead>
                        <tr
                            class="border-y border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"
                        >
                            <th
                                v-for="col in columns"
                                :key="col.key"
                                scope="col"
                                class="px-3 py-2"
                                :aria-sort="
                                    col.sortable ? ariaSort(col.key) : undefined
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
                                v-if="payload.canOpenRecord"
                                scope="col"
                                class="px-3 py-2"
                            >
                                <span class="sr-only">Record</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in payload.rows.data"
                            :key="row.consultation_id"
                            class="border-b border-slate-100 last:border-0 hover:bg-slate-50"
                        >
                            <td
                                class="whitespace-nowrap px-3 py-2.5 text-slate-700"
                            >
                                {{ formatDateTime(row.consulted_at) }}
                            </td>
                            <td class="px-3 py-2.5 tabular-nums text-slate-700">
                                {{ row.consultation_id }}
                            </td>
                            <td class="px-3 py-2.5 font-mono text-slate-800">
                                {{ patientIdText(row) }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">
                                {{ TYPE_LABELS[row.patient_type] }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">
                                {{ row.unit }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">
                                <template v-if="row.symptoms.length">
                                    <span
                                        v-for="(name, i) in row.symptoms"
                                        :key="name"
                                        class="whitespace-nowrap"
                                    >
                                        <span
                                            class="mr-1 inline-block h-2 w-2 rounded-full align-middle"
                                            :style="{
                                                backgroundColor: colorFor(name),
                                            }"
                                            aria-hidden="true"
                                        />{{ name
                                        }}<template
                                            v-if="i < row.symptoms.length - 1"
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
                            <td class="px-3 py-2.5 text-slate-700">
                                {{ row.branch ?? 'Not recorded' }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">
                                {{ SOURCE_LABELS[row.source] }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">
                                {{ row.staff ?? 'Not recorded' }}
                            </td>
                            <td
                                v-if="payload.canOpenRecord"
                                class="px-3 py-2.5 text-right"
                            >
                                <!-- A new tab, not an in-modal navigation: the
                                     record is a different page entirely
                                     (Clinical Triage), and this keeps the
                                     dashboard and this modal exactly as they
                                     were when the staff member comes back. -->
                                <a
                                    :href="
                                        route(
                                            'dashboard.drill-through.record',
                                            {
                                                consultation:
                                                    row.consultation_id,
                                            },
                                        )
                                    "
                                    target="_blank"
                                    rel="noopener"
                                    class="text-xs font-semibold text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                    :aria-label="`Open record for consultation ${row.consultation_id} in a new tab`"
                                >
                                    Open record ↗
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="payload.rows.last_page > 1"
                class="mt-3 flex flex-col items-center justify-between gap-3 sm:flex-row"
            >
                <p class="text-sm text-slate-600">
                    Showing {{ payload.rows.from }}–{{ payload.rows.to }} of
                    {{ payload.rows.total }}
                </p>
                <nav
                    class="flex flex-wrap items-center gap-1"
                    aria-label="Pagination"
                >
                    <template
                        v-for="(link, index) in payload.rows.links"
                        :key="index"
                    >
                        <button
                            v-if="link.url"
                            type="button"
                            :class="[
                                'rounded-md px-3 py-1.5 text-sm',
                                !link.active &&
                                index > 0 &&
                                index < payload.rows.links.length - 1
                                    ? 'hidden sm:inline-block'
                                    : '',
                                link.active
                                    ? 'bg-brand-700 font-semibold text-white'
                                    : 'text-slate-700 hover:bg-slate-100',
                            ]"
                            :aria-current="link.active ? 'page' : undefined"
                            @click="load(link.url as string)"
                        >
                            {{ text(link.label) }}
                        </button>
                        <span
                            v-else
                            :class="[
                                'rounded-md px-3 py-1.5 text-sm text-slate-300',
                                index > 0 &&
                                index < payload.rows.links.length - 1
                                    ? 'hidden sm:inline-block'
                                    : '',
                            ]"
                            >{{ text(link.label) }}</span
                        >
                    </template>
                </nav>
            </div>
        </template>
    </AnalyticsDetailModal>
</template>
