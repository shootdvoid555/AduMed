<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import PatientProfileCard from '@/Components/Clinical/PatientProfileCard.vue';
import PastRecordCard from '@/Components/Clinical/PastRecordCard.vue';
import ConsultationForm from '@/Components/Clinical/ConsultationForm.vue';
import { useClinicalTriage } from '@/composables/useClinicalTriage';
import { usePage } from '@inertiajs/vue3';
import type { PageProps } from '@/types';

const page = usePage<PageProps>();
const {
    searchQuery,
    isLoadingSearch,
    currentPatient,
    searchError,
    medicalHistory,
    isLoadingHistory,
    formData,
    isSubmitting,
    submitError,
    submitSuccess,
    fetchPatientRecord,
    addSymptomToRegion,
    removeSymptomFromRegion,
    addSymptomRegion,
    removeSymptomRegion,
    submitConsultation,
    clearSearch
} = useClinicalTriage();

const activeTab = ref<'consultation' | 'dispense'>('consultation');

const navigationItems = computed(() => [
    {
        label: 'Overview',
        href: route('dashboard'),
        active: route().current('dashboard'),
    },
    {
        label: 'Clinical Triage',
        href: route('clinical.triage.index'),
        active: route().current('clinical.triage.index'),
    },
    {
        label: 'Clinic Master Schedule',
        href: route('clinic.master.schedule'),
        active: route().current('clinic.master.schedule'),
    },
]);

const userName = computed(() => page.props.auth.user.name);
const userMeta = computed(() => page.props.auth.user.email);

const handleDispenseMedicineOnly = (): void => {
    // Phase 2 stub
    alert('Dispense Medicine Only functionality coming in Phase 2');
};

const handleFetchRecord = async (): Promise<void> => {
    if (!searchQuery.value.trim()) {
        searchError.value = 'Please enter a student/employee ID.';
        return;
    }
    await fetchPatientRecord(searchQuery.value);
};

const handleSearch = async (event: KeyboardEvent): Promise<void> => {
    if (event.key === 'Enter') {
        await handleFetchRecord();
    }
};

const handleSubmitConsultation = async (): Promise<void> => {
    const success = await submitConsultation();
    if (success) {
        // Scroll to success message
        setTimeout(() => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }, 100);
    }
};
</script>

<template>
    <Head title="Clinical Triage" />

    <ClinicPortalLayout
        brand-title="ADU Dental Clinic"
        brand-tagline="Clinic Staff"
        :home-href="route('dashboard')"
        :navigation-items="navigationItems"
        :user-name="userName"
        :user-meta="userMeta"
        :profile-href="route('profile.edit')"
        :logout-href="route('logout')"
        access-label="Staff Access"
    >
        <div class="bg-white">
            <div class="px-4 py-6 sm:px-6 lg:px-8">
                <h1 class="mt-1 text-[28px] font-black tracking-tight text-[#18181B]">Clinical Triage</h1>
            </div>
        </div>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-8 px-4 sm:px-6 lg:px-8">
                <!-- SUCCESS/ERROR MESSAGES -->
                <div v-if="submitSuccess" class="rounded-lg bg-green-50 p-4 text-green-800">
                    <p class="font-medium">Success!</p>
                    <p class="text-sm">Consultation record has been submitted successfully.</p>
                </div>

                <!-- 01 PATIENT SEARCH -->
                <div class="rounded-lg bg-white p-6 shadow-sm">
                    <h3 class="mb-6 text-sm font-bold uppercase tracking-wide text-gray-900">
                        <span class="text-blue-600">01</span> Enter Adamson ID
                    </h3>

                    <!-- Search Bar -->
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <div class="relative flex-1">
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Search student/employee ID..."
                                @keyup="handleSearch"
                                class="w-full rounded-md border border-gray-300 px-4 py-2 pl-10 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            />
                            <!-- Magnifying Glass Icon -->
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">
                                🔍
                            </span>
                        </div>

                        <button
                            v-if="currentPatient"
                            type="button"
                            @click="clearSearch"
                            class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50"
                        >
                            Clear
                        </button>

                        <PrimaryButton
                            type="button"
                            :disabled="isLoadingSearch"
                            @click="handleFetchRecord"
                        >
                            {{ isLoadingSearch ? 'Fetching...' : 'Fetch Record' }}
                        </PrimaryButton>
                    </div>

                    <!-- Error Message -->
                    <p v-if="searchError" class="mt-3 text-sm text-red-600">
                        {{ searchError }}
                    </p>
                </div>

                <!-- PATIENT PROFILE CARD -->
                <div v-if="currentPatient">
                    <PatientProfileCard :patient="currentPatient" />
                </div>

                <!-- MAIN CONTENT: Two Column Layout -->
                <div v-if="currentPatient" class="grid grid-cols-1 gap-8 lg:grid-cols-3">
                    <!-- LEFT COLUMN: Actions & History -->
                    <div class="lg:col-span-1 space-y-6">
                        <!-- Action Buttons -->
                        <div class="rounded-lg bg-white p-6 shadow-sm">
                            <h4 class="mb-4 font-semibold text-gray-900">Actions</h4>

                            <div class="space-y-3">
                                <!-- Start New Consultation -->
                                <button
                                    type="button"
                                    @click="activeTab = 'consultation'"
                                    :class="[
                                        'w-full rounded-lg px-4 py-3 font-medium transition',
                                        activeTab === 'consultation'
                                            ? 'bg-blue-600 text-white shadow-md'
                                            : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50',
                                    ]"
                                >
                                    Start New Consultation
                                </button>

                                <!-- Dispense Medicine Only (Phase 2) -->
                                <button
                                    type="button"
                                    @click="handleDispenseMedicineOnly"
                                    class="w-full rounded-lg border-2 border-gray-300 bg-white px-4 py-3 font-medium text-gray-700 transition hover:bg-gray-50"
                                >
                                    Dispense Medicine Only
                                </button>
                            </div>
                        </div>

                        <!-- Past Medical Records -->
                        <div class="rounded-lg bg-white p-6 shadow-sm">
                            <h4 class="mb-4 font-semibold text-gray-900">Patient History</h4>

                            <div v-if="isLoadingHistory" class="text-center text-gray-500">
                                <p>Loading history...</p>
                            </div>

                            <div v-else-if="medicalHistory.length === 0" class="text-center text-gray-500">
                                <p class="text-sm">No medical history records found.</p>
                            </div>

                            <div v-else class="space-y-3 max-h-96 overflow-y-auto">
                                <PastRecordCard
                                    v-for="record in medicalHistory"
                                    :key="record.id"
                                    :record="record"
                                />
                            </div>
                        </div>
                    </div>
                    <!-- RIGHT COLUMN: Consultation Form -->
                    <div class="lg:col-span-2">
                        <div class="rounded-lg bg-white p-6 shadow-sm">
                            <ConsultationForm
                                :form-data="formData"
                                :is-submitting="isSubmitting"
                                :error="submitError"
                                :success="submitSuccess"
                                @add-symptom="(idx, symptom) => addSymptomToRegion(idx, symptom)"
                                @remove-symptom="(regionIdx, symptomIdx) => removeSymptomFromRegion(regionIdx, symptomIdx)"
                                @add-region="addSymptomRegion"
                                @remove-region="(idx) => removeSymptomRegion(idx)"
                                @submit="handleSubmitConsultation"
                            />
                        </div>
                    </div>
                </div>

                <!-- EMPTY STATE: No Patient Selected -->
                <div v-if="!currentPatient" class="rounded-lg border-2 border-dashed border-gray-300 bg-gray-50 p-12 text-center">
                    <p class="mb-2 text-lg font-medium text-gray-600">
                        No patient selected
                    </p>
                    <p class="text-sm text-gray-500">
                        Enter a student/employee ID and click "Fetch Record" to begin clinical triage.
                    </p>
                </div>
            </div>
        </div>
    </ClinicPortalLayout>
</template>