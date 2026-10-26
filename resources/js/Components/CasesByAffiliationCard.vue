<script setup lang="ts">
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { TYPE_LABELS } from '@/composables/useAnalyticsFilters';
import { computed } from 'vue';

export type AffiliationCase = {
    unit_key: number;
    college_id: number | null;
    department_id: number | null;
    unit_name: string;
    patient_type: 'student' | 'employee';
    unit_type: string;
    cases: number;
    population: number;
    attack_rate: number | null;
    /** False while this unit is still on the live registered-accounts count rather than an imported masterlist value. */
    has_masterlist_population: boolean;
};

const props = defineProps<{
    items: AffiliationCase[];
    rangeLabel: string;
    sourceText: string;
    emptyText: string;
}>();

const emit = defineEmits<{ select: [item: AffiliationCase] }>();

const highestCount = computed(() =>
    Math.max(...props.items.map((item) => item.cases), 1),
);

const rate = (item: AffiliationCase) =>
    item.attack_rate === null ? 'n/a' : `${item.attack_rate}%`;
</script>

<template>
    <article
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
        aria-labelledby="affiliation-title"
    >
        <div>
            <div class="flex items-center gap-1.5">
                <h2
                    id="affiliation-title"
                    class="text-base font-semibold text-slate-900"
                >
                    Cases by affiliation
                </h2>
                <WidgetInfo
                    label="About cases by affiliation"
                    :source="sourceText"
                >
                    Cases are counted per college (students) or office
                    (employees). Attack rate is new cases divided by the
                    population of that unit, times 100. The population is
                    registered active accounts, not a Registrar or HR headcount.
                </WidgetInfo>
            </div>
            <p class="mt-1 text-xs text-slate-500">
                Cases by college or office, {{ rangeLabel }}. Select a bar to
                see the records.
            </p>
        </div>

        <div
            v-if="items.length === 0"
            class="mt-4 flex h-56 flex-col items-center justify-center gap-2 px-4 text-center"
        >
            <AppIcon name="users" class="h-8 w-8 text-slate-300" />
            <p class="text-sm font-medium text-slate-500">{{ emptyText }}</p>
        </div>

        <ul v-else class="mt-4 max-h-80 space-y-2 overflow-y-auto pr-1">
            <li v-for="item in items" :key="item.unit_key">
                <button
                    type="button"
                    class="group w-full rounded-md p-1.5 text-left hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    :aria-label="`${item.unit_name}, ${item.cases} cases. Show records`"
                    @click="emit('select', item)"
                >
                    <div
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <span
                            class="min-w-0 truncate font-medium text-slate-700"
                        >
                            {{ item.unit_name }}
                            <span
                                class="ml-1 text-xs font-normal text-slate-400"
                                >{{ TYPE_LABELS[item.patient_type] }}</span
                            >
                        </span>
                        <span
                            class="shrink-0 rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700"
                        >
                            {{ item.cases }} case{{
                                item.cases === 1 ? '' : 's'
                            }}
                        </span>
                    </div>
                    <div class="mt-1.5 h-3 rounded-full bg-slate-100">
                        <div
                            class="h-3 rounded-full bg-brand-600"
                            :style="{
                                width: `${Math.max((item.cases / highestCount) * 100, 5)}%`,
                            }"
                        />
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        Population {{ item.population }}, attack rate
                        {{ rate(item) }}
                    </p>
                </button>
            </li>
        </ul>
    </article>
</template>
