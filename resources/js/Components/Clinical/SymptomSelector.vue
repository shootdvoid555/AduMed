<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { BodyRegion, CatalogSymptom } from '@/types/clinical';
import { useSymptomCatalog } from '@/composables/useSymptomCatalog';
import AddSymptomModal from '@/Components/Clinical/AddSymptomModal.vue';
import AppIcon from '@/Components/AppIcon.vue';

const props = defineProps<{
    bodyRegions: BodyRegion[];
    bodyRegionName: string;
    selected: CatalogSymptom[];
    /** IDs within `selected` that are no longer valid for the current region. */
    invalidIds: number[];
    /** id for the search input, so a caller's <label for> can name it. */
    inputId?: string;
}>();

const emit = defineEmits<{
    add: [symptom: CatalogSymptom];
    remove: [symptomId: number];
}>();

const query = ref('');
const showDropdown = ref(false);
const showAddModal = ref(false);

const { results, isSearching, search } = useSymptomCatalog(
    route('clinical.symptoms.index'),
    route('clinical.symptoms.store'),
);

const currentBodyRegion = computed(() =>
    props.bodyRegions.find((r) => r.name === props.bodyRegionName) ?? null,
);

const selectableResults = computed(() =>
    results.value.filter((s) => !props.selected.some((sel) => sel.id === s.id)),
);

watch(
    () => [currentBodyRegion.value?.id, query.value] as const,
    ([regionId, q]) => {
        search(regionId ?? null, q);
    },
);

const handleInput = (value: string) => {
    query.value = value;
    showDropdown.value = true;
};

const handleSelect = (symptom: CatalogSymptom) => {
    emit('add', symptom);
    query.value = '';
    showDropdown.value = false;
};

let blurTimeout: ReturnType<typeof setTimeout> | undefined;
const handleBlur = () => {
    blurTimeout = setTimeout(() => { showDropdown.value = false; }, 150);
};

const openAddModal = () => {
    clearTimeout(blurTimeout);
    showDropdown.value = false;
    showAddModal.value = true;
};

const handleSaved = (symptom: CatalogSymptom) => {
    showAddModal.value = false;
    // New symptom is immediately selectable in this region's slot.
    handleSelect(symptom);
};
</script>

<template>
    <div>
        <div class="relative">
            <input
                :id="inputId"
                :value="query"
                @input="handleInput(($event.target as HTMLInputElement).value)"
                @focus="showDropdown = true"
                @blur="handleBlur"
                type="text"
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="showDropdown"
                :disabled="!bodyRegionName"
                :placeholder="bodyRegionName ? 'Search symptoms...' : 'Select a body region first'"
                class="w-full rounded-md border border-slate-300 px-3 py-2 shadow-sm placeholder-slate-400 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 disabled:bg-slate-100"
            />

            <div
                v-if="showDropdown && bodyRegionName"
                class="absolute z-20 mt-1 w-full rounded-lg border border-slate-200 bg-white shadow-lg"
            >
                <ul v-if="selectableResults.length > 0" role="listbox" class="max-h-48 overflow-y-auto py-1">
                    <li
                        v-for="symptom in selectableResults"
                        :key="symptom.id"
                        role="option"
                        @mousedown="handleSelect(symptom)"
                        class="cursor-pointer px-4 py-2 text-sm text-slate-800 hover:bg-slate-50"
                    >
                        {{ symptom.name }}
                        <span v-if="symptom.is_systemic" class="ml-2 text-xs text-slate-400">(Systemic)</span>
                    </li>
                </ul>
                <div v-else-if="!isSearching" class="px-4 py-3 text-sm">
                    <p class="text-slate-500">No symptoms found{{ query ? ` for "${query}"` : '' }}.</p>
                    <button
                        type="button"
                        @mousedown.prevent="openAddModal"
                        class="mt-2 font-medium text-brand-700 hover:text-brand-800"
                    >
                        + Add symptom
                    </button>
                </div>
                <div v-else class="px-4 py-3 text-sm text-slate-500">Searching...</div>
            </div>
        </div>

        <!-- Selected Symptoms -->
        <div v-if="selected.length > 0" class="mt-2 flex flex-wrap gap-2">
            <span
                v-for="symptom in selected"
                :key="symptom.id"
                :class="[
                    'inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm',
                    invalidIds.includes(symptom.id) ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800',
                ]"
            >
                {{ symptom.name }}
                <span v-if="invalidIds.includes(symptom.id)" class="text-xs">
                    (not valid for this region)
                </span>
                <button type="button" @click="$emit('remove', symptom.id)" class="hover:opacity-75">
                    <AppIcon name="x-mark" class="h-3.5 w-3.5" />
                </button>
            </span>
        </div>

        <AddSymptomModal
            :show="showAddModal"
            :body-regions="bodyRegions"
            :default-body-region-id="currentBodyRegion?.id ?? null"
            :submit-url="route('clinical.symptoms.store')"
            method="post"
            @close="showAddModal = false"
            @saved="handleSaved"
        />
    </div>
</template>
