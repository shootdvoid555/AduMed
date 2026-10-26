<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import ConsultationForm from '@/Components/Clinical/ConsultationForm.vue';
import DispenseMedicineForm from '@/Components/Clinical/DispenseMedicineForm.vue';
import HistoryDetailPanel from '@/Components/Clinical/HistoryDetailPanel.vue';
import PatientHistoryCard from '@/Components/Clinical/PatientHistoryCard.vue';
import PatientProfileCard from '@/Components/Clinical/PatientProfileCard.vue';
import PatientSearchBar from '@/Components/Clinical/PatientSearchBar.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useClinicalTriage } from '@/composables/useClinicalTriage';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import type { BodyRegion } from '@/types/clinical';
import { Head } from '@inertiajs/vue3';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{ bodyRegions: BodyRegion[] }>();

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
    justRegistered,
    quickRegisterActivationEmail,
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
} = useClinicalTriage(props.bodyRegions);

import type { PageProps } from '@/types';
import type { MedicalHistoryRecord } from '@/types/clinical';
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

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

const canDispense = computed(() => {
    const permissions = page.props.auth.permissions ?? [];
    return (
        permissions.includes('dispensing') ||
        permissions.includes('consultation_dispensing')
    );
});

// The disabled preview shown with no patient must never carry over data typed
// for a previous patient (a failed search clears the patient without clearing the form).
watch(currentPatient, (patient) => {
    if (!patient) resetForm();
});

const activeTab = ref<'consultation' | 'dispense' | 'history'>(
    canConsult.value ? 'consultation' : 'dispense',
);
const selectedHistoryRecord = ref<MedicalHistoryRecord | null>(null);

const handleHistoryCardClick = (record: MedicalHistoryRecord): void => {
    selectedHistoryRecord.value = record;
    activeTab.value = 'history';
};

const handleFetchRecord = async (): Promise<void> => {
    if (!searchQuery.value.trim()) {
        searchError.value = 'Please enter a student or employee number.';
        return;
    }
    await fetchPatientRecord(searchQuery.value);
};

const quickRegisterForm = ref({
    first_name: '',
    last_name: '',
    middle_initial: '',
});

const handleQuickRegister = async (): Promise<void> => {
    const success = await registerPatient({
        student_number: searchQuery.value,
        first_name: quickRegisterForm.value.first_name,
        last_name: quickRegisterForm.value.last_name,
        middle_initial: quickRegisterForm.value.middle_initial || undefined,
    });
    if (success) {
        quickRegisterForm.value = {
            first_name: '',
            last_name: '',
            middle_initial: '',
        };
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
    const success = await submitConsultation(
        undefined,
        incomingAppointmentId.value ?? undefined,
    );
    if (success) {
        if (currentPatient.value)
            await fetchMedicalHistory(currentPatient.value.id);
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
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            Clinical Triage
        </h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="space-y-4">
            <!-- SUCCESS / ERROR MESSAGES -->
            <div
                v-if="submitSuccess"
                class="rounded-lg bg-green-50 p-4 text-green-800"
            >
                <p class="font-medium">Success!</p>
                <p class="text-sm">
                    Consultation record has been submitted successfully.
                </p>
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
            <div
                v-if="searchError"
                class="rounded-md border border-amber-200 bg-amber-50 p-4"
            >
                <p class="text-sm text-amber-800">
                    {{ searchError }} Register them now to continue.
                </p>

                <form
                    @submit.prevent="handleQuickRegister"
                    class="mt-3 grid gap-3 sm:grid-cols-3"
                >
                    <input
                        v-model="quickRegisterForm.first_name"
                        type="text"
                        placeholder="First name"
                        required
                        class="rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                    />
                    <input
                        v-model="quickRegisterForm.last_name"
                        type="text"
                        placeholder="Last name"
                        required
                        class="rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                    />
                    <input
                        v-model="quickRegisterForm.middle_initial"
                        type="text"
                        maxlength="1"
                        placeholder="M.I. (optional)"
                        class="rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                    />

                    <div class="sm:col-span-3">
                        <PrimaryButton type="submit" :disabled="isRegistering">
                            {{
                                isRegistering
                                    ? 'Registering...'
                                    : 'Register & Continue'
                            }}
                        </PrimaryButton>
                    </div>
                </form>

                <p v-if="registerError" class="mt-2 text-sm text-red-600">
                    {{ registerError }}
                </p>
            </div>

            <!-- QUICK-REGISTRATION SUCCESS -->
            <div
                v-if="justRegistered"
                class="rounded-lg bg-green-50 p-4 text-green-800"
            >
                <p class="font-medium">
                    Patient registered — you can continue with their visit.
                </p>
                <!-- "Sent" means the email service accepted it, not that it arrived. -->
                <p
                    v-if="quickRegisterActivationEmail === 'sent'"
                    class="mt-1 text-xs text-green-700"
                >
                    The activation email has been handed to the email service
                    for the address given. If it doesn't arrive, send it again
                    from Patient Management.
                </p>
                <p
                    v-else-if="quickRegisterActivationEmail === 'failed'"
                    class="mt-1 text-xs text-amber-700"
                >
                    The activation email couldn't be sent right now. Send it
                    again from Patient Management in a few minutes.
                </p>
                <p
                    v-else-if="quickRegisterActivationEmail === 'no-email'"
                    class="mt-1 text-xs text-green-700"
                >
                    No activation email was sent: no email address was given.
                    Their portal account stays pending until staff add one and
                    send an activation link from Patient Management.
                </p>
                <p v-else class="mt-1 text-xs text-green-700">
                    Their portal account is pending activation. Staff can send
                    an activation link from Patient Management once an email is
                    on file.
                </p>
            </div>

            <!-- PATIENT PROFILE CARD -->
            <div v-if="currentPatient">
                <PatientProfileCard :patient="currentPatient" />
            </div>

            <!-- EMPTY STATE -->
            <div
                v-else
                class="rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 p-6 text-center"
            >
                <p class="mb-2 text-lg font-medium text-slate-600">
                    No patient selected
                </p>
                <p class="text-sm text-slate-500">
                    Search by name, student number, or employee number to begin
                    clinical triage.
                </p>
            </div>

            <!-- MAIN CONTENT: Two Column Layout (same layout with or without a patient; the
                 patient-dependent cards are greyed out and inert until one is selected) -->
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-3">
                <!-- LEFT COLUMN: Actions & History -->
                <div class="space-y-4 lg:col-span-1">
                    <!-- Action Buttons -->
                    <div
                        v-if="canConsult || canDispense"
                        :class="[
                            'rounded-lg bg-white p-6 shadow-sm',
                            !currentPatient && 'opacity-60',
                        ]"
                    >
                        <h4 class="mb-4 font-semibold text-slate-900">
                            Actions
                        </h4>

                        <div class="space-y-3">
                            <button
                                v-if="canConsult"
                                type="button"
                                :disabled="!currentPatient"
                                @click="activeTab = 'consultation'"
                                :class="[
                                    'inline-flex w-full items-center justify-center rounded-lg px-4 py-3 font-medium transition disabled:cursor-not-allowed',
                                    currentPatient &&
                                    activeTab === 'consultation'
                                        ? 'bg-brand-700 text-white shadow-md'
                                        : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                <AppIcon
                                    name="stethoscope"
                                    class="mr-2 h-4 w-4"
                                />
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
                                        : 'border-2 border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                <AppIcon name="pill" class="mr-2 h-4 w-4" />
                                Dispense Medicine
                            </button>
                        </div>
                    </div>

                    <!-- Past Medical Records -->
                    <PatientHistoryCard
                        :has-patient="!!currentPatient"
                        :is-loading="isLoadingHistory"
                        :records="medicalHistory"
                        @select="handleHistoryCardClick"
                    />
                </div>

                <!-- RIGHT COLUMN: Consultation Form OR Dispense Form -->
                <div
                    v-if="canConsult || canDispense"
                    :class="[
                        'lg:col-span-2',
                        currentPatient && 'lg:sticky lg:top-6 lg:self-start',
                    ]"
                >
                    <div
                        ref="dataEntryCard"
                        :class="[
                            'flex flex-col rounded-lg bg-white p-6 shadow-sm',
                            currentPatient && 'lg:max-h-[calc(100vh-8rem)]',
                        ]"
                    >
                        <!-- No patient: read-only preview of the form so staff can see what triage
                             captures. A disabled fieldset blocks every input and button (submit
                             included) while the card can still scroll; it is never populated. -->
                        <fieldset
                            v-if="!currentPatient"
                            disabled
                            aria-disabled="true"
                            class="flex min-h-0 min-w-0 flex-1 select-none flex-col border-0 p-0 opacity-60"
                        >
                            <ConsultationForm
                                :form-data="formData"
                                :body-regions="bodyRegions"
                            />
                        </fieldset>

                        <!-- Consultation Tab -->
                        <ConsultationForm
                            v-else-if="
                                activeTab === 'consultation' && canConsult
                            "
                            :form-data="formData"
                            :body-regions="bodyRegions"
                            :patient-name="currentPatient?.user.name"
                            :is-submitting="isSubmitting"
                            :error="submitError"
                            :success="submitSuccess"
                            :inventory-results="inventoryResults"
                            :is-searching-inventory="isSearchingInventory"
                            @add-symptom="
                                (idx, symptom) =>
                                    addSymptomToRegion(idx, symptom)
                            "
                            @remove-symptom="
                                (regionIdx, symptomId) =>
                                    removeSymptomFromRegion(
                                        regionIdx,
                                        symptomId,
                                    )
                            "
                            @add-region="addSymptomRegion"
                            @remove-region="(idx) => removeSymptomRegion(idx)"
                            @submit="handleSubmitConsultation"
                            @search-inventory="searchInventory"
                            @add-dispense-item="
                                (item) => addInventoryItem(item, 'consultation')
                            "
                            @remove-dispense-item="
                                removeConsultationDispensedItem
                            "
                            @update-dispense-qty="
                                updateConsultationDispensedQuantity
                            "
                        />

                        <!-- History Detail Tab -->
                        <HistoryDetailPanel
                            v-else-if="
                                activeTab === 'history' && selectedHistoryRecord
                            "
                            :record="selectedHistoryRecord"
                            :body-regions="bodyRegions"
                            @close="activeTab = 'consultation'"
                        />

                        <!-- Dispense Only Tab -->
                        <DispenseMedicineForm
                            v-else-if="activeTab === 'dispense'"
                            :patient-name="currentPatient?.user.name"
                            :dispensed-items="dispenseItems"
                            :notes="dispenseNotes"
                            :inventory-results="inventoryResults"
                            :is-searching-inventory="isSearchingInventory"
                            :is-dispensing="isDispensing"
                            :error="dispenseError"
                            :success="dispenseSuccess"
                            @search-inventory="searchInventory"
                            @add-item="
                                (item) => addInventoryItem(item, 'standalone')
                            "
                            @remove-item="removeDispensedItem"
                            @update-qty="updateDispensedQuantity"
                            @update-notes="handleUpdateDispenseNotes"
                            @submit="handleSubmitDispense"
                        />
                    </div>
                </div>

                <!-- Triage-only viewers (e.g. nurses) can search and review history, but
                     recording a consultation or dispensing medicine is physician-only. -->
                <div
                    v-else
                    class="rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 p-12 text-center lg:col-span-2"
                >
                    <p class="mb-2 text-lg font-medium text-slate-600">
                        Consultation & dispensing not available
                    </p>
                    <p class="text-sm text-slate-500">
                        Recording a consultation and dispensing medicine
                        requires physician access. Use the patient history on
                        the left to review past visits.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
