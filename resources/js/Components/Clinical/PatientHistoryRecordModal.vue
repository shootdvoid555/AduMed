<script setup lang="ts">
import { computed } from 'vue';
import Modal from '@/Components/Modal.vue';
import HistoryDetailPanel from '@/Components/Clinical/HistoryDetailPanel.vue';
import OdontogramChart from '@/Components/Clinical/OdontogramChart.vue';
import { teeth, type ToothCategory } from '@/composables/useOdontogram';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import type { MedicalHistoryRecord } from '@/types/clinical';

/**
 * Odontogram-page-only viewer for a single Patient History record. Medical
 * records reuse HistoryDetailPanel (same component Clinical Triage uses);
 * dental records render the chart exactly as it was saved for that visit via
 * OdontogramChart in readonly mode — never the patient's current live chart —
 * plus the visit details (service, branch, provider, teeth) derived from the
 * saved chart and the stored dental_records columns.
 */
const props = defineProps<{
    show: boolean;
    record: MedicalHistoryRecord | null;
}>();

defineEmits<{ (e: 'close'): void }>();

const isDental = computed(() => props.record?.category === 'dental');

const formattedDate = computed(() => {
    if (!props.record?.date) return 'N/A';
    const date = new Date(props.record.date);
    return isNaN(date.getTime())
        ? 'N/A'
        : date.toLocaleString('en-US', {
              year: 'numeric',
              month: 'long',
              day: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
          });
});

const toothLabel = (number: number): string => teeth.find((tooth) => tooth.number === number)?.label ?? String(number);

// A dental record has no "service" column of its own — the service performed
// (and which teeth it covers) only exists as the categories saved on each
// tooth's surfaces in `dental_chart`. Derive both from there rather than
// inventing fields that aren't actually stored.
const teethByCategory = computed<Record<ToothCategory, number[]>>(() => {
    const result: Record<ToothCategory, number[]> = { Cleaning: [], Pasta: [] };
    const chart = props.record?.dental_chart;
    if (!chart) return result;

    Object.entries(chart).forEach(([toothNumber, surfaceState]) => {
        const categoriesOnTooth = new Set(
            Object.values(surfaceState ?? {}).filter((value): value is ToothCategory => value !== null),
        );
        categoriesOnTooth.forEach((category) => result[category].push(Number(toothNumber)));
    });

    (Object.keys(result) as ToothCategory[]).forEach((category) => result[category].sort((a, b) => a - b));
    return result;
});

const servicesPerformed = computed(() =>
    (Object.keys(teethByCategory.value) as ToothCategory[]).filter((category) => teethByCategory.value[category].length > 0),
);

const visitTitle = computed(() =>
    servicesPerformed.value.length > 0
        ? servicesPerformed.value.map(appointmentTypeLabel).join(' + ')
        : props.record?.condition_name ?? 'Dental chart',
);

function teethSummary(category: ToothCategory): string {
    const numbers = teethByCategory.value[category];
    if (numbers.length === 0) return 'None';
    if (numbers.length === teeth.length) return `All teeth (${teeth.length})`;
    return numbers.map((number) => `${toothLabel(number)} (${number})`).join(', ');
}
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="$emit('close')">
        <div v-if="record" class="p-6">
            <template v-if="isDental">
                <div class="mb-4 flex items-start justify-between border-b border-slate-200 pb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">{{ visitTitle }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ formattedDate }}</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="$emit('close')"
                    >
                        Close
                    </button>
                </div>

                <dl class="mb-4 grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Clinic Branch</dt>
                        <dd class="mt-0.5 text-slate-900">{{ record.clinic_branch ?? 'Not recorded' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Provider</dt>
                        <dd class="mt-0.5 text-slate-900">{{ record.doctor_name }}</dd>
                    </div>
                    <div v-for="category in servicesPerformed" :key="category" class="col-span-2">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                            {{ appointmentTypeLabel(category) }} — Teeth
                        </dt>
                        <dd class="mt-0.5 text-slate-900">{{ teethSummary(category) }}</dd>
                    </div>
                </dl>

                <p v-if="!record.dental_chart" class="text-sm text-slate-500">No chart data was saved for this visit.</p>
                <OdontogramChart v-else :chart="record.dental_chart" readonly />
            </template>

            <HistoryDetailPanel v-else :record="record" @close="$emit('close')" />
        </div>
    </Modal>
</template>
