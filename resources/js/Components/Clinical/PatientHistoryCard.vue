<script setup lang="ts">
import HistoryGroupCard from '@/Components/Clinical/HistoryGroupCard.vue';
import type { MedicalHistoryRecord } from '@/types/clinical';

defineProps<{
    hasPatient: boolean;
    isLoading: boolean;
    records: MedicalHistoryRecord[];
}>();

defineEmits<{ (e: 'select', record: MedicalHistoryRecord): void }>();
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

        <div v-else class="max-h-96 space-y-3 overflow-y-auto">
            <HistoryGroupCard
                v-for="record in records"
                :key="record.id"
                :record="record"
                @click="$emit('select', $event)"
            />
        </div>
    </div>
</template>
