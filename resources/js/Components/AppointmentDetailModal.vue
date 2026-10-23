<script setup lang="ts">
import { ref, watch } from 'vue';
import ConsultationForm from '@/Components/Clinical/ConsultationForm.vue';
import DispenseMedicineForm from '@/Components/Clinical/DispenseMedicineForm.vue';
import HistoryDetailPanel from '@/Components/Clinical/HistoryDetailPanel.vue';
import HistoryGroupCard from '@/Components/Clinical/HistoryGroupCard.vue';
import { useClinicalTriage } from '@/composables/useClinicalTriage';
import type { BodyRegion, CatalogSymptom, MedicalHistoryRecord } from '@/types/clinical';
import type { ScheduledAppointment } from '@/types/schedule';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';

type FollowUpFormData = {
    symptoms: Array<{ body_region: string; symptoms: CatalogSymptom[] }>;
    nurseRemarks: string;
    followUpPlan: { requires_follow_up: boolean; preferred_date?: string; preferred_time?: string; reason?: string };
};

const props = defineProps<{
    isOpen: boolean;
    appointment: ScheduledAppointment | null;
    bodyRegions: BodyRegion[];
    specialty?: 'physician' | 'dentist';
}>();

const emit = defineEmits<{ (e: 'close'): void }>();

type Tab = 'records' | 'consultation' | 'dispense';
const activeTab = ref<Tab>('records');
const selectedHistoryRecord = ref<MedicalHistoryRecord | null>(null);
const isResolvingFollowUp = ref(false);

const {
    currentPatient,
    isLoadingSearch,
    searchError,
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
} = useClinicalTriage(props.bodyRegions);

watch(
    () => props.isOpen,
    async (open) => {
        if (!open) {
            clearSearch();
            activeTab.value = 'records';
            selectedHistoryRecord.value = null;
            return;
        }
        if (!props.appointment) return;
        await fetchPatientRecord(props.appointment.student_number);
        if (currentPatient.value) {
            await fetchMedicalHistory(currentPatient.value.id);
        }
    },
);

function handleHistoryCardClick(record: MedicalHistoryRecord): void {
    selectedHistoryRecord.value = record;
    resetFollowUpForm();
}

const getCsrfToken = (): string =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function handleResolveFollowUp(appointmentId: number): Promise<void> {
    isResolvingFollowUp.value = true;
    try {
        await fetch(route('clinical.appointment.resolve', { id: appointmentId }), {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': getCsrfToken(),
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (currentPatient.value) await fetchMedicalHistory(currentPatient.value.id);
        selectedHistoryRecord.value = null;
    } finally {
        isResolvingFollowUp.value = false;
    }
}

async function handleSubmitFollowUp(data: FollowUpFormData): Promise<void> {
    if (!selectedHistoryRecord.value) return;
    formData.symptom_assessments = data.symptoms.length > 0
        ? data.symptoms
        : [{ body_region: '', symptoms: [] }];
    formData.nurse_remarks = data.nurseRemarks;
    formData.follow_up_plan = data.followUpPlan;
    const success = await submitConsultation(selectedHistoryRecord.value.id);
    if (success && currentPatient.value) {
        await fetchMedicalHistory(currentPatient.value.id);
        selectedHistoryRecord.value = null;
    }
}

async function handleSubmitConsultation(): Promise<void> {
    const parentId = props.appointment?.id ?? undefined;
    await submitConsultation(parentId);
}

async function handleSubmitDispense(): Promise<void> {
    await submitDispenseOnly();
}

function handleUpdateDispenseNotes(val: string): void {
    dispenseNotes.value = val;
}

function formatDateTime(iso: string): string {
    const normalized = iso.includes('T') ? iso.replace('T', ' ').slice(0, 19) : iso.slice(0, 19);
    const [datePart, timePart = '00:00:00'] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute] = timePart.split(':').map(Number);
    const d = new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0);
    return d.toLocaleDateString('en-US', {
        weekday: 'short', month: 'short', day: 'numeric', year: 'numeric',
    }) + ' · ' + d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
}
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isOpen && appointment"
                class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 px-4 py-8"
                @click.self="emit('close')"
            >
                <Transition
                    enter-active-class="transition ease-out duration-200"
                    enter-from-class="opacity-0 scale-95 translate-y-2"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                    leave-active-class="transition ease-in duration-150"
                    leave-from-class="opacity-100 scale-100 translate-y-0"
                    leave-to-class="opacity-0 scale-95 translate-y-2"
                    appear
                >
                    <div class="w-full max-w-5xl rounded-lg bg-white shadow-2xl">
                        <!-- Modal Header -->
                        <div class="flex items-start justify-between border-b border-slate-200 px-6 py-5">
                            <div>
                                <div class="flex items-center gap-3">
                                    <h2 class="text-lg font-bold text-slate-900">{{ appointment.full_name }}</h2>
                                    <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-brand-700">
                                        Approved
                                    </span>
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                                        {{ appointmentTypeLabel(appointment.appointment_type) }}
                                    </span>
                                </div>
                                <p class="mt-0.5 text-sm text-slate-500">
                                    {{ appointment.id_number }} · {{ appointment.clinic_branch }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-400">
                                    {{ formatDateTime(appointment.scheduled_at) }}
                                </p>
                                <p v-if="appointment.reason" class="mt-1 text-sm text-slate-600">
                                    <span class="font-medium">Reason:</span> {{ appointment.reason }}
                                </p>
                            </div>

                            <button
                                type="button"
                                class="ml-4 rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                                @click="emit('close')"
                            >
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Loading patient state -->
                        <div v-if="isLoadingSearch" class="flex items-center justify-center gap-3 px-6 py-10 text-slate-500">
                            <svg class="h-5 w-5 animate-spin text-blue-500" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                            </svg>
                            <span class="text-sm">Loading patient record…</span>
                        </div>

                        <div v-else-if="searchError" class="px-6 py-10 text-center">
                            <p class="text-sm text-red-600">{{ searchError }}</p>
                            <p class="mt-1 text-xs text-slate-500">Could not load patient record for this appointment.</p>
                        </div>

                        <div v-else-if="currentPatient" class="flex flex-col">
                            <!-- Dentist: no clinical data -->
                            <div v-if="props.specialty === 'dentist'" class="px-6 py-10 text-center">
                                <p class="text-sm font-medium text-slate-500">No data to show</p>
                            </div>

                            <!-- Physician: full tabs -->
                            <template v-else>
                            <!-- Tabs -->
                            <div class="flex border-b border-slate-200 px-6">
                                <button
                                    v-for="tab in ([
                                        { key: 'records', label: 'Past Records' },
                                        { key: 'consultation', label: 'New Consultation' },
                                        { key: 'dispense', label: 'Dispense Medicine' },
                                    ] as const)"
                                    :key="tab.key"
                                    type="button"
                                    class="mr-1 border-b-2 px-4 py-3 text-sm font-medium transition"
                                    :class="
                                        activeTab === tab.key
                                            ? 'border-brand-700 text-brand-700'
                                            : 'border-transparent text-slate-500 hover:text-slate-700'
                                    "
                                    @click="activeTab = tab.key"
                                >
                                    {{ tab.label }}
                                </button>
                            </div>

                            <!-- Tab content -->
                            <div class="max-h-[70vh] overflow-y-auto px-6 py-6">
                                <!-- Past Records Tab -->
                                <div v-if="activeTab === 'records'">
                                    <div v-if="isLoadingHistory" class="py-8 text-center text-sm text-slate-500">
                                        Loading history…
                                    </div>
                                    <div v-else-if="!selectedHistoryRecord">
                                        <div v-if="medicalHistory.length === 0" class="rounded-lg border border-dashed border-slate-200 py-10 text-center text-sm text-slate-500">
                                            No medical history records found.
                                        </div>
                                        <div v-else class="space-y-3">
                                            <HistoryGroupCard
                                                v-for="record in medicalHistory"
                                                :key="record.id"
                                                :record="record"
                                                @click="handleHistoryCardClick"
                                            />
                                        </div>
                                    </div>
                                    <div v-else>
                                        <button
                                            type="button"
                                            class="mb-4 flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-700"
                                            @click="selectedHistoryRecord = null"
                                        >
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                                            </svg>
                                            Back to history
                                        </button>
                                        <HistoryDetailPanel
                                            :record="selectedHistoryRecord"
                                            :body-regions="bodyRegions"
                                            :is-resolving-follow-up="isResolvingFollowUp"
                                            :inventory-results="inventoryResults"
                                            :is-searching-inventory="isSearchingInventory"
                                            :follow-up-dispense-items="followUpDispenseItems"
                                            :is-submitting-follow-up="isSubmittingFollowUp"
                                            :follow-up-error="followUpError"
                                            :follow-up-success="followUpSuccess"
                                            @close="selectedHistoryRecord = null"
                                            @resolve="handleResolveFollowUp"
                                            @search-inventory="searchInventory"
                                            @add-follow-up-item="addFollowUpItem"
                                            @remove-follow-up-item="removeFollowUpItem"
                                            @update-follow-up-qty="updateFollowUpQuantity"
                                            @submit-follow-up="handleSubmitFollowUp"
                                        />
                                    </div>
                                </div>

                                <!-- New Consultation Tab -->
                                <div v-else-if="activeTab === 'consultation'">
                                    <ConsultationForm
                                        :form-data="formData"
                                        :body-regions="bodyRegions"
                                        :is-submitting="isSubmitting"
                                        :error="submitError"
                                        :success="submitSuccess"
                                        :inventory-results="inventoryResults"
                                        :is-searching-inventory="isSearchingInventory"
                                        @add-symptom="(idx, symptom) => addSymptomToRegion(idx, symptom)"
                                        @remove-symptom="(regionIdx, symptomId) => removeSymptomFromRegion(regionIdx, symptomId)"
                                        @add-region="addSymptomRegion"
                                        @remove-region="(idx) => removeSymptomRegion(idx)"
                                        @submit="handleSubmitConsultation"
                                        @search-inventory="searchInventory"
                                        @add-dispense-item="(item) => addInventoryItem(item, 'consultation')"
                                        @remove-dispense-item="removeConsultationDispensedItem"
                                        @update-dispense-qty="updateConsultationDispensedQuantity"
                                    />
                                </div>

                                <!-- Dispense Medicine Tab -->
                                <div v-else-if="activeTab === 'dispense'">
                                    <DispenseMedicineForm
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
                            </template>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>
