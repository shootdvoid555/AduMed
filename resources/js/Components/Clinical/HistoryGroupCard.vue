<script setup lang="ts">
import type { MedicalHistoryRecord } from '@/types/clinical';
import PastRecordCard from '@/Components/Clinical/PastRecordCard.vue';
import AppIcon from '@/Components/AppIcon.vue';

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
                <AppIcon name="corner-down-right" class="absolute -left-5 top-4 h-3.5 w-3.5 text-blue-300" />
                <PastRecordCard :record="child" @click="$emit('click', child)" />
            </div>
        </div>
    </div>
</template>
