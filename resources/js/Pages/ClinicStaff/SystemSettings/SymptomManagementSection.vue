<script setup lang="ts">
import AddSymptomModal from '@/Components/Clinical/AddSymptomModal.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useToast } from '@/composables/useToast';
import type { BodyRegion, CatalogSymptom } from '@/types/clinical';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    bodyRegions: BodyRegion[];
}>();

const { success, error } = useToast();

const selectedRegionId = ref<number | null>(null);
const query = ref('');
const showAll = ref(false);
const needsReviewOnly = ref(false);
const hasSearched = ref(false);

const results = ref<CatalogSymptom[]>([]);
const isSearching = ref(false);

// A freshly imported (or otherwise never-classified) symptom: inactive, not
// marked Systemic/General, and linked to no region — it cannot be selected
// in triage until an admin assigns a classification and activates it.
const needsReview = (symptom: CatalogSymptom): boolean =>
    symptom.is_active === false &&
    !symptom.is_systemic &&
    (symptom.body_regions ?? []).length === 0;

const visibleResults = computed(() =>
    needsReviewOnly.value
        ? results.value.filter((s) => needsReview(s))
        : results.value,
);

const getCsrfToken = (): string =>
    document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content') ?? '';

const jsonHeaders = (): Record<string, string> => ({
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-CSRF-TOKEN': getCsrfToken(),
    'X-Requested-With': 'XMLHttpRequest',
});

const runSearch = async () => {
    // "Needs review" scans the whole catalog (freshly-imported symptoms can
    // be anywhere), so it implies the same full-list fetch as "Show all".
    const fetchAll = showAll.value || needsReviewOnly.value;

    if (selectedRegionId.value === null && !query.value.trim() && !fetchAll) {
        results.value = [];
        hasSearched.value = false;
        return;
    }

    hasSearched.value = true;
    isSearching.value = true;

    const params = new URLSearchParams();
    if (selectedRegionId.value !== null)
        params.set('body_region_id', String(selectedRegionId.value));
    if (query.value.trim()) params.set('q', query.value.trim());
    if (fetchAll) params.set('all', '1');

    try {
        const response = await fetch(
            `${route('system.settings.symptoms.index')}?${params.toString()}`,
            {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        results.value = response.ok ? await response.json() : [];
    } finally {
        isSearching.value = false;
    }
};

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
watch([selectedRegionId, query, showAll, needsReviewOnly], () => {
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(runSearch, 250);
});

const showAllToggle = () => {
    showAll.value = !showAll.value;
};

const editingSymptom = ref<CatalogSymptom | null>(null);
const showModal = ref(false);

const openEdit = (symptom: CatalogSymptom) => {
    editingSymptom.value = symptom;
    showModal.value = true;
};

const handleSaved = () => {
    showModal.value = false;
    success(editingSymptom.value ? 'Symptom updated.' : 'Symptom created.');
    runSearch();
};

const pendingToggle = ref<CatalogSymptom | null>(null);
const togglingId = ref<number | null>(null);

const startToggleActive = (symptom: CatalogSymptom): void => {
    pendingToggle.value = symptom;
};

const cancelToggleActive = (): void => {
    if (togglingId.value !== null) return;
    pendingToggle.value = null;
};

const toggleActive = async () => {
    const symptom = pendingToggle.value;
    if (!symptom) return;

    const action = symptom.is_active ? 'deactivate' : 'activate';
    togglingId.value = symptom.id;
    try {
        const response = await fetch(
            route(`system.settings.symptoms.${action}`, symptom.id),
            {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: jsonHeaders(),
            },
        );

        if (!response.ok) {
            const data = await response.json().catch(() => null);
            const fieldErrors = data?.errors as
                | Record<string, string[]>
                | undefined;
            const specific = fieldErrors
                ? Object.values(fieldErrors)[0]?.[0]
                : undefined;
            error(
                specific ?? data?.message ?? 'Failed to update symptom status.',
            );
            return;
        }

        success(`Symptom ${action}d.`);
        runSearch();
    } catch (e) {
        console.error(e);
        error('Failed to update symptom status.');
    } finally {
        togglingId.value = null;
        pendingToggle.value = null;
    }
};
</script>

<template>
    <div class="space-y-4 border-t border-slate-200 pt-6">
        <div>
            <h3
                class="text-sm font-bold uppercase tracking-wide text-slate-900"
            >
                Symptom Management
            </h3>
            <p class="mt-1 text-xs text-slate-500">
                Select a body region or search by name to find symptoms to
                manage.
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-700"
                    >Body Region</label
                >
                <select
                    v-model="selectedRegionId"
                    class="mt-1 rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                >
                    <option :value="null">Any region</option>
                    <option
                        v-for="region in bodyRegions"
                        :key="region.id"
                        :value="region.id"
                    >
                        {{ region.name }}
                    </option>
                </select>
            </div>

            <div class="flex-1">
                <label class="block text-xs font-medium text-slate-700"
                    >Search by name</label
                >
                <input
                    v-model="query"
                    type="text"
                    placeholder="Search symptoms..."
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm placeholder-slate-400 shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                />
            </div>

            <button
                type="button"
                @click="showAllToggle"
                class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50"
            >
                {{ showAll ? 'Hide full list' : 'Show all symptoms' }}
            </button>

            <label
                class="flex items-center gap-2 text-sm font-medium text-slate-700"
            >
                <input
                    v-model="needsReviewOnly"
                    type="checkbox"
                    class="rounded border-slate-300 text-brand-700"
                />
                Needs review only
            </label>
        </div>

        <div
            v-if="!hasSearched"
            class="rounded-lg border-2 border-dashed border-slate-200 py-6 text-center"
        >
            <p class="text-sm text-slate-400">
                Select a region, search by name, or show the full list to begin.
            </p>
        </div>

        <div
            v-else-if="isSearching"
            class="py-4 text-center text-sm text-slate-500"
        >
            Searching...
        </div>

        <div
            v-else-if="visibleResults.length === 0"
            class="rounded-lg border-2 border-dashed border-slate-200 py-6 text-center"
        >
            <p class="text-sm text-slate-400">
                {{
                    needsReviewOnly
                        ? 'No symptoms are awaiting review.'
                        : 'No symptoms found.'
                }}
            </p>
        </div>

        <div v-else class="overflow-hidden rounded-lg border border-slate-200">
            <table class="w-full">
                <thead class="bg-slate-50">
                    <tr>
                        <th
                            class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Name
                        </th>
                        <th
                            class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Regions
                        </th>
                        <th
                            class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Status
                        </th>
                        <th
                            class="px-3 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <tr v-for="symptom in visibleResults" :key="symptom.id">
                        <td
                            class="px-3 py-2.5 text-sm font-medium text-slate-800"
                        >
                            {{ symptom.name }}
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex flex-wrap gap-1">
                                <span
                                    v-if="symptom.is_systemic"
                                    class="inline-flex items-center rounded-full bg-purple-50 px-2 py-0.5 text-xs font-medium text-purple-700"
                                >
                                    Systemic
                                </span>
                                <span
                                    v-for="region in symptom.body_regions ?? []"
                                    :key="region.id"
                                    class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ region.name }}
                                </span>
                            </div>
                        </td>
                        <td class="px-3 py-2.5">
                            <span
                                :class="[
                                    'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                    symptom.is_active
                                        ? 'bg-green-50 text-green-700'
                                        : 'bg-slate-100 text-slate-500',
                                ]"
                            >
                                {{ symptom.is_active ? 'Active' : 'Inactive' }}
                            </span>
                            <span
                                v-if="needsReview(symptom)"
                                class="ml-1 inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700"
                            >
                                Needs review
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-right">
                            <button
                                type="button"
                                @click="openEdit(symptom)"
                                class="text-sm font-medium text-brand-700 hover:text-brand-800"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="startToggleActive(symptom)"
                                class="ml-3 text-sm font-medium text-slate-600 hover:text-slate-800"
                            >
                                {{
                                    symptom.is_active
                                        ? 'Deactivate'
                                        : 'Activate'
                                }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <AddSymptomModal
            :show="showModal"
            :body-regions="bodyRegions"
            :symptom="editingSymptom"
            :submit-url="
                editingSymptom
                    ? route(
                          'system.settings.symptoms.update',
                          editingSymptom.id,
                      )
                    : ''
            "
            method="patch"
            @close="showModal = false"
            @saved="handleSaved"
        />

        <ConfirmDialog
            :show="pendingToggle !== null"
            :title="
                pendingToggle?.is_active
                    ? `Deactivate ${pendingToggle?.name}?`
                    : `Activate ${pendingToggle?.name}?`
            "
            :message="
                pendingToggle?.is_active
                    ? 'This symptom can no longer be selected during triage and stops feeding outbreak tracking going forward.'
                    : 'This symptom becomes selectable during triage and feeds outbreak tracking again.'
            "
            :icon="pendingToggle?.is_active ? 'power' : 'check-circle'"
            :tone="pendingToggle?.is_active ? 'danger' : 'success'"
            :confirm-label="
                pendingToggle?.is_active
                    ? 'Deactivate symptom'
                    : 'Activate symptom'
            "
            :processing="togglingId !== null"
            processing-label="Saving…"
            @confirm="toggleActive"
            @cancel="cancelToggleActive"
        />
    </div>
</template>
