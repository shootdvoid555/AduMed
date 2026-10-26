<script setup lang="ts">
import type { Cluster } from '@/Components/Analytics/SymptomClustersCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { computed } from 'vue';

// The top-of-dashboard summary: quiet when nothing needs attention, an amber
// banner when rules have tripped and are waiting on a staff decision, and a
// red line for whatever is already confirmed. A Warning is never shown with
// "Outbreak" wording: that language is reserved for a staff decision.

const props = defineProps<{ clusters: Cluster[] }>();
const emit = defineEmits<{ review: [] }>();

const CHIP_LIMIT = 3;

const warnings = computed(() =>
    [...props.clusters]
        .filter((c) => c.status === 'Warning')
        .sort((a, b) => b.cases - a.cases),
);
const outbreaks = computed(() =>
    [...props.clusters]
        .filter((c) => c.status === 'Outbreak')
        .sort((a, b) => b.cases - a.cases),
);

const isQuiet = computed(
    () => warnings.value.length === 0 && outbreaks.value.length === 0,
);
</script>

<template>
    <div class="flex flex-col gap-2">
        <p
            v-if="isQuiet"
            class="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800"
        >
            <StatusBadge tone="success">Normal</StatusBadge>
            No units need attention
        </p>

        <div
            v-if="outbreaks.length > 0"
            class="flex flex-wrap items-center gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2"
        >
            <StatusBadge tone="danger">Outbreak</StatusBadge>
            <p class="text-sm font-semibold text-red-800">
                {{ outbreaks.length }} confirmed
                {{ outbreaks.length === 1 ? 'outbreak' : 'outbreaks' }}
            </p>
            <span
                v-for="c in outbreaks.slice(0, CHIP_LIMIT)"
                :key="`${c.symptom}-${c.unit_key}`"
                class="rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-red-700"
            >
                {{ c.unit_name }}: {{ c.symptom }} ({{ c.cases }})
            </span>
            <button
                type="button"
                class="ml-auto rounded-lg border border-red-300 bg-white px-3 py-1 text-xs font-semibold text-red-700 hover:bg-red-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                @click="emit('review')"
            >
                Review
            </button>
        </div>

        <div
            v-if="warnings.length > 0"
            class="flex flex-wrap items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2"
        >
            <StatusBadge tone="warning">Warning</StatusBadge>
            <p class="text-sm font-semibold text-amber-800">
                {{ warnings.length }}
                {{ warnings.length === 1 ? 'unit needs' : 'units need' }} review
            </p>
            <span
                v-for="c in warnings.slice(0, CHIP_LIMIT)"
                :key="`${c.symptom}-${c.unit_key}`"
                class="rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-amber-800"
            >
                {{ c.unit_name }}: {{ c.symptom }} ({{ c.cases }})
            </span>
            <button
                type="button"
                class="ml-auto rounded-lg border border-amber-300 bg-white px-3 py-1 text-xs font-semibold text-amber-800 hover:bg-amber-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                @click="emit('review')"
            >
                Review
            </button>
        </div>
    </div>
</template>
