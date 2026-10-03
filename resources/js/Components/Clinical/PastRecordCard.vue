<script setup lang="ts">
import { computed } from 'vue';
import type { MedicalHistoryRecord } from '@/types/clinical';
import { summarizeDentalChart, servicesPerformedLabel, compactTeethSummaryLine } from '@/dentalChartSummary';

const props = defineProps<{
    record: MedicalHistoryRecord;
}>();

defineEmits<{ (e: 'click', record: MedicalHistoryRecord): void }>();

const isDental = computed(() => props.record.category === 'dental');

const dentalSummary = computed(() => summarizeDentalChart(props.record.dental_chart));

const dentalTitle = computed(() =>
    servicesPerformedLabel(dentalSummary.value.servicesPerformed, props.record.condition_name),
);

const dentalTeethLine = computed(() => compactTeethSummaryLine(dentalSummary.value));

const getStatusBadgeClass = (status: string): string => {
    switch (status) {
        case 'active':    return 'bg-red-50 text-red-700';
        case 'resolved':  return 'bg-green-50 text-green-700';
        case 'pending':   return 'bg-amber-50 text-amber-700';
        case 'follow-up': return 'bg-brand-50 text-brand-700';
        case 'no-show':   return 'bg-amber-50 text-amber-700';
        default:          return 'bg-slate-100 text-slate-700';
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

const formatDateTime = (dateString: string | null | undefined): string => {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return 'N/A';
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
};
</script>

<template>
    <div
        class="flex items-between gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm cursor-pointer hover:border-blue-400 hover:shadow-md transition"
        @click="$emit('click', record)"
    >
        <!-- Dental: service, branch, teeth, provider, date/time -->
        <div v-if="isDental" class="flex-1">
            <div class="flex items-center gap-2">
                <h4 class="font-semibold text-slate-900">
                    {{ dentalTitle }}<span v-if="record.clinic_branch"> • {{ record.clinic_branch }}</span>
                </h4>
                <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', getStatusBadgeClass(record.status)]">
                    {{ record.status.charAt(0).toUpperCase() + record.status.slice(1) }}
                </span>
            </div>
            <p class="mt-2 text-sm text-slate-600">{{ dentalTeethLine }}</p>
            <div class="mt-2 flex items-center gap-4 text-sm text-slate-600">
                <span>Dr. {{ record.doctor_name }}</span>
                <span>{{ formatDateTime(record.date) }}</span>
            </div>
        </div>

        <!-- Condition & Status -->
        <div v-else class="flex-1">
            <div class="flex items-center gap-2">
                <h4 class="font-semibold text-slate-900">
                    {{ record.condition_name }}
                </h4>
                <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', getStatusBadgeClass(record.status)]">
                    {{ record.status.charAt(0).toUpperCase() + record.status.slice(1) }}
                </span>
            </div>

            <!-- Doctor & Date -->
            <div class="mt-2 flex items-center gap-4 text-sm text-slate-600">
                <span>Dr. {{ record.doctor_name }}</span>
                <span>{{ formatDate(record.date) }}</span>
            </div>

            <!-- Notes Preview -->
            <p v-if="record.notes" class="mt-2 line-clamp-2 text-sm text-slate-500">
                {{ record.notes }}
            </p>
        </div>
    </div>
</template>
