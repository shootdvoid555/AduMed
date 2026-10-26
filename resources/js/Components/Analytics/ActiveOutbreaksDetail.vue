<script setup lang="ts">
import type { Cluster } from '@/Components/Analytics/SymptomClustersCard.vue';
import { formatDay, TYPE_LABELS } from '@/composables/useAnalyticsFilters';
import { computed } from 'vue';

// Content for the Active Outbreaks metric card's detail modal. Status is
// still only Outbreak / Below threshold at this point (the Warning /
// Dismissed review workflow is a later batch), so this simply lists the
// clusters already at Outbreak status.

const props = defineProps<{ clusters: Cluster[]; rangeLabel: string }>();
const emit = defineEmits<{ select: [cluster: Cluster] }>();

const outbreaks = computed(() =>
    props.clusters
        .filter((c) => c.status === 'Outbreak')
        .sort((a, b) => b.cases - a.cases),
);
</script>

<template>
    <div>
        <p class="text-xs text-slate-500">
            {{ outbreaks.length }} at outbreak level, {{ rangeLabel }}
        </p>

        <ul v-if="outbreaks.length" class="mt-2 divide-y divide-slate-100">
            <li
                v-for="cluster in outbreaks"
                :key="`${cluster.symptom}-${cluster.unit_key}`"
            >
                <button
                    type="button"
                    class="flex w-full items-center justify-between gap-3 py-2.5 text-left text-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    @click="emit('select', cluster)"
                >
                    <span>
                        <span class="font-medium text-slate-800">{{
                            cluster.symptom
                        }}</span>
                        <span class="text-slate-500">
                            in {{ cluster.unit_name }} ({{
                                TYPE_LABELS[cluster.patient_type]
                            }})</span
                        >
                    </span>
                    <span class="shrink-0 text-right">
                        <span
                            class="block font-semibold tabular-nums text-slate-900"
                            >{{ cluster.cases }} cases</span
                        >
                        <span class="block text-xs text-slate-500"
                            >since {{ formatDay(cluster.first_detected) }}</span
                        >
                    </span>
                </button>
            </li>
        </ul>
        <p v-else class="mt-4 py-6 text-center text-sm text-slate-500">
            No clusters at outbreak level.
        </p>
    </div>
</template>
