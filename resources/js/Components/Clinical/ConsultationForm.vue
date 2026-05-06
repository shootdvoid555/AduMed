<script setup lang="ts">
import { ref } from 'vue';
import type { ConsultationFormData, DynamicSymptomInput } from '@/types/clinical';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

interface Props {
    formData: ConsultationFormData;
    isSubmitting?: boolean;
    error?: string;
    success?: boolean;
}

interface Emits {
    (e: 'add-symptom', regionIndex: number, symptom: string): void;
    (e: 'remove-symptom', regionIndex: number, symptomIndex: number): void;
    (e: 'add-region'): void;
    (e: 'remove-region', regionIndex: number): void;
    (e: 'submit'): void;
}

withDefaults(defineProps<Props>(), {
    isSubmitting: false,
    error: '',
    success: false,
});

// Local state for symptom input fields
const symptomInputs = ref<Record<number, string>>({});

const bodyRegionOptions = [
    'Head',
    'Neck',
    'Chest',
    'Back',
    'Left Arm',
    'Right Arm',
    'Left Hand',
    'Right Hand',
    'Abdomen',
    'Left Leg',
    'Right Leg',
    'Left Foot',
    'Right Foot',
    'Other',
];

const timeOptions = [
    '08:00',
    '09:00',
    '10:00',
    '11:00',
    '12:00',
    '14:00',
    '15:00',
    '16:00',
    '17:00',
];

const getSymptomInput = (regionIndex: number): string => {
    return symptomInputs.value[regionIndex] || '';
};

const setSymptomInput = (regionIndex: number, value: string): void => {
    symptomInputs.value[regionIndex] = value;
};

const handleAddSymptom = (regionIndex: number): void => {
    const symptom = getSymptomInput(regionIndex);
    if (symptom.trim()) {
        emit('add-symptom', regionIndex, symptom);
        setSymptomInput(regionIndex, '');
    }
};

const emit = defineEmits<Emits>();
</script>

<template>
    <form @submit.prevent="$emit('submit')" class="space-y-8">
        <!-- 02 CLINICAL DATA ENTRY Header -->
        <div class="border-b border-gray-200 pb-4">
            <h3 class="text-sm font-bold uppercase tracking-wide text-gray-900">
                <span class="text-blue-600">02</span> Clinical Data Entry
            </h3>
        </div>

        <!-- Vitals Sub-section -->
        <div class="space-y-4">
            <h4 class="font-semibold text-gray-800">Vitals</h4>

            <div class="grid grid-cols-2 gap-4">
                <!-- Blood Pressure -->
                <div>
                    <label for="blood-pressure" class="block text-sm font-medium text-gray-700">
                        Blood Pressure <span class="text-gray-500">(Optional)</span>
                    </label>
                    <div class="relative mt-1">
                        <input
                            id="blood-pressure"
                            v-model="formData.vitals.blood_pressure"
                            type="text"
                            placeholder="e.g., 120/80"
                            class="w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        />
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-500">
                            mmHg
                        </span>
                    </div>
                </div>

                <!-- Temperature -->
                <div>
                    <label for="temperature" class="block text-sm font-medium text-gray-700">
                        Temperature <span class="text-gray-500">(Optional)</span>
                    </label>
                    <div class="relative mt-1">
                        <input
                            id="temperature"
                            v-model.number="formData.vitals.temperature"
                            type="number"
                            step="0.1"
                            placeholder="e.g., 36.5"
                            class="w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        />
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-500">
                            °C
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Symptom Assessment Sub-section -->
        <div class="space-y-4">
            <h4 class="font-semibold text-gray-800">Symptom Assessment</h4>

            <div v-for="(region, regionIndex) in formData.symptom_assessments" :key="regionIndex" class="space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
                <!-- Body Region Dropdown -->
                <div>
                    <label :for="`body-region-${regionIndex}`" class="block text-sm font-medium text-gray-700">
                        Body Region
                    </label>
                    <select
                        :id="`body-region-${regionIndex}`"
                        v-model="region.body_region"
                        class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    >
                        <option value="">Select a region...</option>
                        <option v-for="opt in bodyRegionOptions" :key="opt" :value="opt">
                            {{ opt }}
                        </option>
                    </select>
                </div>

                <!-- Symptoms Input & List -->
                <div>
                    <label :for="`symptoms-input-${regionIndex}`" class="block text-sm font-medium text-gray-700">
                        Specific Symptoms
                    </label>
                    <div class="mt-1 flex gap-2">
                        <input
                            :id="`symptoms-input-${regionIndex}`"
                            :value="getSymptomInput(regionIndex)"
                            @input="setSymptomInput(regionIndex, ($event.target as HTMLInputElement).value)"
                            type="text"
                            placeholder="Type symptom..."
                            class="flex-1 rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            @keyup.enter="handleAddSymptom(regionIndex)"
                        />
                        <button
                            type="button"
                            @click="handleAddSymptom(regionIndex)"
                            class="inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50"
                        >
                            Add (+)
                        </button>
                    </div>
                </div>

                <!-- Symptoms List -->
                <div v-if="region.symptoms.length > 0" class="space-y-2">
                    <p class="text-xs font-medium text-gray-600">Added Symptoms:</p>
                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="(symptom, symptomIndex) in region.symptoms"
                            :key="symptomIndex"
                            class="inline-flex items-center gap-2 rounded-full bg-blue-100 px-3 py-1 text-sm text-blue-800"
                        >
                            {{ symptom }}
                            <button
                                type="button"
                                @click="$emit('remove-symptom', regionIndex, symptomIndex)"
                                class="text-blue-600 hover:text-blue-900"
                            >
                                ✕
                            </button>
                        </span>
                    </div>
                </div>

                <!-- Remove Region Button -->
                <div v-if="formData.symptom_assessments.length > 1" class="pt-2">
                    <button
                        type="button"
                        @click="$emit('remove-region', regionIndex)"
                        class="text-sm text-red-600 hover:text-red-800"
                    >
                        Remove This Region
                    </button>
                </div>
            </div>

            <!-- Add Another Region Button -->
            <button
                type="button"
                @click="$emit('add-region')"
                class="inline-flex items-center rounded-md border border-indigo-300 bg-indigo-50 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-100"
            >
                + Add Another Body Region
            </button>
        </div>

        <!-- Nurse Remarks -->
        <div>
            <label for="nurse-remarks" class="block text-sm font-medium text-gray-700">
                Nurse Remarks <span class="text-gray-500">(Optional)</span>
            </label>
            <textarea
                id="nurse-remarks"
                v-model="formData.nurse_remarks"
                rows="4"
                placeholder="Enter any additional notes or observations..."
                class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
            />
        </div>

        <!-- 03 DISPOSITION & FOLLOW-UP PLAN -->
        <div class="space-y-4 border-t border-gray-200 pt-6">
            <h3 class="text-sm font-bold uppercase tracking-wide text-gray-900">
                <span class="text-blue-600">03</span> Disposition & Follow-up Plan
            </h3>

            <!-- Follow-up Toggle -->
            <div class="flex items-center gap-4">
                <label for="requires-followup" class="text-sm font-medium text-gray-700">
                    Requires Follow-up Checkup?
                </label>
                <button
                    type="button"
                    @click="formData.follow_up_plan.requires_follow_up = !formData.follow_up_plan.requires_follow_up"
                    :class="[
                        'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2',
                        formData.follow_up_plan.requires_follow_up ? 'bg-indigo-600' : 'bg-gray-200',
                    ]"
                    role="switch"
                    :aria-checked="formData.follow_up_plan.requires_follow_up"
                    id="requires-followup"
                >
                    <span
                        :class="[
                            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                            formData.follow_up_plan.requires_follow_up ? 'translate-x-5' : 'translate-x-0',
                        ]"
                    />
                </button>
            </div>

            <!-- Conditional Follow-up Fields -->
            <transition name="expand">
                <div v-if="formData.follow_up_plan.requires_follow_up" class="space-y-4 rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <!-- Preferred Date -->
                    <div>
                        <label for="preferred-date" class="block text-sm font-medium text-gray-700">
                            Preferred Date <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="preferred-date"
                            v-model="formData.follow_up_plan.preferred_date"
                            type="date"
                            class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>

                    <!-- Preferred Time -->
                    <div>
                        <label for="preferred-time" class="block text-sm font-medium text-gray-700">
                            Preferred Time <span class="text-gray-500">(Optional)</span>
                        </label>
                        <select
                            id="preferred-time"
                            v-model="formData.follow_up_plan.preferred_time"
                            class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="">Select a time...</option>
                            <option v-for="time in timeOptions" :key="time" :value="time">
                                {{ time }}
                            </option>
                        </select>
                    </div>

                    <!-- Reason for Follow-up -->
                    <div>
                        <label for="followup-reason" class="block text-sm font-medium text-gray-700">
                            Reason for Follow-up <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="followup-reason"
                            v-model="formData.follow_up_plan.reason"
                            type="text"
                            placeholder="e.g., Monitor recovery, lab results follow-up..."
                            class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                </div>
            </transition>
        </div>

        <!-- Error Message -->
        <div v-if="error" class="rounded-md bg-red-50 p-4">
            <p class="text-sm text-red-800">{{ error }}</p>
        </div>

        <!-- Success Message -->
        <div v-if="success" class="rounded-md bg-green-50 p-4">
            <p class="text-sm text-green-800">Consultation record submitted successfully!</p>
        </div>

        <!-- Submit Button -->
        <div class="flex gap-4">
            <PrimaryButton
                type="submit"
                :disabled="isSubmitting"
                class="w-full"
            >
                {{ isSubmitting ? 'Submitting...' : 'Submit Patient Record' }}
            </PrimaryButton>
        </div>
    </form>
</template>

<style scoped>
.expand-enter-active,
.expand-leave-active {
    transition: all 0.3s ease;
}

.expand-enter-from {
    opacity: 0;
    transform: scaleY(0.8);
    transform-origin: top;
}

.expand-leave-to {
    opacity: 0;
    transform: scaleY(0.8);
    transform-origin: top;
}
</style>
