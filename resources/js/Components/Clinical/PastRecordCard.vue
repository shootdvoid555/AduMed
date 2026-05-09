<script setup lang="ts">
import type { MedicalHistoryRecord } from '@/types/clinical';

defineProps<{
    record: MedicalHistoryRecord;
}>();

defineEmits<{ (e: 'click', record: MedicalHistoryRecord): void }>();

const getStatusBadgeClass = (status: string): string => {
    switch (status) {
        case 'active':    return 'bg-red-100 text-red-800';
        case 'resolved':  return 'bg-green-100 text-green-800';
        case 'pending':   return 'bg-yellow-100 text-yellow-800';
        case 'follow-up': return 'bg-blue-100 text-blue-800';
        case 'no-show':   return 'bg-orange-100 text-orange-800';
        default:          return 'bg-gray-100 text-gray-800';
    }
};

const formatDate = (dateString: string | null | undefined): string => {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return 'N/A';
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
};
</script>

<template>
    <div
        class="flex items-between gap-4 rounded-lg border border-gray-200 bg-white p-4 shadow-sm cursor-pointer hover:border-blue-400 hover:shadow-md transition"
        @click="$emit('click', record)"
    >
        <!-- Condition & Status -->
        <div class="flex-1">
            <div class="flex items-center gap-2">
                <h4 class="font-semibold text-gray-900">
                    {{ record.condition_name }}
                </h4>
                <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', getStatusBadgeClass(record.status)]">
                    {{ record.status.charAt(0).toUpperCase() + record.status.slice(1) }}
                </span>
            </div>

            <!-- Doctor & Date -->
            <div class="mt-2 flex items-center gap-4 text-sm text-gray-600">
                <span>Dr. {{ record.doctor_name }}</span>
                <span>{{ formatDate(record.date) }}</span>
            </div>

            <!-- Notes Preview -->
            <p v-if="record.notes" class="mt-2 line-clamp-2 text-sm text-gray-500">
                {{ record.notes }}
            </p>
        </div>
    </div>
</template>
