<script setup lang="ts">
import { computed } from 'vue';
import Modal from '@/Components/Modal.vue';
import HistoryDetailPanel from '@/Components/Clinical/HistoryDetailPanel.vue';
import DentalHistoryDetail from '@/Components/Clinical/DentalHistoryDetail.vue';
import { summarizeDentalChart, servicesPerformedLabel } from '@/dentalChartSummary';
import type { MedicalHistoryRecord } from '@/types/clinical';

/**
 * Odontogram-page-only viewer for a single Patient History record. Medical
 * records reuse HistoryDetailPanel (same component Clinical Triage uses);
 * dental records reuse DentalHistoryDetail (same body Clinical Triage's
 * HistoryDetailPanel uses for dental records) under a modal-specific header.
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

const visitTitle = computed(() => {
    const { servicesPerformed } = summarizeDentalChart(props.record?.dental_chart);
    return servicesPerformedLabel(servicesPerformed, props.record?.condition_name ?? 'Dental chart');
});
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

                <DentalHistoryDetail :record="record" />
            </template>

            <HistoryDetailPanel v-else :record="record" :body-regions="[]" @close="$emit('close')" />
        </div>
    </Modal>
</template>
