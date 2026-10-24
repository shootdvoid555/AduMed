<script setup lang="ts">
import { computed } from 'vue';
import type { BodyRegion, MedicalHistoryRecord } from '@/types/clinical';
import AppIcon from '@/Components/AppIcon.vue';
import DentalHistoryDetail from '@/Components/Clinical/DentalHistoryDetail.vue';
import { summarizeDentalChart, servicesPerformedLabel } from '@/dentalChartSummary';

interface Props {
    record: MedicalHistoryRecord;
    bodyRegions: BodyRegion[];
}

const props = withDefaults(defineProps<Props>(), {
    bodyRegions: () => [],
});

defineEmits<{ (e: 'close'): void }>();

// Dental records carry none of the consultation fields below (vitals, symptoms,
// dispensing) — they're a different kind of visit, rendered via the
// same DentalHistoryDetail body the Odontogram history modal uses.
const isDental = computed(() => props.record.category === 'dental');

const dentalTitle = computed(() => {
    const { servicesPerformed } = summarizeDentalChart(props.record.dental_chart);
    return servicesPerformedLabel(servicesPerformed, props.record.condition_name);
});

const getStatusBadgeClass = (status: string): string => {
    switch (status) {
        case 'active':    return 'bg-red-50 text-red-700';
        case 'resolved':  return 'bg-green-50 text-green-700';
        case 'pending':   return 'bg-amber-50 text-amber-700';
        default:          return 'bg-slate-100 text-slate-700';
    }
};

const formatDate = (dateString: string | null | undefined): string => {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return 'N/A';
    return date.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
};
</script>

<template>
    <div class="flex min-h-0 flex-col lg:h-full">
        <!-- Header -->
        <div class="flex items-start justify-between border-b border-slate-200 pb-4">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-lg font-semibold text-slate-900">{{ isDental ? dentalTitle : record.condition_name }}</h3>
                    <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', getStatusBadgeClass(record.status)]">
                        {{ record.status.charAt(0).toUpperCase() + record.status.slice(1) }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    {{ formatDate(record.date) }} &nbsp;·&nbsp; Dr. {{ record.doctor_name }}
                </p>
            </div>
            <button type="button" @click="$emit('close')"
                class="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
                <AppIcon name="arrow-left" class="h-4 w-4" /> Back
            </button>
        </div>

        <!-- Scrolling detail area -->
        <div data-triage-scroll class="min-h-0 flex-1 space-y-4 overflow-y-auto py-4">
            <DentalHistoryDetail v-if="isDental" :record="record" />

            <template v-else>
            <!-- Vitals -->
            <div>
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Vitals</h4>
                <div class="grid grid-cols-2 gap-4">
                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                        <p class="text-xs text-slate-500">Blood Pressure</p>
                        <p class="mt-1 font-semibold text-slate-900">
                            {{ record.vitals?.blood_pressure || '—' }}
                            <span v-if="record.vitals?.blood_pressure" class="text-xs font-normal text-slate-500">mmHg</span>
                        </p>
                    </div>
                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                        <p class="text-xs text-slate-500">Temperature</p>
                        <p class="mt-1 font-semibold text-slate-900">
                            {{ record.vitals?.temperature ?? '—' }}
                            <span v-if="record.vitals?.temperature != null" class="text-xs font-normal text-slate-500">°C</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Symptoms -->
            <div v-if="record.symptoms && record.symptoms.length > 0">
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Symptoms</h4>
                <div class="space-y-2">
                    <div v-for="assessment in record.symptoms" :key="assessment.body_region">
                        <p class="text-sm font-medium text-slate-700">{{ assessment.body_region }}</p>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <span v-for="symptom in assessment.symptoms" :key="symptom"
                                class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs text-brand-700">
                                {{ symptom }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notes -->
            <div v-if="record.additional_notes">
                <h4 class="mb-2 text-sm font-bold uppercase tracking-wide text-slate-500">Clinical Notes</h4>
                <p class="text-sm text-slate-700">{{ record.additional_notes }}</p>
            </div>

            <!-- Medicines Dispensed -->
            <div>
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Medicines Dispensed</h4>
                <div v-if="record.dispensed_medicines && record.dispensed_medicines.length > 0"
                    class="overflow-hidden rounded-lg border border-slate-200">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-2 text-left font-medium text-slate-600">Medicine</th>
                                <th class="px-4 py-2 text-right font-medium text-slate-600">Qty</th>
                                <th class="px-4 py-2 text-left font-medium text-slate-600">Unit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="med in record.dispensed_medicines" :key="med.name">
                                <td class="px-4 py-2 text-slate-900">{{ med.name }}</td>
                                <td class="px-4 py-2 text-right text-slate-900">{{ med.quantity }}</td>
                                <td class="px-4 py-2 text-slate-500">{{ med.unit }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-slate-500">None dispensed during this visit.</p>
            </div>
            </template>
        </div>
    </div>
</template>
