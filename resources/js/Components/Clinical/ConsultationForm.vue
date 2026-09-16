<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import type { ConsultationFormData, InventoryItem } from '@/types/clinical';
import AppIcon from '@/Components/AppIcon.vue';

interface Props {
    formData: ConsultationFormData;
    isSubmitting?: boolean;
    error?: string;
    success?: boolean;
    inventoryResults?: InventoryItem[];
    isSearchingInventory?: boolean;
}

interface Emits {
    (e: 'add-symptom', regionIndex: number, symptom: string): void;
    (e: 'remove-symptom', regionIndex: number, symptomIndex: number): void;
    (e: 'add-region'): void;
    (e: 'remove-region', regionIndex: number): void;
    (e: 'submit'): void;
    (e: 'search-inventory', q: string): void;
    (e: 'add-dispense-item', item: InventoryItem): void;
    (e: 'remove-dispense-item', id: number): void;
    (e: 'update-dispense-qty', id: number, qty: number): void;
}

const props = withDefaults(defineProps<Props>(), {
    isSubmitting: false,
    error: '',
    success: false,
    inventoryResults: () => [],
    isSearchingInventory: false,
});

// Local state for symptom input fields
const symptomInputs = ref<Record<number, string>>({});

// Blood pressure split inputs — combined into "systolic/diastolic" string on the formData
const bpSystolic = ref<number | undefined>(undefined);
const bpDiastolic = ref<number | undefined>(undefined);
watch([bpSystolic, bpDiastolic], ([sys, dia]) => {
    if (sys !== undefined && dia !== undefined && sys !== null && dia !== null) {
        props.formData.vitals.blood_pressure = `${sys}/${dia}`;
    } else {
        props.formData.vitals.blood_pressure = '';
    }
});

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

// Local state for section 04 dispense search
const dispenseSearchInput = ref('');
const showDispenseDropdown = ref(false);

const handleDispenseSearch = (value: string) => {
    dispenseSearchInput.value = value;
    showDispenseDropdown.value = value.trim().length > 0;
    emit('search-inventory', value);
};

const handleSelectDispenseItem = (item: InventoryItem) => {
    emit('add-dispense-item', item);
    dispenseSearchInput.value = '';
    showDispenseDropdown.value = false;
};

const handleDispenseBlur = () => {
    setTimeout(() => { showDispenseDropdown.value = false; }, 150);
};

// Scroll the panel into view when the dispense section opens, so toggling it
// on doesn't leave the newly revealed fields hidden below the fold.
const scrollContainer = ref<HTMLElement | null>(null);
watch(
    () => props.formData.dispense.enabled,
    async (enabled) => {
        if (!enabled) return;
        await nextTick();
        scrollContainer.value?.scrollTo({ top: scrollContainer.value.scrollHeight, behavior: 'smooth' });
    },
);
</script>

<template>
    <form @submit.prevent="$emit('submit')" class="flex min-h-0 flex-col lg:h-full">
        <!-- 02 CLINICAL DATA ENTRY Header (pinned) -->
        <div class="border-b border-gray-200 pb-4">
            <h3 class="text-sm font-bold uppercase tracking-wide text-gray-900">
                <span class="text-blue-600">02</span> Clinical Data Entry
            </h3>
        </div>

        <!-- Scrolling field area -->
        <div ref="scrollContainer" data-triage-scroll class="min-h-0 flex-1 space-y-8 overflow-y-auto py-6">
            <!-- Vitals Sub-section -->
            <div class="space-y-4">
                <h4 class="font-semibold text-gray-800">Vitals</h4>

                <div class="grid grid-cols-2 gap-4">
                    <!-- Blood Pressure -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            Blood Pressure <span class="text-gray-500">(Optional)</span>
                        </label>
                        <div class="relative mt-1 flex items-center gap-1">
                            <input
                                id="bp-systolic"
                                v-model.number="bpSystolic"
                                type="number"
                                min="0"
                                max="300"
                                placeholder="120"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            />
                            <span class="shrink-0 text-gray-500">/</span>
                            <input
                                id="bp-diastolic"
                                v-model.number="bpDiastolic"
                                type="number"
                                min="0"
                                max="200"
                                placeholder="80"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            />
                            <span class="shrink-0 text-xs text-gray-500">mmHg</span>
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
                                :key="symptom"
                                class="inline-flex items-center gap-2 rounded-full bg-blue-100 px-3 py-1 text-sm text-blue-800"
                            >
                                {{ symptom }}
                                <button
                                    type="button"
                                    @click="$emit('remove-symptom', regionIndex, symptomIndex)"
                                    class="text-blue-600 hover:text-blue-900"
                                >
                                    <AppIcon name="x-mark" class="h-3.5 w-3.5" />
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

            <!-- 04 MEDICINES / SUPPLIES DISPENSED -->
            <div class="space-y-4 border-t border-gray-200 pt-6">
                <div>
                    <h3 class="text-sm font-bold uppercase tracking-wide text-gray-900">
                        <span class="text-blue-600">04</span> Medicines / Supplies Dispensed
                    </h3>
                    <p class="mt-1 text-xs text-gray-500">
                        (Optional) Record medicines or supplies given during this consultation.
                    </p>
                </div>

                <!-- Toggle -->
                <div class="flex items-center gap-4">
                    <label class="text-sm font-medium text-gray-700">
                        Dispense medicines/supplies during this consultation?
                    </label>
                    <button
                        type="button"
                        @click="formData.dispense.enabled = !formData.dispense.enabled"
                        :class="[
                            'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2',
                            formData.dispense.enabled ? 'bg-indigo-600' : 'bg-gray-200',
                        ]"
                        role="switch"
                        :aria-checked="formData.dispense.enabled"
                    >
                        <span
                            :class="[
                                'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                                formData.dispense.enabled ? 'translate-x-5' : 'translate-x-0',
                            ]"
                        />
                    </button>
                </div>

                <!-- Dispense Panel (conditional) -->
                <transition name="expand">
                    <div v-if="formData.dispense.enabled" class="space-y-4 rounded-lg border border-gray-200 bg-gray-50 p-4">
                        <!-- Search -->
                        <div class="space-y-1">
                            <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500">
                                Search Inventory (Medicine / Supply)
                            </label>
                            <div class="relative">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                    <svg class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                    </svg>
                                </div>
                                <input
                                    :value="dispenseSearchInput"
                                    @input="handleDispenseSearch(($event.target as HTMLInputElement).value)"
                                    @focus="showDispenseDropdown = dispenseSearchInput.trim().length > 0"
                                    @blur="handleDispenseBlur"
                                    type="text"
                                    placeholder="Search by medicine or supply name..."
                                    class="w-full rounded-md border border-gray-300 py-2 pl-10 pr-4 text-sm placeholder-gray-400 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                                />
                                <div v-if="isSearchingInventory" class="absolute inset-y-0 right-3 flex items-center">
                                    <svg class="h-4 w-4 animate-spin text-gray-400" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                    </svg>
                                </div>

                                <!-- Dropdown -->
                                <div
                                    v-if="showDispenseDropdown && inventoryResults.length > 0"
                                    class="absolute z-20 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg"
                                >
                                    <ul class="max-h-40 overflow-y-auto py-1">
                                        <li
                                            v-for="item in inventoryResults"
                                            :key="item.id"
                                            @mousedown="handleSelectDispenseItem(item)"
                                            class="flex cursor-pointer items-center justify-between px-4 py-2 text-sm hover:bg-gray-50"
                                        >
                                            <span class="font-medium text-gray-800">{{ item.name }}</span>
                                            <span :class="[
                                                'text-xs font-medium',
                                                item.quantity > 10 ? 'text-green-600' : item.quantity > 0 ? 'text-amber-600' : 'text-red-500'
                                            ]">
                                                {{ item.quantity }} in stock
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                                <div
                                    v-if="showDispenseDropdown && !isSearchingInventory && inventoryResults.length === 0 && dispenseSearchInput.trim().length > 0"
                                    class="absolute z-20 mt-1 w-full rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-lg"
                                >
                                    <p class="text-sm text-gray-500">No items found.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Selected Items -->
                        <div v-if="formData.dispense.dispensed_items.length === 0" class="rounded-lg border-2 border-dashed border-gray-200 py-6 text-center">
                            <p class="text-xs text-gray-400">No items added yet. Search above to add.</p>
                        </div>

                        <div v-else class="overflow-hidden rounded-lg border border-gray-200">
                            <table class="w-full">
                                <thead class="bg-white">
                                    <tr>
                                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Item Name</th>
                                        <th class="px-3 py-2 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Quantity</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white">
                                    <tr v-for="item in formData.dispense.dispensed_items" :key="item.id">
                                        <td class="px-3 py-2.5">
                                            <p class="text-sm font-medium text-gray-800">{{ item.name }}</p>
                                            <p class="text-xs text-gray-500">{{ item.stock }} in stock</p>
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <div class="flex items-center justify-end gap-1.5">
                                                <button type="button" @click="$emit('update-dispense-qty', item.id, item.quantity - 1)" :disabled="item.quantity <= 1"
                                                    class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 disabled:opacity-40">
                                                    <svg class="h-2.5 w-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4" /></svg>
                                                </button>
                                                <span class="w-5 text-center text-sm font-semibold text-gray-800">{{ item.quantity }}</span>
                                                <button type="button" @click="$emit('update-dispense-qty', item.id, item.quantity + 1)" :disabled="item.quantity >= item.stock"
                                                    class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 disabled:opacity-40">
                                                    <svg class="h-2.5 w-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                                                </button>
                                                <button type="button" @click="$emit('remove-dispense-item', item.id)"
                                                    class="ml-1 flex h-6 w-6 items-center justify-center rounded-full text-gray-400 hover:text-red-500">
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <p class="text-xs text-indigo-600">
                            Note: Dispensing will automatically deduct from current stock and log a distribution record.
                        </p>

                        <!-- Optional Notes -->
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500">
                                Notes <span class="text-gray-400">(Optional)</span>
                            </label>
                            <textarea
                                v-model="formData.dispense.notes"
                                rows="2"
                                placeholder="e.g., Take 1 tablet every 8 hours after meals..."
                                class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>
                    </div>
                </transition>
            </div>

        </div>

        <!-- Pinned footer: messages + submit -->
        <div class="space-y-4 border-t border-gray-200 pt-4">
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
                <button
                    type="submit"
                    :disabled="isSubmitting"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-green-600 px-6 py-3.5 font-semibold text-white shadow-sm transition hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {{ isSubmitting ? 'Submitting...' : 'Submit Patient Record' }}
                </button>
            </div>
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
