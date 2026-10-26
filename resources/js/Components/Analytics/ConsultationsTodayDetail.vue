<script setup lang="ts">
import {
    SOURCE_LABELS,
    toSearchParams,
    withQuery,
    type AnalyticsFilterState,
} from '@/composables/useAnalyticsFilters';
import { ref, watch } from 'vue';

// Content for the Consultations Today metric card's detail modal. Unlike the
// other three cards, this breakdown (by source, by unit) isn't part of the
// dashboard's normal payload, so it's fetched on demand the first time this
// modal opens rather than on every dashboard load.

const props = defineProps<{
    show: boolean;
    filters: AnalyticsFilterState;
    total: number;
    todayLabel: string;
}>();

type Breakdown = {
    bySource: { source: string; count: number }[];
    byUnit: { unit_name: string; count: number }[];
};

const loading = ref(false);
const error = ref<string | null>(null);
const data = ref<Breakdown | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const url = withQuery(
            route('dashboard.consultations-today'),
            toSearchParams(props.filters),
        );
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(String(response.status));
        data.value = (await response.json()) as Breakdown;
    } catch {
        error.value = 'Could not load this breakdown. Try again.';
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.show,
    (open) => {
        if (open) load();
    },
);
</script>

<template>
    <div>
        <p class="text-xs text-slate-500">
            {{ total }} completed consultations, {{ todayLabel }}
        </p>

        <div v-if="loading" class="py-6 text-center text-sm text-slate-500">
            Loading…
        </div>
        <div v-else-if="error" class="py-6 text-center text-sm text-red-600">
            {{ error }}
            <button
                type="button"
                class="ml-2 font-semibold underline"
                @click="load"
            >
                Try again
            </button>
        </div>
        <div v-else-if="data" class="mt-3 space-y-5">
            <section>
                <h3 class="text-sm font-semibold text-slate-700">By source</h3>
                <ul class="mt-2 divide-y divide-slate-100">
                    <li
                        v-for="row in data.bySource"
                        :key="row.source"
                        class="flex items-center justify-between py-2 text-sm"
                    >
                        <span class="text-slate-700">{{
                            SOURCE_LABELS[row.source] ?? row.source
                        }}</span>
                        <span class="font-medium tabular-nums text-slate-900">{{
                            row.count
                        }}</span>
                    </li>
                    <li
                        v-if="data.bySource.length === 0"
                        class="py-4 text-center text-sm text-slate-500"
                    >
                        No completed consultations today.
                    </li>
                </ul>
            </section>
            <section>
                <h3 class="text-sm font-semibold text-slate-700">
                    By college or office
                </h3>
                <ul class="mt-2 divide-y divide-slate-100">
                    <li
                        v-for="row in data.byUnit"
                        :key="row.unit_name"
                        class="flex items-center justify-between py-2 text-sm"
                    >
                        <span class="text-slate-700">{{ row.unit_name }}</span>
                        <span class="font-medium tabular-nums text-slate-900">{{
                            row.count
                        }}</span>
                    </li>
                    <li
                        v-if="data.byUnit.length === 0"
                        class="py-4 text-center text-sm text-slate-500"
                    >
                        No completed consultations today.
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
