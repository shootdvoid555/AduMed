<script setup lang="ts">
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PatientProfileCard from '@/Components/Clinical/PatientProfileCard.vue';
import PatientSearchBar from '@/Components/Clinical/PatientSearchBar.vue';
import AppIcon from '@/Components/AppIcon.vue';
import PatientHistoryCard from '@/Components/Clinical/PatientHistoryCard.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import type { PageProps } from '@/types';
import { usePatientHistory } from '@/composables/usePatientHistory';
import {
    useOdontogram,
    categories,
    surfaces,
    teeth,
    toothPaths,
    type ToothCategory,
    type ToothSurface,
} from '@/composables/useOdontogram';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';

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
    isLoadingChart,
    lastSavedAt,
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
const { medicalHistory, isLoadingHistory, fetchMedicalHistory } = usePatientHistory();

// The history endpoint needs triage or consultation access; odontogram-only staff don't get the card.
const canViewHistory = computed(() => {
    const permissions = page.props.auth.permissions ?? [];
    return permissions.includes('clinical_triage') || permissions.includes('consultation_dispensing');
});

watch(currentPatient, (patient) => {
    medicalHistory.value = [];
    if (patient && canViewHistory.value) fetchMedicalHistory(patient.id);
});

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

const upperTeeth = computed(() => teeth.slice(0, 16));
const lowerTeeth = computed(() => teeth.slice(16));

const surfacePolygons: Record<ToothSurface, string> = {
    top: '26,6 38,6 44,20 20,20',
    left: '6,20 20,20 20,44 6,38',
    right: '44,20 58,20 58,38 44,44',
    front: '20,44 44,44 38,58 26,58',
    back: '20,20 44,20 44,44 20,44',
};

// The stored keys are legacy names kept so saved charts stay valid; they map to
// the diagram positions top = facial, bottom (`front`) = lingual, center (`back`) = occlusal.
const surfaceLabels: Record<ToothSurface, string> = {
    top: 'Facial',
    left: 'Left',
    right: 'Right',
    front: 'Lingual',
    back: 'Occlusal',
};

const categoryClassMap: Record<ToothCategory, string> = {
    Cleaning: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    Pasta: 'border-sky-200 bg-sky-50 text-sky-800',
};

const isCleaningMode = computed(() => selectedCategory.value === 'Cleaning');

const pastaToothLabel = computed(() => {
    if (pastaToothNumber.value === null) {
        return null;
    }

    return teeth.find((tooth) => tooth.number === pastaToothNumber.value)?.label ?? `${pastaToothNumber.value}`;
});

function categoryClass(category: ToothCategory): string {
    return categoryClassMap[category];
}

function toothClass(): string {
    if (isChartLocked.value) {
        return 'fill-slate-100 stroke-slate-300';
    }

    return isCleaningMode.value ? 'fill-emerald-100 stroke-emerald-600' : 'fill-slate-50 stroke-slate-400';
}

function selectorSurfaceClass(toothNumber: number, surface: ToothSurface): string {
    if (isChartLocked.value) {
        return 'fill-white stroke-slate-300';
    }

    if (isCleaningMode.value) {
        return 'fill-emerald-200 stroke-emerald-700';
    }

    const value = odontogram[toothNumber][surface];

    if (value === null) {
        return 'fill-white stroke-slate-700 hover:fill-slate-100';
    }

    if (value === 'Cleaning') {
        return 'fill-emerald-200 stroke-emerald-700';
    }

    return 'fill-sky-300 stroke-sky-700';
}
</script>

<template>
    <Head title="Odontogram" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Odontogram</h1>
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

            <PatientProfileCard v-if="currentPatient" :patient="currentPatient" />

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
                    <p class="mb-2 text-lg font-medium text-slate-600">No patient selected</p>
                    <p class="text-sm text-slate-500">
                        Search by name, student number, or employee number to begin charting.
                    </p>
                </div>
                <div v-else class="mb-4 flex flex-wrap items-center gap-3">
                    <span class="text-sm font-semibold uppercase tracking-wide text-slate-700">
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
                                    ? 'ring-2 ring-offset-2 ring-slate-400'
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

                <div class="mb-4 flex flex-wrap gap-2 text-xs text-slate-600">
                    <span class="rounded-full border border-slate-300 px-2 py-1">Facial (top)</span>
                    <span class="rounded-full border border-slate-300 px-2 py-1">Left</span>
                    <span class="rounded-full border border-slate-300 px-2 py-1">Right</span>
                    <span class="rounded-full border border-slate-300 px-2 py-1">Occlusal (center X)</span>
                    <span class="rounded-full border border-slate-300 px-2 py-1">Lingual (bottom)</span>
                </div>

                <p
                    v-if="pastaToothNumber !== null"
                    class="mb-4 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-medium text-sky-800"
                >
                    {{ appointmentTypeLabel('Pasta') }} lock active on tooth {{ pastaToothLabel }} ({{ pastaToothNumber }}).
                </p>

                <p
                    v-if="assignmentMessage"
                    class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    {{ assignmentMessage }}
                </p>

                <p v-if="isLoadingChart" class="mb-4 text-xs text-slate-500">Loading existing chart...</p>

                <div
                    class="rounded-lg border border-slate-100 bg-slate-50 p-4"
                    :class="isChartLocked && 'pointer-events-none select-none opacity-60'"
                    :inert="isChartLocked"
                >
                    <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Upper Arch
                    </p>
                    <div class="overflow-x-auto pb-2">
                        <div
                            class="grid min-w-[1200px] gap-2"
                            style="grid-template-columns: repeat(16, minmax(0, 1fr));"
                        >
                            <div
                                v-for="tooth in upperTeeth"
                                :key="`upper-${tooth.number}`"
                                class="flex min-w-[70px] flex-col items-center gap-1"
                            >
                                <span class="text-xs text-slate-500">{{ tooth.label }}</span>
                                <svg
                                    viewBox="0 0 70 95"
                                    class="h-20 w-14"
                                    role="img"
                                    :aria-label="`Tooth ${tooth.number}`"
                                >
                                    <path
                                        :d="toothPaths[tooth.shape]"
                                        :class="toothClass()"
                                    />
                                </svg>
                                <svg
                                    viewBox="0 0 64 64"
                                    class="h-16 w-16"
                                    role="img"
                                    :aria-label="`Surface selector for tooth ${tooth.number}`"
                                >
                                    <polygon
                                        v-for="surface in surfaces"
                                        :key="`upper-control-${tooth.number}-${surface}`"
                                        :points="surfacePolygons[surface]"
                                        class="stroke-[1.5] transition"
                                        :class="[
                                            selectorSurfaceClass(tooth.number, surface),
                                            isChartLocked ? '' : 'cursor-pointer',
                                        ]"
                                        @click="assignSurface(tooth.number, surface)"
                                    >
                                        <title>{{ surfaceLabels[surface] }}</title>
                                    </polygon>
                                    <path
                                        d="M27 27 L37 37 M37 27 L27 37"
                                        class="pointer-events-none fill-none stroke-slate-500"
                                        stroke-width="1.5"
                                        stroke-linecap="round"
                                    />
                                </svg>
                                <span class="text-xs font-medium text-slate-700">{{ tooth.number }}</span>
                            </div>
                        </div>
                    </div>

                    <p class="mb-3 mt-6 text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Lower Arch
                    </p>
                    <div class="overflow-x-auto pb-2">
                        <div
                            class="grid min-w-[1200px] gap-2"
                            style="grid-template-columns: repeat(16, minmax(0, 1fr));"
                        >
                            <div
                                v-for="tooth in lowerTeeth"
                                :key="`lower-${tooth.number}`"
                                class="flex min-w-[70px] flex-col items-center gap-1"
                            >
                                <span class="text-xs text-slate-500">{{ tooth.label }}</span>
                                <svg
                                    viewBox="0 0 70 95"
                                    class="h-20 w-14 -scale-y-100"
                                    role="img"
                                    :aria-label="`Tooth ${tooth.number}`"
                                >
                                    <path
                                        :d="toothPaths[tooth.shape]"
                                        :class="toothClass()"
                                    />
                                </svg>
                                <svg
                                    viewBox="0 0 64 64"
                                    class="h-16 w-16"
                                    role="img"
                                    :aria-label="`Surface selector for tooth ${tooth.number}`"
                                >
                                    <polygon
                                        v-for="surface in surfaces"
                                        :key="`lower-control-${tooth.number}-${surface}`"
                                        :points="surfacePolygons[surface]"
                                        class="stroke-[1.5] transition"
                                        :class="[
                                            selectorSurfaceClass(tooth.number, surface),
                                            isChartLocked ? '' : 'cursor-pointer',
                                        ]"
                                        @click="assignSurface(tooth.number, surface)"
                                    >
                                        <title>{{ surfaceLabels[surface] }}</title>
                                    </polygon>
                                    <path
                                        d="M27 27 L37 37 M37 27 L27 37"
                                        class="pointer-events-none fill-none stroke-slate-500"
                                        stroke-width="1.5"
                                        stroke-linecap="round"
                                    />
                                </svg>
                                <span class="text-xs font-medium text-slate-700">{{ tooth.number }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Save: final step of the odontogram workflow -->
                <div
                    v-if="hasValidPatient"
                    class="mt-6 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0 space-y-2">
                        <p v-if="submitError" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-800">
                            {{ submitError }}
                        </p>
                        <p v-if="submitSuccess" class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">
                            Odontogram saved to {{ currentPatient?.user.name }}'s record.
                        </p>
                        <p class="text-xs text-slate-500">
                            <template v-if="lastSavedAt">Last saved {{ new Date(lastSavedAt).toLocaleString() }}</template>
                            <template v-else>Not saved yet.</template>
                        </p>
                    </div>

                    <button
                        type="button"
                        :disabled="isSubmitting"
                        @click="submitChart"
                        class="inline-flex shrink-0 items-center justify-center rounded-md border border-transparent bg-brand-700 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-brand-800 disabled:opacity-50"
                    >
                        {{ isSubmitting ? 'Saving...' : 'Save to Patient Record' }}
                    </button>
                </div>
            </section>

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
                    <span class="lg:[writing-mode:vertical-rl]">Patient History</span>
                    <AppIcon name="chevron-left" class="h-4 w-4 lg:order-first" />
                </button>

                <PatientHistoryCard
                    v-else
                    has-patient
                    :is-loading="isLoadingHistory"
                    :records="medicalHistory"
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
                            <AppIcon name="chevron-right" class="h-3.5 w-3.5" />
                        </button>
                    </template>
                </PatientHistoryCard>
            </aside>
            </div>
        </div>
    </div>
</template>
