<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import PatientSearchBar from '@/Components/Clinical/PatientSearchBar.vue';
import PatientProfileCard from '@/Components/Clinical/PatientProfileCard.vue';
import ConsultationForm from '@/Components/Clinical/ConsultationForm.vue';
import DispenseMedicineForm from '@/Components/Clinical/DispenseMedicineForm.vue';
import HistoryDetailPanel from '@/Components/Clinical/HistoryDetailPanel.vue';
import HistoryGroupCard from '@/Components/Clinical/HistoryGroupCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { useClinicalTriage } from '@/composables/useClinicalTriage';

defineOptions({ layout: ClinicStaffLayout });

const {
    searchQuery,
    isLoadingSearch,
    currentPatient,
    searchError,
    patientSuggestions,
    isSuggestingPatients,
    suggestPatients,
    selectPatientSuggestion,
    isRegistering,
    registerError,
    registeredPassword,
    registerPatient,
    medicalHistory,
    isLoadingHistory,
    formData,
    isSubmitting,
    submitError,
    submitSuccess,
    inventoryResults,
    isSearchingInventory,
    dispenseItems,
    dispenseNotes,
    isDispensing,
    dispenseError,
    dispenseSuccess,
    fetchPatientRecord,
    fetchMedicalHistory,
    addSymptomToRegion,
    removeSymptomFromRegion,
    addSymptomRegion,
    removeSymptomRegion,
    submitConsultation,
    resetForm,
    clearSearch,
    searchInventory,
    addInventoryItem,
    removeDispensedItem,
    updateDispensedQuantity,
    removeConsultationDispensedItem,
    updateConsultationDispensedQuantity,
    submitDispenseOnly,
    followUpDispenseItems,
    isSubmittingFollowUp,
    followUpError,
    followUpSuccess,
    addFollowUpItem,
    removeFollowUpItem,
    updateFollowUpQuantity,
    resetFollowUpForm,
} = useClinicalTriage();

import { computed, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { PageProps } from '@/types';
import type { MedicalHistoryRecord } from '@/types/clinical';

const page = usePage<PageProps>();

// When arriving from an Approved appointment card on the Provider Schedule
// page, auto-load the patient and remember the appointment id so it can be
// attached to the consultation on submit.
const incomingAppointmentId = ref<number | null>(null);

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

// Consultation recording and dispensing (New Consultation / Dispense Medicine
// tabs, and everything they submit) is physician territory; nurses can still
// search patients and read history via the clinical_triage permission, but
// don't get the data-entry forms.
const canConsult = computed(() =>
    (page.props.auth.permissions ?? []).includes('consultation_dispensing'),
);

// The disabled preview shown with no patient must never carry over data typed
// for a previous patient (a failed search clears the patient without clearing the form).
watch(currentPatient, (patient) => {
    if (!patient) resetForm();
});

const activeTab = ref<'consultation' | 'dispense' | 'history'>('consultation');
const selectedHistoryRecord = ref<MedicalHistoryRecord | null>(null);
const isResolvingFollowUp = ref(false);

const handleHistoryCardClick = (record: MedicalHistoryRecord): void => {
    selectedHistoryRecord.value = record;
    resetFollowUpForm();
    activeTab.value = 'history';
};

const getCsrfToken = (): string =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const handleResolveFollowUp = async (appointmentId: number): Promise<void> => {
    isResolvingFollowUp.value = true;
    try {
        await fetch(route('clinical.appointment.resolve', { id: appointmentId }), {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (currentPatient.value) await fetchMedicalHistory(currentPatient.value.id);
        activeTab.value = 'consultation';
    } finally {
        isResolvingFollowUp.value = false;
    }
};

const handleSubmitFollowUp = async (data: { symptoms: any[]; nurseRemarks: string; followUpPlan: any }): Promise<void> => {
    if (!selectedHistoryRecord.value) return;
    // Temporarily place form data so submitConsultation can use it
    formData.symptom_assessments = data.symptoms.length > 0 ? data.symptoms : [{ body_region: '', symptoms: [] }];
    formData.nurse_remarks = data.nurseRemarks;
    formData.follow_up_plan = data.followUpPlan;

    const success = await submitConsultation(selectedHistoryRecord.value.id);
    if (success && currentPatient.value) {
        await fetchMedicalHistory(currentPatient.value.id);
    }
};

const handleFetchRecord = async (): Promise<void> => {
    if (!searchQuery.value.trim()) {
        searchError.value = 'Please enter a student or employee number.';
        return;
    }
    await fetchPatientRecord(searchQuery.value);
};

const quickRegisterForm = ref({ first_name: '', last_name: '', middle_initial: '' });

const handleQuickRegister = async (): Promise<void> => {
    const success = await registerPatient({
        student_number: searchQuery.value,
        first_name: quickRegisterForm.value.first_name,
        last_name: quickRegisterForm.value.last_name,
        middle_initial: quickRegisterForm.value.middle_initial || undefined,
    });
    if (success) {
        quickRegisterForm.value = { first_name: '', last_name: '', middle_initial: '' };
    }
};

// The data-entry card scrolls internally, so reveal its top rather than the window's.
const dataEntryCard = ref<HTMLElement | null>(null);

const scrollDataEntryToTop = (): void => {
    setTimeout(() => {
        dataEntryCard.value
            ?.querySelector('[data-triage-scroll]')
            ?.scrollTo({ top: 0, behavior: 'smooth' });
    }, 100);
};

const handleSubmitConsultation = async (): Promise<void> => {
    const success = await submitConsultation(undefined, incomingAppointmentId.value ?? undefined);
    if (success) {
        scrollDataEntryToTop();
    }
};

const handleSubmitDispense = async (): Promise<void> => {
    const success = await submitDispenseOnly();
    if (success) {
        scrollDataEntryToTop();
    }
};

const handleUpdateDispenseNotes = (val: string): void => {
    dispenseNotes.value = val;
};
</script>

<template>
    <Head title="Clinical Triage" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Clinical Triage</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="space-y-4 px-4 sm:px-6 lg:px-8">
            <!-- SUCCESS / ERROR MESSAGES -->
            <div v-if="submitSuccess" class="rounded-lg bg-green-50 p-4 text-green-800">
                <p class="font-medium">Success!</p>
                <p class="text-sm">Consultation record has been submitted successfully.</p>
            </div>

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

            <!-- QUICK-REGISTRATION FALLBACK -->
            <div v-if="searchError" class="rounded-md border border-amber-200 bg-amber-50 p-4">
                <p class="text-sm text-amber-800">{{ searchError }} Register them now to continue.</p>

                <form @submit.prevent="handleQuickRegister" class="mt-3 grid gap-3 sm:grid-cols-3">
                    <input
                        v-model="quickRegisterForm.first_name"
                        type="text"
                        placeholder="First name"
                        required
                        class="rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                    <input
                        v-model="quickRegisterForm.last_name"
                        type="text"
                        placeholder="Last name"
                        required
                        class="rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                    <input
                        v-model="quickRegisterForm.middle_initial"
                        type="text"
                        maxlength="1"
                        placeholder="M.I. (optional)"
                        class="rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />

                    <div class="sm:col-span-3">
                        <PrimaryButton type="submit" :disabled="isRegistering">
                            {{ isRegistering ? 'Registering...' : 'Register & Continue' }}
                        </PrimaryButton>
                    </div>
                </form>

                <p v-if="registerError" class="mt-2 text-sm text-red-600">{{ registerError }}</p>
            </div>

            <!-- QUICK-REGISTRATION SUCCESS -->
            <div v-if="registeredPassword" class="rounded-lg bg-green-50 p-4 text-green-800">
                <p class="font-medium">Patient registered.</p>
                <p class="mt-1 text-sm">
                    Initial password: <span class="font-mono">{{ registeredPassword }}</span>
                </p>
                <p class="text-xs text-green-700">Share this with the patient now — it will not be shown again.</p>
            </div>

            <!-- PATIENT PROFILE CARD -->
            <div v-if="currentPatient">
                <PatientProfileCard :patient="currentPatient" />
            </div>

            <!-- EMPTY STATE -->
            <div v-else class="rounded-lg border-2 border-dashed border-gray-300 bg-gray-50 p-6 text-center">
                <p class="mb-2 text-lg font-medium text-gray-600">No patient selected</p>
                <p class="text-sm text-gray-500">
                    Search by name, student number, or employee number to begin clinical triage.
                </p>
            </div>

            <!-- MAIN CONTENT: Two Column Layout (same layout with or without a patient; the
                 patient-dependent cards are greyed out and inert until one is selected) -->
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-3">
                <!-- LEFT COLUMN: Actions & History -->
                <div class="space-y-4 lg:col-span-1">
                    <!-- Action Buttons -->
                    <div v-if="canConsult" :class="['rounded-lg bg-white p-6 shadow-sm', !currentPatient && 'opacity-60']">
                        <h4 class="mb-4 font-semibold text-gray-900">Actions</h4>

                        <div class="space-y-3">
                            <button
                                type="button"
                                :disabled="!currentPatient"
                                @click="activeTab = 'consultation'"
                                :class="[
                                    'inline-flex w-full items-center justify-center rounded-lg px-4 py-3 font-medium transition disabled:cursor-not-allowed',
                                    currentPatient && activeTab === 'consultation'
                                        ? 'bg-blue-600 text-white shadow-md'
                                        : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50',
                                ]"
                            >
                                <AppIcon name="stethoscope" class="mr-2 h-4 w-4" />
                                New Consultation
                            </button>

                            <button
                                type="button"
                                :disabled="!currentPatient"
                                @click="activeTab = 'dispense'"
                                :class="[
                                    'inline-flex w-full items-center justify-center rounded-lg px-4 py-3 font-medium transition disabled:cursor-not-allowed',
                                    currentPatient && activeTab === 'dispense'
                                        ? 'bg-green-600 text-white shadow-md'
                                        : 'border-2 border-gray-300 bg-white text-gray-700 hover:bg-gray-50',
                                ]"
                            >
                                <AppIcon name="pill" class="mr-2 h-4 w-4" />
                                Dispense Medicine Only
                            </button>
                        </div>
                    </div>

                    <!-- Past Medical Records -->
                    <div :class="['rounded-lg bg-white p-6 shadow-sm', !currentPatient && 'opacity-60']">
                        <h4 class="mb-4 font-semibold text-gray-900">Patient History</h4>

                        <div v-if="!currentPatient" class="text-center text-gray-500">
                            <p class="text-sm">Select a patient to view their history.</p>
                        </div>

                        <div v-else-if="isLoadingHistory" class="text-center text-gray-500">
                            <p>Loading history...</p>
                        </div>

                        <div v-else-if="medicalHistory.length === 0" class="text-center text-gray-500">
                            <p class="text-sm">No medical history records found.</p>
                        </div>

                        <div v-else class="max-h-96 space-y-3 overflow-y-auto">
                            <HistoryGroupCard
                                v-for="record in medicalHistory"
                                :key="record.id"
                                :record="record"
                                @click="handleHistoryCardClick"
                            />
                        </div>
                    </div>
                </div>

                <!-- RIGHT COLUMN: Consultation Form OR Dispense Form -->
                <div v-if="canConsult" :class="['lg:col-span-2', currentPatient && 'lg:sticky lg:top-6 lg:self-start']">
                    <div ref="dataEntryCard" :class="['flex flex-col rounded-lg bg-white p-6 shadow-sm', currentPatient && 'lg:max-h-[calc(100vh-8rem)]']">
                        <!-- No patient: read-only preview of the form so staff can see what triage
                             captures. A disabled fieldset blocks every input and button (submit
                             included) while the card can still scroll; it is never populated. -->
                        <fieldset
                            v-if="!currentPatient"
                            disabled
                            aria-disabled="true"
                            class="flex min-h-0 min-w-0 flex-1 select-none flex-col border-0 p-0 opacity-60"
                        >
                            <ConsultationForm :form-data="formData" />
                        </fieldset>

                        <!-- Consultation Tab -->
                        <ConsultationForm
                            v-else-if="activeTab === 'consultation'"
                            :form-data="formData"
                            :is-submitting="isSubmitting"
                            :error="submitError"
                            :success="submitSuccess"
                            :inventory-results="inventoryResults"
                            :is-searching-inventory="isSearchingInventory"
                            @add-symptom="(idx, symptom) => addSymptomToRegion(idx, symptom)"
                            @remove-symptom="(regionIdx, symptomIdx) => removeSymptomFromRegion(regionIdx, symptomIdx)"
                            @add-region="addSymptomRegion"
                            @remove-region="(idx) => removeSymptomRegion(idx)"
                            @submit="handleSubmitConsultation"
                            @search-inventory="searchInventory"
                            @add-dispense-item="(item) => addInventoryItem(item, 'consultation')"
                            @remove-dispense-item="removeConsultationDispensedItem"
                            @update-dispense-qty="updateConsultationDispensedQuantity"
                        />

                        <!-- History Detail Tab -->
                        <HistoryDetailPanel
                            v-else-if="activeTab === 'history' && selectedHistoryRecord"
                            :record="selectedHistoryRecord"
                            :is-resolving-follow-up="isResolvingFollowUp"
                            :inventory-results="inventoryResults"
                            :is-searching-inventory="isSearchingInventory"
                            :follow-up-dispense-items="followUpDispenseItems"
                            :is-submitting-follow-up="isSubmittingFollowUp"
                            :follow-up-error="followUpError"
                            :follow-up-success="followUpSuccess"
                            @close="activeTab = 'consultation'"
                            @resolve="handleResolveFollowUp"
                            @search-inventory="searchInventory"
                            @add-follow-up-item="addFollowUpItem"
                            @remove-follow-up-item="removeFollowUpItem"
                            @update-follow-up-qty="updateFollowUpQuantity"
                            @submit-follow-up="handleSubmitFollowUp"
                        />

                        <!-- Dispense Only Tab -->
                        <DispenseMedicineForm
                            v-else-if="activeTab === 'dispense'"
                            :dispensed-items="dispenseItems"
                            :notes="dispenseNotes"
                            :inventory-results="inventoryResults"
                            :is-searching-inventory="isSearchingInventory"
                            :is-dispensing="isDispensing"
                            :error="dispenseError"
                            :success="dispenseSuccess"
                            @search-inventory="searchInventory"
                            @add-item="(item) => addInventoryItem(item, 'standalone')"
                            @remove-item="removeDispensedItem"
                            @update-qty="updateDispensedQuantity"
                            @update-notes="handleUpdateDispenseNotes"
                            @submit="handleSubmitDispense"
                        />
                    </div>
                </div>

                <!-- Triage-only viewers (e.g. nurses) can search and review history, but
                     recording a consultation or dispensing medicine is physician-only. -->
                <div v-else class="rounded-lg border-2 border-dashed border-gray-300 bg-gray-50 p-12 text-center lg:col-span-2">
                    <p class="mb-2 text-lg font-medium text-gray-600">Consultation & dispensing not available</p>
                    <p class="text-sm text-gray-500">
                        Recording a consultation and dispensing medicine requires physician access.
                        Use the patient history on the left to review past visits.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
