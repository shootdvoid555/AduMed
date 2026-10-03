<script setup lang="ts">
import { computed, ref } from 'vue';
import HistoryGroupCard from '@/Components/Clinical/HistoryGroupCard.vue';
import type { MedicalHistoryRecord } from '@/types/clinical';

type HistoryFilter = 'all' | 'dental' | 'general';

const props = withDefaults(
    defineProps<{
        hasPatient: boolean;
        isLoading: boolean;
        records: MedicalHistoryRecord[];
        defaultFilter?: HistoryFilter;
    }>(),
    { defaultFilter: 'all' },
);

defineEmits<{ (e: 'select', record: MedicalHistoryRecord): void }>();

const filter = ref<HistoryFilter>(props.defaultFilter);

const filters: { value: HistoryFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'dental', label: 'Dental' },
    { value: 'general', label: 'General' },
];

const visibleRecords = computed(() =>
    filter.value === 'all'
        ? props.records
        : props.records.filter((record) => (record.category ?? 'general') === filter.value),
);
</script>

<template>
    <div :class="['rounded-lg bg-white p-6 shadow-sm', !hasPatient && 'opacity-60']">
        <div class="mb-4 flex items-center justify-between gap-2">
            <h4 class="font-semibold text-slate-900">Patient History</h4>
            <slot name="actions" />
        </div>

        <div v-if="!hasPatient" class="text-center text-slate-500">
            <p class="text-sm">Select a patient to view their history.</p>
        </div>

        <div v-else-if="isLoading" class="text-center text-slate-500">
            <p>Loading history...</p>
        </div>

        <div v-else-if="records.length === 0" class="text-center text-slate-500">
            <p class="text-sm">No medical history records found.</p>
        </div>

        <template v-else>
            <div class="mb-3 inline-flex rounded-md border border-slate-300 p-0.5 text-xs font-medium">
                <button
                    v-for="option in filters"
                    :key="option.value"
                    type="button"
                    class="rounded px-2.5 py-1 transition"
                    :class="filter === option.value ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-100'"
                    :aria-pressed="filter === option.value"
                    @click="filter = option.value"
                >
                    {{ option.label }}
                </button>
            </div>

            <div v-if="visibleRecords.length === 0" class="py-6 text-center text-sm text-slate-500">
                No {{ filter }} records found.
            </div>

            <div v-else class="max-h-96 space-y-3 overflow-y-auto">
                <HistoryGroupCard
                    v-for="record in visibleRecords"
                    :key="record.id"
                    :record="record"
                    @click="$emit('select', $event)"
                />
            </div>
        </template>
    </div>
</template>
