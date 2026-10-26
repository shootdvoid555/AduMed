<script setup lang="ts">
import type { AffiliationCase } from '@/Components/CasesByAffiliationCard.vue';
import { computed } from 'vue';

// Content for the Attack Rate Alert metric card's detail modal: every unit
// with at least one case, ranked by attack rate where one is meaningful.
// Units still on the live registered-accounts count (no masterlist import
// yet) show "No masterlist" instead of a rate: an understated denominator
// would otherwise look like a real spike, so the tile's own ranking (Phase
// 5) excludes them entirely, and this modal is explicit about why.

const props = defineProps<{
    casesByAffiliation: AffiliationCase[];
    rangeLabel: string;
    thresholdPercent: number;
}>();

const emit = defineEmits<{ 'select-unit': [item: AffiliationCase] }>();

const SMALL_UNIT_POPULATION = 5;
const MIN_CASES_FOR_RATE = 3;

const rankable = (u: AffiliationCase) =>
    u.attack_rate !== null &&
    u.has_masterlist_population &&
    u.cases >= MIN_CASES_FOR_RATE;

const ranked = computed(() =>
    [...props.casesByAffiliation]
        .filter((u) => u.cases > 0)
        .sort((a, b) => {
            const aRanked = rankable(a);
            const bRanked = rankable(b);
            if (aRanked !== bRanked) return aRanked ? -1 : 1;

            return aRanked
                ? (b.attack_rate ?? 0) - (a.attack_rate ?? 0)
                : b.cases - a.cases;
        }),
);
</script>

<template>
    <div>
        <p class="text-xs text-slate-500">
            Alert at {{ thresholdPercent }}%, {{ rangeLabel }}. Units without an
            imported masterlist population show "No masterlist" instead of a
            rate.
        </p>

        <div class="mt-2 overflow-x-auto">
            <table class="w-full min-w-[32rem] text-left text-sm">
                <thead>
                    <tr
                        class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"
                    >
                        <th scope="col" class="py-2 pr-3">College or office</th>
                        <th scope="col" class="py-2 pr-3 text-right">Cases</th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Population
                        </th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Attack rate
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="unit in ranked"
                        :key="unit.unit_key"
                        class="cursor-pointer border-b border-slate-100 last:border-0 hover:bg-slate-50"
                        @click="emit('select-unit', unit)"
                    >
                        <td class="py-2.5 pr-3 text-slate-800">
                            {{ unit.unit_name }}
                            <span
                                v-if="unit.population < SMALL_UNIT_POPULATION"
                                class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700"
                            >
                                Small unit
                            </span>
                            <span
                                v-if="
                                    unit.population > 0 &&
                                    unit.cases > unit.population
                                "
                                class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700"
                                title="Cases exceed the recorded population: this unit's masterlist headcount may be outdated."
                            >
                                Population may be outdated
                            </span>
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{ unit.cases }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-600"
                        >
                            {{ unit.population }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right font-semibold tabular-nums"
                            :class="
                                rankable(unit) &&
                                (unit.attack_rate ?? 0) >= thresholdPercent
                                    ? 'text-red-700'
                                    : 'text-slate-800'
                            "
                        >
                            <template v-if="rankable(unit)">
                                {{ unit.attack_rate }}%
                            </template>
                            <span v-else class="font-normal text-slate-400">
                                {{
                                    !unit.has_masterlist_population
                                        ? 'No masterlist'
                                        : unit.cases < MIN_CASES_FOR_RATE
                                          ? 'Too few cases'
                                          : 'n/a'
                                }}
                            </span>
                        </td>
                    </tr>
                    <tr v-if="ranked.length === 0">
                        <td
                            colspan="4"
                            class="py-6 text-center text-sm text-slate-500"
                        >
                            No college or office has cases in this range.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
