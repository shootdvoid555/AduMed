<script setup lang="ts">
import type { MedicalHistoryRecord } from '@/types/clinical';
import PastRecordCard from '@/Components/Clinical/PastRecordCard.vue';

defineProps<{ record: MedicalHistoryRecord }>();
defineEmits<{ (e: 'click', record: MedicalHistoryRecord): void }>();
</script>

<template>
    <div>
        <!-- Parent consultation card -->
        <PastRecordCard :record="record" @click="$emit('click', record)" />

        <!-- Nested follow-up visit cards -->
        <div v-if="record.children && record.children.length > 0" class="ml-4 mt-1 space-y-1 border-l-2 border-blue-100 pl-3">
            <div v-for="child in record.children" :key="child.id" class="relative">
                <span class="absolute -left-5 top-4 text-xs text-blue-300 select-none">↳</span>
                <PastRecordCard :record="child" @click="$emit('click', child)" />
            </div>
        </div>
    </div>
</template>
