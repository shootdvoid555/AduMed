<script setup lang="ts">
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

const BELOW_THRESHOLD_PREVIEW = 5;
const showAll = ref(false);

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

const visible = computed(() => {
    if (showAll.value) return sorted.value;
    // Outbreak rows always show, plus the top rows below threshold.
    let below = 0;
    return sorted.value.filter(
        (c) => c.status === 'Outbreak' || ++below <= BELOW_THRESHOLD_PREVIEW,
    );
});

const hiddenCount = computed(
    () => props.clusters.length - visible.value.length,
);
const canToggle = computed(() => showAll.value || hiddenCount.value > 0);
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
                v-if="canToggle"
                type="button"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                :aria-pressed="showAll"
                @click="showAll = !showAll"
            >
                {{ showAll ? 'Show fewer clusters' : 'Show all clusters' }}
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
                        v-for="cluster in visible"
                        :key="`${cluster.symptom}-${cluster.unit_key}`"
                        class="cursor-pointer border-b border-slate-100 last:border-0 focus-within:bg-slate-50 hover:bg-slate-50"
                        @click="emit('select', cluster)"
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
                                @click.stop="emit('select', cluster)"
                            >
                                <AppIcon name="chevron-right" class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </article>
</template>
