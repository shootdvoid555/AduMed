<script setup lang="ts">
import InfoTip from '@/Components/Analytics/InfoTip.vue';
import { computed, ref, watch } from 'vue';
import { useToast } from '@/composables/useToast';

interface EligibilitySymptom {
    symptom_key: number;
    name: string;
    is_tracked: boolean;
    reviewed_at: string | null;
    status: 'unreviewed' | 'eligible' | 'excluded';
}

const { success, error } = useToast();

const query = ref('');
const showAll = ref(false);
const needsReviewOnly = ref(false);
const hasSearched = ref(false);

const results = ref<EligibilitySymptom[]>([]);
const isSearching = ref(false);
const pendingKey = ref<number | null>(null);

const visibleResults = computed(() =>
    needsReviewOnly.value ? results.value.filter((s) => s.status === 'unreviewed') : results.value,
);

const getCsrfToken = (): string =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const jsonHeaders = (): Record<string, string> => ({
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-CSRF-TOKEN': getCsrfToken(),
    'X-Requested-With': 'XMLHttpRequest',
});

const runSearch = async () => {
    const fetchAll = showAll.value || needsReviewOnly.value;

    if (!query.value.trim() && !fetchAll) {
        results.value = [];
        hasSearched.value = false;
        return;
    }

    hasSearched.value = true;
    isSearching.value = true;

    const params = new URLSearchParams();
    if (query.value.trim()) params.set('q', query.value.trim());
    if (fetchAll) params.set('all', '1');

    try {
        const response = await fetch(`${route('system.settings.outbreak-symptom-eligibility.index')}?${params.toString()}`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        results.value = response.ok ? await response.json() : [];
    } finally {
        isSearching.value = false;
    }
};

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
watch([query, showAll, needsReviewOnly], () => {
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(runSearch, 250);
});

const showAllToggle = () => {
    showAll.value = !showAll.value;
};

const statusBadgeClass = (status: EligibilitySymptom['status']): string => {
    switch (status) {
        case 'eligible': return 'bg-green-50 text-green-700';
        case 'excluded': return 'bg-slate-100 text-slate-500';
        default: return 'bg-amber-50 text-amber-700';
    }
};

const statusLabel = (status: EligibilitySymptom['status']): string => {
    switch (status) {
        case 'eligible': return 'Eligible';
        case 'excluded': return 'Excluded';
        default: return 'Unreviewed';
    }
};

const setEligibility = async (symptom: EligibilitySymptom, isTracked: boolean) => {
    pendingKey.value = symptom.symptom_key;

    try {
        const response = await fetch(
            route('system.settings.outbreak-symptom-eligibility.update', symptom.symptom_key),
            {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: jsonHeaders(),
                body: JSON.stringify({ is_tracked: isTracked }),
            },
        );

        const data = await response.json().catch(() => null);

        if (!response.ok) {
            const fieldErrors = data?.errors as Record<string, string[]> | undefined;
            const specific = fieldErrors ? Object.values(fieldErrors)[0]?.[0] : undefined;
            error(specific ?? data?.message ?? 'Failed to update outbreak eligibility.');
            return;
        }

        const index = results.value.findIndex((s) => s.symptom_key === symptom.symptom_key);
        if (index !== -1 && data) results.value[index] = data as EligibilitySymptom;

        success(isTracked ? 'Marked eligible for outbreak monitoring.' : 'Marked excluded from outbreak monitoring.');
    } catch (e) {
        console.error(e);
        error('Failed to update outbreak eligibility.');
    } finally {
        pendingKey.value = null;
    }
};
</script>

<template>
    <div class="space-y-4 border-t border-slate-200 pt-6">
        <div>
            <div class="flex items-center gap-1.5">
                <h3 class="text-sm font-bold uppercase tracking-wide text-slate-900">Outbreak Symptom Eligibility</h3>
                <InfoTip label="About outbreak symptom eligibility" width="lg">
                    <ul class="list-disc space-y-1 pl-4">
                        <li>
                            Separate from the clinical catalog above, which only controls what a nurse can
                            select during triage.
                        </li>
                        <li>
                            Marking a symptom eligible does not by itself prove an outbreak. It only lets its
                            case counts be measured against the existing cluster thresholds.
                        </li>
                        <li>Changes apply to historical results the next time analytics is rebuilt.</li>
                        <li>
                            Does not affect the separate attack-rate alert, which is based on total visit
                            volume, not symptoms.
                        </li>
                    </ul>
                </InfoTip>
            </div>
            <p class="mt-1 text-xs text-slate-500">
                Choose which symptoms count as cases in the outbreak cluster table and epidemic curve. New
                symptoms start Unreviewed and excluded until reviewed.
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <label for="eligibility-symptom-search" class="block text-xs font-medium text-slate-700">Search by name</label>
                <input id="eligibility-symptom-search"
                    v-model="query"
                    type="text"
                    placeholder="Search analytics symptoms..."
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm placeholder-slate-400 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                />
            </div>

            <button
                type="button"
                @click="showAllToggle"
                class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50"
            >
                {{ showAll ? 'Hide full list' : 'Show all symptoms' }}
            </button>

            <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                <input v-model="needsReviewOnly" type="checkbox" class="rounded border-slate-300 text-brand-700" />
                Needs review only
            </label>
        </div>

        <div v-if="!hasSearched" class="rounded-lg border-2 border-dashed border-slate-200 py-6 text-center">
            <p class="text-sm text-slate-400">Search by name or show the full list to begin.</p>
        </div>

        <div v-else-if="isSearching" class="py-4 text-center text-sm text-slate-500">Searching...</div>

        <div v-else-if="visibleResults.length === 0" class="rounded-lg border-2 border-dashed border-slate-200 py-6 text-center">
            <p class="text-sm text-slate-400">
                {{ needsReviewOnly ? 'No symptoms are awaiting review.' : 'No symptoms found.' }}
            </p>
        </div>

        <div v-else class="overflow-hidden rounded-lg border border-slate-200">
            <table class="w-full">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Name</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
                        <th class="px-3 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <tr v-for="symptom in visibleResults" :key="symptom.symptom_key">
                        <td class="px-3 py-2.5 text-sm font-medium text-slate-800">{{ symptom.name }}</td>
                        <td class="px-3 py-2.5">
                            <span
                                :class="['inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium', statusBadgeClass(symptom.status)]"
                            >
                                {{ statusLabel(symptom.status) }}
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-right">
                            <button
                                type="button"
                                :disabled="pendingKey === symptom.symptom_key || symptom.status === 'eligible'"
                                @click="setEligibility(symptom, true)"
                                class="text-sm font-medium text-brand-700 hover:text-brand-800 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Mark Eligible
                            </button>
                            <button
                                type="button"
                                :disabled="pendingKey === symptom.symptom_key || symptom.status === 'excluded'"
                                @click="setEligibility(symptom, false)"
                                class="ml-3 text-sm font-medium text-slate-600 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Mark Excluded
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
