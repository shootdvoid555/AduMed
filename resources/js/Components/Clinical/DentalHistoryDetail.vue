<script setup lang="ts">
import { computed } from 'vue';
import OdontogramChart from '@/Components/Clinical/OdontogramChart.vue';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import { summarizeDentalChart, teethSummaryLabel } from '@/dentalChartSummary';
import type { ToothCategory } from '@/composables/useOdontogram';
import type { MedicalHistoryRecord } from '@/types/clinical';

/**
 * The common "what was done and where" body for a dental Patient History
 * record — shared by the Odontogram history modal and the Clinical Triage
 * history detail panel so the two can't drift apart. Renders the chart
 * exactly as it was saved for that visit (readonly) — never the patient's
 * current live Odontogram chart.
 */
const props = defineProps<{ record: MedicalHistoryRecord }>();

const summary = computed(() => summarizeDentalChart(props.record.dental_chart));

function teethFor(category: ToothCategory): string {
    return teethSummaryLabel(category, summary.value.teethByCategory);
}
</script>

<template>
    <div>
        <dl class="mb-4 grid grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Clinic Branch</dt>
                <dd class="mt-0.5 text-slate-900">{{ record.clinic_branch ?? 'Not recorded' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Provider</dt>
                <dd class="mt-0.5 text-slate-900">{{ record.doctor_name }}</dd>
            </div>
            <div v-for="category in summary.servicesPerformed" :key="category" class="col-span-2">
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    {{ appointmentTypeLabel(category) }} — Teeth
                </dt>
                <dd class="mt-0.5 text-slate-900">{{ teethFor(category) }}</dd>
            </div>
            <div v-if="record.dental_remarks" class="col-span-2">
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Remarks</dt>
                <dd class="mt-0.5 whitespace-pre-line text-slate-900">{{ record.dental_remarks }}</dd>
            </div>
        </dl>

        <p v-if="!record.dental_chart" class="text-sm text-slate-500">No chart data was saved for this visit.</p>
        <OdontogramChart v-else :chart="record.dental_chart" readonly />
    </div>
</template>
