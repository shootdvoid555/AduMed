<script setup lang="ts">
import type { Cluster } from '@/Components/Analytics/SymptomClustersCard.vue';
import type { AffiliationCase } from '@/Components/CasesByAffiliationCard.vue';
import { computed } from 'vue';

// Content for the Cases metric card's detail modal: both breakdowns are
// derived entirely from data the dashboard already fetched (clusters for
// cases-by-symptom, casesByAffiliation for cases-by-unit), so opening this
// never needs a new request.

const props = defineProps<{
    clusters: Cluster[];
    casesByAffiliation: AffiliationCase[];
    total: number;
    rangeLabel: string;
}>();

const emit = defineEmits<{
    'select-symptom': [name: string];
    'select-unit': [item: AffiliationCase];
}>();

const bySymptom = computed(() => {
    const totals = new Map<string, number>();
    for (const c of props.clusters) {
        totals.set(c.symptom, (totals.get(c.symptom) ?? 0) + c.cases);
    }

    return [...totals.entries()]
        .map(([symptom, cases]) => ({ symptom, cases }))
        .sort((a, b) => b.cases - a.cases);
});

const byUnit = computed(() =>
    [...props.casesByAffiliation].sort((a, b) => b.cases - a.cases),
);
</script>

<template>
    <div class="space-y-5">
        <p class="text-xs text-slate-500">
            {{ total }} cases, {{ rangeLabel }}
        </p>

        <section>
            <h3 class="text-sm font-semibold text-slate-700">By symptom</h3>
            <ul class="mt-2 divide-y divide-slate-100">
                <li v-for="row in bySymptom" :key="row.symptom">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between py-2 text-left text-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        @click="emit('select-symptom', row.symptom)"
                    >
                        <span class="text-slate-700">{{ row.symptom }}</span>
                        <span class="font-medium tabular-nums text-slate-900">{{
                            row.cases
                        }}</span>
                    </button>
                </li>
                <li
                    v-if="bySymptom.length === 0"
                    class="py-4 text-center text-sm text-slate-500"
                >
                    No cases in this range.
                </li>
            </ul>
        </section>

        <section>
            <h3 class="text-sm font-semibold text-slate-700">
                By college or office
            </h3>
            <ul class="mt-2 divide-y divide-slate-100">
                <li v-for="row in byUnit" :key="row.unit_key">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between py-2 text-left text-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        @click="emit('select-unit', row)"
                    >
                        <span class="text-slate-700">{{ row.unit_name }}</span>
                        <span class="font-medium tabular-nums text-slate-900">{{
                            row.cases
                        }}</span>
                    </button>
                </li>
                <li
                    v-if="byUnit.length === 0"
                    class="py-4 text-center text-sm text-slate-500"
                >
                    No cases in this range.
                </li>
            </ul>
        </section>
    </div>
</template>
