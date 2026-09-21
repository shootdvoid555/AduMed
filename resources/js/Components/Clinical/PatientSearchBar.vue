<script setup lang="ts">
import { ref, watch } from 'vue';
import type { PatientSuggestion } from '@/types/clinical';
import AppIcon from '@/Components/AppIcon.vue';
import InputLabel from '@/Components/InputLabel.vue';

interface Props {
    modelValue: string;
    suggestions?: PatientSuggestion[];
    isSuggesting?: boolean;
    isLoading?: boolean;
    hasPatient?: boolean;
}

interface Emits {
    (e: 'update:modelValue', value: string): void;
    (e: 'search'): void;
    (e: 'select', suggestion: PatientSuggestion): void;
    (e: 'clear'): void;
}

const props = withDefaults(defineProps<Props>(), {
    suggestions: () => [],
    isSuggesting: false,
    isLoading: false,
    hasPatient: false,
});

const emit = defineEmits<Emits>();

const showDropdown = ref(false);
const highlightedIndex = ref(-1);

// A fresh result set invalidates whichever row was highlighted before it.
watch(() => props.suggestions, () => { highlightedIndex.value = -1; });

const handleInput = (value: string) => {
    emit('update:modelValue', value);
    showDropdown.value = value.trim().length > 0;
    highlightedIndex.value = -1;
};

let blurTimeout: ReturnType<typeof setTimeout> | undefined;

const handleSelect = (suggestion: PatientSuggestion) => {
    clearTimeout(blurTimeout);
    showDropdown.value = false;
    highlightedIndex.value = -1;
    emit('select', suggestion);
};

const handleBlur = () => {
    blurTimeout = setTimeout(() => { showDropdown.value = false; }, 150);
};

const move = (delta: number) => {
    if (props.suggestions.length === 0) return;
    showDropdown.value = true;
    const next = highlightedIndex.value + delta;
    highlightedIndex.value = (next + props.suggestions.length) % props.suggestions.length;
};

const handleEnter = () => {
    const highlighted = showDropdown.value ? props.suggestions[highlightedIndex.value] : undefined;
    if (highlighted) {
        handleSelect(highlighted);
        return;
    }
    // Nothing highlighted — fall through to the exact-match lookup.
    showDropdown.value = false;
    emit('search');
};
</script>

<template>
    <div :class="['rounded-lg bg-white px-4 shadow-sm', hasPatient ? 'py-2' : 'py-3']">
        <div class="flex items-center gap-3">
            <div class="min-w-0 flex-1">
                <InputLabel v-if="!hasPatient" for="patient-search" value="Student / Employee Number" class="mb-1" />

                <div class="relative">
                    <input
                        id="patient-search"
                        :value="modelValue"
                        @input="handleInput(($event.target as HTMLInputElement).value)"
                        @focus="showDropdown = modelValue.trim().length > 0"
                        @blur="handleBlur"
                        @keydown.down.prevent="move(1)"
                        @keydown.up.prevent="move(-1)"
                        @keydown.enter.prevent="handleEnter"
                        @keydown.esc="showDropdown = false"
                        type="text"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-controls="patient-search-listbox"
                        :aria-expanded="showDropdown"
                        :aria-activedescendant="highlightedIndex >= 0 ? `patient-suggestion-${highlightedIndex}` : undefined"
                        placeholder="Search by name, student number, or employee number…"
                        class="w-full rounded-md border border-slate-300 py-2 pl-10 pr-10 text-sm shadow-sm placeholder-slate-400 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                    />
                    <AppIcon name="magnifying-glass" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />

                    <div v-if="isSuggesting" class="absolute inset-y-0 right-3 flex items-center">
                        <svg class="h-4 w-4 animate-spin text-slate-400" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                        </svg>
                    </div>

                    <!-- Suggestions -->
                    <div
                        v-if="showDropdown && suggestions.length > 0"
                        class="absolute z-20 mt-1 w-full rounded-lg border border-slate-200 bg-white shadow-lg"
                    >
                        <ul id="patient-search-listbox" role="listbox" class="max-h-48 overflow-y-auto py-1">
                            <li
                                v-for="(suggestion, index) in suggestions"
                                :id="`patient-suggestion-${index}`"
                                :key="`${suggestion.role}-${suggestion.id}`"
                                role="option"
                                :aria-selected="index === highlightedIndex"
                                @mousedown="handleSelect(suggestion)"
                                @mousemove="highlightedIndex = index"
                                :class="[
                                    'cursor-pointer px-4 py-2 text-sm',
                                    index === highlightedIndex ? 'bg-brand-50' : 'hover:bg-slate-50',
                                ]"
                            >
                                <span class="font-medium text-slate-800">{{ suggestion.name }}</span>
                                <span class="ml-2 text-xs text-slate-500">{{ suggestion.id }}</span>
                                <span
                                    :class="[
                                        'ml-2 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                        suggestion.role === 'Employee' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700',
                                    ]"
                                >
                                    {{ suggestion.role }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <!-- No matches -->
                    <div
                        v-else-if="showDropdown && !isSuggesting && modelValue.trim().length >= 2"
                        class="absolute z-20 mt-1 w-full rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-lg"
                    >
                        <p class="text-sm text-slate-500">No matches found.</p>
                    </div>
                </div>
            </div>

            <button
                v-if="hasPatient"
                type="button"
                @click="emit('clear')"
                class="shrink-0 self-end rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
                Clear
            </button>

            <span v-if="isLoading" class="shrink-0 self-end py-2 text-sm text-slate-500">Fetching…</span>
        </div>
    </div>
</template>
