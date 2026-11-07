<script setup lang="ts">
import { appointmentTypeLabel } from '@/appointmentTypeLabels';
import AppIcon from '@/Components/AppIcon.vue';
import OdontogramChart from '@/Components/Clinical/OdontogramChart.vue';
import PatientHistoryCard from '@/Components/Clinical/PatientHistoryCard.vue';
import PatientHistoryRecordModal from '@/Components/Clinical/PatientHistoryRecordModal.vue';
import PatientProfileCard from '@/Components/Clinical/PatientProfileCard.vue';
import PatientSearchBar from '@/Components/Clinical/PatientSearchBar.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import {
    categories,
    teeth,
    useOdontogram,
    type ToothCategory,
} from '@/composables/useOdontogram';
import { usePatientHistory } from '@/composables/usePatientHistory';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import type { PageProps } from '@/types';
import type { MedicalHistoryRecord } from '@/types/clinical';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

const {
    searchQuery,
    isLoadingSearch,
    currentPatient,
    searchError,
    hasValidPatient,
    isChartLocked,
    patientSuggestions,
    isSuggestingPatients,
    odontogram,
    selectedCategory,
    assignmentMessage,
    lastSavedAt,
    remarks,
    pastaToothNumber,
    isSubmitting,
    submitError,
    submitSuccess,
    fetchPatientRecord,
    suggestPatients,
    selectPatientSuggestion,
    clearSearch,
    assignSurface,
    resetChart,
    submitChart,
    incomingAppointmentId,
} = useOdontogram();

const page = usePage<PageProps>();
// Purely local UI state; odontogram actions never touch it.
const isHistoryOpen = ref(true);
const { medicalHistory, isLoadingHistory, fetchMedicalHistory } =
    usePatientHistory();

// The history endpoint needs triage or consultation access; odontogram-only staff don't get the card.
const canViewHistory = computed(() => {
    const permissions = page.props.auth.permissions ?? [];
    return (
        permissions.includes('clinical_triage') ||
        permissions.includes('consultation_dispensing') ||
        permissions.includes('odontogram')
    );
});

const confirmingSave = ref(false);

const markedSurfaceCount = computed(() =>
    Object.values(odontogram).reduce(
        (total, surfaces) =>
            total +
            Object.values(surfaces).filter((value) => value !== null).length,
        0,
    ),
);

const startSubmitChart = (): void => {
    if (markedSurfaceCount.value === 0) return;
    confirmingSave.value = true;
};

const confirmSubmitChart = (): void => {
    submitChart();
};

watch(isSubmitting, (submitting, wasSubmitting) => {
    if (!submitting && wasSubmitting) confirmingSave.value = false;
});

watch(currentPatient, (patient) => {
    medicalHistory.value = [];
    if (patient && canViewHistory.value) fetchMedicalHistory(patient.id);
});

const selectedHistoryRecord = ref<MedicalHistoryRecord | null>(null);
const isHistoryModalOpen = ref(false);

function handleHistorySelect(record: MedicalHistoryRecord) {
    selectedHistoryRecord.value = record;
    isHistoryModalOpen.value = true;
}

function closeHistoryModal() {
    isHistoryModalOpen.value = false;
}

function handleFetchRecord() {
    if (searchQuery.value.trim()) {
        fetchPatientRecord(searchQuery.value.trim());
    }
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const studentNumber = params.get('student_number');
    const appointmentId = params.get('appointment_id');

    if (appointmentId) {
        incomingAppointmentId.value = Number(appointmentId);
    }

    if (studentNumber) {
        searchQuery.value = studentNumber;
        fetchPatientRecord(studentNumber);
    }
});

const categoryClassMap: Record<ToothCategory, string> = {
    Cleaning: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    Pasta: 'border-sky-200 bg-sky-50 text-sky-800',
};

const pastaToothLabel = computed(() => {
    if (pastaToothNumber.value === null) {
        return null;
    }

    return (
        teeth.find((tooth) => tooth.number === pastaToothNumber.value)?.label ??
        `${pastaToothNumber.value}`
    );
});

function categoryClass(category: ToothCategory): string {
    return categoryClassMap[category];
}
</script>

<template>
    <Head title="Odontogram" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            Odontogram
        </h1>
    </LayoutTeleport>

    <div class="py-8">
        <div class="space-y-4 px-4 sm:px-6 lg:px-8">
            <!-- PATIENT SEARCH (slim, persistent) -->
            <PatientSearchBar
                v-model="searchQuery"
                :suggestions="patientSuggestions"
                :is-suggesting="isSuggestingPatients"
                :is-loading="isLoadingSearch"
                :has-patient="!!currentPatient"
                @update:model-value="suggestPatients"
                @search="handleFetchRecord"
                @select="selectPatientSuggestion"
                @clear="clearSearch"
            />

            <p
                v-if="searchError"
                class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ searchError }}
            </p>

            <PatientProfileCard
                v-if="currentPatient"
                :patient="currentPatient"
            />

            <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
                <section
                    class="min-w-0 flex-1 rounded-lg p-6 shadow-sm"
                    :class="
                        isChartLocked
                            ? 'border-2 border-dashed border-slate-300 bg-slate-50'
                            : 'border border-slate-200 bg-white'
                    "
                >
                    <div v-if="isChartLocked" class="mb-6 text-center">
                        <p class="mb-2 text-lg font-medium text-slate-600">
                            No patient selected
                        </p>
                        <p class="text-sm text-slate-500">
                            Search by name, student number, or employee number
                            to begin charting.
                        </p>
                    </div>
                    <div v-else class="mb-4 flex flex-wrap items-center gap-3">
                        <span
                            class="text-sm font-semibold uppercase tracking-wide text-slate-700"
                        >
                            Active Category
                        </span>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="category in categories"
                                :key="category"
                                type="button"
                                class="rounded-full border px-3 py-1.5 text-xs font-semibold transition"
                                :class="[
                                    categoryClass(category),
                                    selectedCategory === category
                                        ? 'ring-2 ring-slate-400 ring-offset-2'
                                        : 'opacity-80 hover:opacity-100',
                                ]"
                                @click="selectedCategory = category"
                            >
                                {{ appointmentTypeLabel(category) }}
                            </button>
                        </div>

                        <button
                            type="button"
                            class="ml-auto rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            @click="resetChart"
                        >
                            Reset Chart
                        </button>
                    </div>

                    <div
                        class="mb-4 flex flex-wrap gap-2 text-xs text-slate-600"
                    >
                        <span
                            class="rounded-full border border-slate-300 px-2 py-1"
                            >Facial (top)</span
                        >
                        <span
                            class="rounded-full border border-slate-300 px-2 py-1"
                            >Left</span
                        >
                        <span
                            class="rounded-full border border-slate-300 px-2 py-1"
                            >Right</span
                        >
                        <span
                            class="rounded-full border border-slate-300 px-2 py-1"
                            >Occlusal (center X)</span
                        >
                        <span
                            class="rounded-full border border-slate-300 px-2 py-1"
                            >Lingual (bottom)</span
                        >
                    </div>

                    <p
                        v-if="pastaToothNumber !== null"
                        class="mb-4 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-medium text-sky-800"
                    >
                        {{ appointmentTypeLabel('Pasta') }} lock active on tooth
                        {{ pastaToothLabel }} ({{ pastaToothNumber }}).
                    </p>

                    <p
                        v-if="assignmentMessage"
                        class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                    >
                        {{ assignmentMessage }}
                    </p>

                    <OdontogramChart
                        :chart="odontogram"
                        :selected-category="selectedCategory"
                        :is-chart-locked="isChartLocked"
                        @assign="assignSurface"
                    />

                    <!-- Remarks (same field as Clinical Triage) -->
                    <div class="mt-6">
                        <label
                            for="odontogram-remarks"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Remarks <span class="text-slate-500">(Optional)</span>
                        </label>
                        <textarea
                            id="odontogram-remarks"
                            v-model="remarks"
                            rows="4"
                            :disabled="isChartLocked"
                            placeholder="Enter any additional notes or observations..."
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 placeholder-slate-400 shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 disabled:cursor-not-allowed disabled:bg-slate-50"
                        />
                    </div>

                    <!-- Save: final step of the odontogram workflow -->
                    <div
                        v-if="hasValidPatient"
                        class="mt-6 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0 space-y-2">
                            <p
                                v-if="submitError"
                                class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-800"
                            >
                                {{ submitError }}
                            </p>
                            <p
                                v-if="submitSuccess"
                                class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800"
                            >
                                Odontogram saved to
                                {{ currentPatient?.user.name }}'s record.
                            </p>
                            <p class="text-xs text-slate-500">
                                <template v-if="lastSavedAt"
                                    >Last saved
                                    {{
                                        new Date(lastSavedAt).toLocaleString()
                                    }}</template
                                >
                                <template v-else>Not saved yet.</template>
                            </p>
                        </div>

                        <button
                            type="button"
                            :disabled="isSubmitting"
                            @click="startSubmitChart"
                            class="inline-flex shrink-0 items-center justify-center rounded-md border border-transparent bg-brand-700 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-brand-800 disabled:opacity-50"
                        >
                            {{
                                isSubmitting
                                    ? 'Saving...'
                                    : 'Save to Patient Record'
                            }}
                        </button>
                    </div>
                </section>

                <ConfirmDialog
                    :show="confirmingSave"
                    :title="`Save odontogram for ${currentPatient?.user.name ?? 'this patient'}?`"
                    message="This records today's marked surfaces to the patient's history. It cannot be edited afterward."
                    icon="tooth"
                    tone="primary"
                    confirm-label="Save record"
                    :processing="isSubmitting"
                    processing-label="Saving…"
                    @confirm="confirmSubmitChart"
                    @cancel="confirmingSave = false"
                >
                    <p>
                        {{ markedSurfaceCount }} surface(s) marked this visit.
                    </p>
                </ConfirmDialog>

                <!-- PATIENT HISTORY: secondary, collapsible reference panel -->
                <aside
                    v-if="hasValidPatient && canViewHistory"
                    class="w-full shrink-0"
                    :class="isHistoryOpen ? 'lg:w-80' : 'lg:w-12'"
                >
                    <button
                        v-if="!isHistoryOpen"
                        type="button"
                        class="flex w-full items-center justify-between rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 lg:flex-col lg:justify-start lg:gap-3 lg:px-0 lg:py-4"
                        aria-label="Expand patient history"
                        :aria-expanded="false"
                        @click="isHistoryOpen = true"
                    >
                        <span class="lg:[writing-mode:vertical-rl]"
                            >Patient History</span
                        >
                        <AppIcon
                            name="chevron-left"
                            class="h-4 w-4 lg:order-first"
                        />
                    </button>

                    <PatientHistoryCard
                        v-else
                        has-patient
                        default-filter="dental"
                        :is-loading="isLoadingHistory"
                        :records="medicalHistory"
                        @select="handleHistorySelect"
                    >
                        <template #actions>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                aria-label="Collapse patient history"
                                :aria-expanded="true"
                                @click="isHistoryOpen = false"
                            >
                                Hide
                                <AppIcon
                                    name="chevron-right"
                                    class="h-3.5 w-3.5"
                                />
                            </button>
                        </template>
                    </PatientHistoryCard>
                </aside>
            </div>
        </div>
    </div>

    <PatientHistoryRecordModal
        :show="isHistoryModalOpen"
        :record="selectedHistoryRecord"
        @close="closeHistoryModal"
    />
</template>
