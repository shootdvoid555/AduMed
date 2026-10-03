<script setup lang="ts">
import { computed } from 'vue';
import Modal from '@/Components/Modal.vue';
import HistoryDetailPanel from '@/Components/Clinical/HistoryDetailPanel.vue';
import OdontogramChart from '@/Components/Clinical/OdontogramChart.vue';
import type { MedicalHistoryRecord } from '@/types/clinical';

/**
 * Odontogram-page-only viewer for a single Patient History record. Medical
 * records reuse HistoryDetailPanel (same component Clinical Triage uses);
 * dental records render the chart exactly as it was saved for that visit via
 * OdontogramChart in readonly mode — never the patient's current live chart.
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
        : date.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
});
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="$emit('close')">
        <div v-if="record" class="p-6">
            <template v-if="isDental">
                <div class="mb-4 flex items-start justify-between border-b border-slate-200 pb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">{{ record.condition_name }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ formattedDate }} &nbsp;·&nbsp; {{ record.doctor_name }}</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="$emit('close')"
                    >
                        Close
                    </button>
                </div>

                <p v-if="!record.dental_chart" class="text-sm text-slate-500">No chart data was saved for this visit.</p>
                <OdontogramChart v-else :chart="record.dental_chart" readonly />
            </template>

            <HistoryDetailPanel v-else :record="record" @close="$emit('close')" />
        </div>
    </Modal>
</template>
