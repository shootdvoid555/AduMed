<script setup lang="ts">
import AnalyticsDetailModal from '@/Components/Analytics/AnalyticsDetailModal.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import AppIcon from '@/Components/AppIcon.vue';
import {
    formatDay,
    symptomColor,
    TYPE_LABELS,
} from '@/composables/useAnalyticsFilters';
import { computed, ref } from 'vue';

export type Cluster = {
    status: 'Outbreak' | 'Below threshold';
    symptom: string;
    symptom_key: number;
    unit_key: number;
    college_id: number | null;
    department_id: number | null;
    unit_name: string;
    patient_type: 'student' | 'employee';
    cases: number;
    threshold: number;
    attack_rate: number | null;
    first_detected: string;
};

const props = defineProps<{
    clusters: Cluster[];
    rangeText: string;
    sourceText: string;
    emptyText: string;
    sortBy: 'status' | 'attack_rate';
}>();

const emit = defineEmits<{ select: [cluster: Cluster] }>();

const PREVIEW_SIZE = 5;
const showModal = ref(false);
const search = ref('');
const modalSortBy = ref<'status' | 'attack_rate'>('status');

const sorted = computed(() => {
    if (props.sortBy === 'attack_rate') {
        return [...props.clusters].sort(
            (a, b) =>
                (b.attack_rate ?? -1) - (a.attack_rate ?? -1) ||
                b.cases - a.cases,
        );
    }
    return props.clusters; // already outbreaks first, then attack rate, from the server
});

// The card itself only ever shows a short, fixed-size preview now; the full
// list lives in the modal. Priority: Outbreak first, then highest cases.
const preview = computed(() => {
    const outbreaks = sorted.value.filter((c) => c.status === 'Outbreak');
    const rest = sorted.value
        .filter((c) => c.status !== 'Outbreak')
        .sort((a, b) => b.cases - a.cases);

    return [...outbreaks, ...rest].slice(0, PREVIEW_SIZE);
});

const modalSorted = computed(() => {
    if (modalSortBy.value === 'attack_rate') {
        return [...props.clusters].sort(
            (a, b) =>
                (b.attack_rate ?? -1) - (a.attack_rate ?? -1) ||
                b.cases - a.cases,
        );
    }
    return [...props.clusters].sort(
        (a, b) =>
            (a.status === 'Outbreak' ? 0 : 1) -
                (b.status === 'Outbreak' ? 0 : 1) || b.cases - a.cases,
    );
});

const searched = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return modalSorted.value;
    return modalSorted.value.filter(
        (c) =>
            c.symptom.toLowerCase().includes(q) ||
            c.unit_name.toLowerCase().includes(q),
    );
});

const select = (cluster: Cluster) => {
    showModal.value = false;
    emit('select', cluster);
};
</script>

<template>
    <article
        id="symptom-clusters"
        tabindex="-1"
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm focus:outline-none sm:p-5"
        aria-labelledby="clusters-title"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-1.5">
                    <h2
                        id="clusters-title"
                        class="text-base font-semibold text-slate-900"
                    >
                        Symptom clusters
                    </h2>
                    <WidgetInfo
                        label="About symptom clusters"
                        :source="sourceText"
                    >
                        Each row is one symptom in one college or office. Status
                        is Outbreak when, on any day in the range, there were at
                        least 3 cases and at least the mean plus 3 standard
                        deviations of the previous seven days. Cases are the
                        total in the range. Threshold is the value the day was
                        compared with. Attack rate is cases divided by the unit
                        population, times 100.
                    </WidgetInfo>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Clusters detected from completed consultations,
                    {{ rangeText }}
                </p>
            </div>
            <button
                v-if="clusters.length > 0"
                type="button"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                @click="showModal = true"
            >
                View all clusters ({{ clusters.length }})
            </button>
        </div>

        <div
            v-if="clusters.length === 0"
            class="mt-4 flex min-h-[10rem] flex-col items-center justify-center gap-2 px-4 text-center"
        >
            <AppIcon name="activity" class="h-8 w-8 text-slate-300" />
            <p class="text-sm font-medium text-slate-500">{{ emptyText }}</p>
        </div>

        <div v-else class="relative mt-4 overflow-x-auto">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <caption class="sr-only">
                    Symptom clusters by college or office. Select a row to see
                    the records.
                </caption>
                <thead>
                    <tr
                        class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"
                    >
                        <th scope="col" class="py-2 pr-3">Status</th>
                        <th scope="col" class="py-2 pr-3">Symptom</th>
                        <th scope="col" class="py-2 pr-3">College or office</th>
                        <th scope="col" class="py-2 pr-3 text-right">Cases</th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Threshold
                        </th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Attack rate
                        </th>
                        <th scope="col" class="py-2 pr-3">First detected</th>
                        <th scope="col" class="w-8 py-2">
                            <span class="sr-only">Open records</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="cluster in preview"
                        :key="`${cluster.symptom}-${cluster.unit_key}`"
                        class="cursor-pointer border-b border-slate-100 last:border-0 focus-within:bg-slate-50 hover:bg-slate-50"
                        @click="select(cluster)"
                    >
                        <td class="py-2.5 pr-3">
                            <span
                                class="inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="
                                    cluster.status === 'Outbreak'
                                        ? 'bg-red-100 text-red-700'
                                        : 'bg-slate-100 text-slate-600'
                                "
                            >
                                {{ cluster.status }}
                            </span>
                        </td>
                        <td class="py-2.5 pr-3 font-medium text-slate-800">
                            <span
                                class="mr-1.5 inline-block h-2.5 w-2.5 rounded-full align-middle"
                                :style="{
                                    backgroundColor: symptomColor(
                                        cluster.symptom_key,
                                    ),
                                }"
                                aria-hidden="true"
                            />
                            {{ cluster.symptom }}
                        </td>
                        <td class="py-2.5 pr-3 text-slate-700">
                            {{ cluster.unit_name }}
                            <span class="ml-1 text-xs text-slate-400"
                                >({{ TYPE_LABELS[cluster.patient_type] }})</span
                            >
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{ cluster.cases }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-600"
                        >
                            {{ cluster.threshold }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{
                                cluster.attack_rate === null
                                    ? 'n/a'
                                    : `${cluster.attack_rate}%`
                            }}
                        </td>
                        <td class="py-2.5 pr-3 text-slate-600">
                            {{ formatDay(cluster.first_detected) }}
                        </td>
                        <td class="py-2.5 text-right">
                            <button
                                type="button"
                                class="rounded p-1 text-slate-400 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :aria-label="`Show records for ${cluster.symptom} in ${cluster.unit_name}`"
                                @click.stop="select(cluster)"
                            >
                                <AppIcon name="chevron-right" class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="clusters.length > preview.length"
                class="mt-2 text-xs text-slate-500"
            >
                Showing the top {{ preview.length }} of {{ clusters.length }}
                clusters. View all clusters to see the rest.
            </p>
        </div>
    </article>

    <AnalyticsDetailModal
        :show="showModal"
        title="Symptom clusters"
        :subtitle="`${searched.length} of ${clusters.length} clusters, ${rangeText}`"
        max-width="4xl"
        @close="showModal = false"
    >
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <label class="flex-1">
                <span class="sr-only">Search clusters</span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search by symptom or college/office"
                    class="w-full rounded-lg border border-slate-200 px-3 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                />
            </label>
            <div
                class="flex items-center gap-1.5"
                role="group"
                aria-label="Sort clusters"
            >
                <button
                    type="button"
                    :class="[
                        'rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                        modalSortBy === 'status'
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                    ]"
                    :aria-pressed="modalSortBy === 'status'"
                    @click="modalSortBy = 'status'"
                >
                    Status
                </button>
                <button
                    type="button"
                    :class="[
                        'rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                        modalSortBy === 'attack_rate'
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                    ]"
                    :aria-pressed="modalSortBy === 'attack_rate'"
                    @click="modalSortBy = 'attack_rate'"
                >
                    Attack rate
                </button>
            </div>
        </div>

        <div
            v-if="searched.length === 0"
            class="flex min-h-[8rem] items-center justify-center text-sm text-slate-500"
        >
            No clusters match "{{ search }}".
        </div>

        <div v-else class="relative overflow-x-auto">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <caption class="sr-only">
                    All symptom clusters by college or office. Select a row to
                    see the records.
                </caption>
                <thead>
                    <tr
                        class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"
                    >
                        <th scope="col" class="py-2 pr-3">Status</th>
                        <th scope="col" class="py-2 pr-3">Symptom</th>
                        <th scope="col" class="py-2 pr-3">College or office</th>
                        <th scope="col" class="py-2 pr-3 text-right">Cases</th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Threshold
                        </th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Attack rate
                        </th>
                        <th scope="col" class="py-2 pr-3">First detected</th>
                        <th scope="col" class="w-8 py-2">
                            <span class="sr-only">Open records</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="cluster in searched"
                        :key="`${cluster.symptom}-${cluster.unit_key}`"
                        class="cursor-pointer border-b border-slate-100 last:border-0 focus-within:bg-slate-50 hover:bg-slate-50"
                        @click="select(cluster)"
                    >
                        <td class="py-2.5 pr-3">
                            <span
                                class="inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="
                                    cluster.status === 'Outbreak'
                                        ? 'bg-red-100 text-red-700'
                                        : 'bg-slate-100 text-slate-600'
                                "
                            >
                                {{ cluster.status }}
                            </span>
                        </td>
                        <td class="py-2.5 pr-3 font-medium text-slate-800">
                            <span
                                class="mr-1.5 inline-block h-2.5 w-2.5 rounded-full align-middle"
                                :style="{
                                    backgroundColor: symptomColor(
                                        cluster.symptom_key,
                                    ),
                                }"
                                aria-hidden="true"
                            />
                            {{ cluster.symptom }}
                        </td>
                        <td class="py-2.5 pr-3 text-slate-700">
                            {{ cluster.unit_name }}
                            <span class="ml-1 text-xs text-slate-400"
                                >({{ TYPE_LABELS[cluster.patient_type] }})</span
                            >
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{ cluster.cases }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-600"
                        >
                            {{ cluster.threshold }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{
                                cluster.attack_rate === null
                                    ? 'n/a'
                                    : `${cluster.attack_rate}%`
                            }}
                        </td>
                        <td class="py-2.5 pr-3 text-slate-600">
                            {{ formatDay(cluster.first_detected) }}
                        </td>
                        <td class="py-2.5 text-right">
                            <button
                                type="button"
                                class="rounded p-1 text-slate-400 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :aria-label="`Show records for ${cluster.symptom} in ${cluster.unit_name}`"
                                @click.stop="select(cluster)"
                            >
                                <AppIcon name="chevron-right" class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AnalyticsDetailModal>
</template>
