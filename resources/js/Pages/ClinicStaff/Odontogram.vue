<script setup lang="ts">
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import PatientProfileCard from '@/Components/Clinical/PatientProfileCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    useOdontogram,
    categories,
    surfaces,
    teeth,
    toothPaths,
    type ToothCategory,
    type ToothSurface,
} from '@/composables/useOdontogram';

defineOptions({ layout: ClinicStaffLayout });

const {
    searchQuery,
    isLoadingSearch,
    currentPatient,
    searchError,
    hasValidPatient,
    odontogram,
    selectedCategory,
    assignmentMessage,
    isLoadingChart,
    lastSavedAt,
    pastaToothNumber,
    categoryCounts,
    isSubmitting,
    submitError,
    submitSuccess,
    fetchPatientRecord,
    clearSearch,
    assignSurface,
    resetChart,
    submitChart,
} = useOdontogram();

function handleFetchRecord() {
    if (searchQuery.value.trim()) {
        fetchPatientRecord(searchQuery.value.trim());
    }
}

const upperTeeth = computed(() => teeth.slice(0, 16));
const lowerTeeth = computed(() => teeth.slice(16));

const surfacePolygons: Record<ToothSurface, string> = {
    top: '26,6 38,6 44,20 20,20',
    left: '6,20 20,20 20,44 6,38',
    right: '44,20 58,20 58,38 44,44',
    front: '20,44 44,44 38,58 26,58',
    back: '20,20 44,20 44,44 20,44',
};

const surfaceLabels: Record<ToothSurface, string> = {
    top: 'Top',
    left: 'Left',
    right: 'Right',
    front: 'Front',
    back: 'Back',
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
    return isCleaningMode.value ? 'fill-emerald-100 stroke-emerald-600' : 'fill-gray-50 stroke-gray-400';
}

function selectorSurfaceClass(toothNumber: number, surface: ToothSurface): string {
    if (isCleaningMode.value) {
        return 'fill-emerald-200 stroke-emerald-700';
    }

    const value = odontogram[toothNumber][surface];

    if (value === null) {
        return 'fill-white stroke-gray-700 hover:fill-gray-100';
    }

    if (value === 'Cleaning') {
        return 'fill-emerald-200 stroke-emerald-700';
    }

    return 'fill-sky-300 stroke-sky-700';
}
</script>

<template>
    <Head title="Odontogram" />

    <div class="bg-white">
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <h1 class="mt-1 text-[28px] font-black tracking-tight text-[#18181B]">Odontogram</h1>
        </div>
    </div>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <!-- 01 PATIENT SEARCH -->
            <div class="rounded-lg bg-white p-6 shadow-sm">
                <h3 class="mb-6 text-sm font-bold uppercase tracking-wide text-gray-900">
                    <span class="text-blue-600">01</span> Enter Patient ID
                </h3>

                <div class="flex flex-col gap-3 sm:flex-row">
                    <div class="relative flex-1">
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search by patient ID or student number..."
                            @keyup.enter="handleFetchRecord"
                            class="w-full rounded-md border border-gray-300 px-4 py-2 pl-10 shadow-sm placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        />
                        <AppIcon name="magnifying-glass" class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    </div>

                    <button
                        v-if="currentPatient"
                        type="button"
                        @click="clearSearch"
                        class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50"
                    >
                        Clear
                    </button>

                    <button
                        type="button"
                        :disabled="isLoadingSearch || !searchQuery.trim()"
                        @click="handleFetchRecord"
                        class="inline-flex items-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50"
                    >
                        {{ isLoadingSearch ? 'Searching...' : 'Fetch Record' }}
                    </button>
                </div>

                <p v-if="searchError" class="mt-3 text-sm text-red-600">{{ searchError }}</p>
            </div>

            <PatientProfileCard v-if="currentPatient" :patient="currentPatient" />

            <template v-if="hasValidPatient">
                <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center gap-3">
                        <span class="text-sm font-semibold uppercase tracking-wide text-gray-700">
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
                                        ? 'ring-2 ring-offset-2 ring-gray-400'
                                        : 'opacity-80 hover:opacity-100',
                                ]"
                                @click="selectedCategory = category"
                            >
                                {{ category }}
                            </button>
                        </div>

                        <button
                            type="button"
                            class="ml-auto rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"
                            @click="resetChart"
                        >
                            Reset Chart
                        </button>
                    </div>

                    <div class="mb-4 flex flex-wrap gap-2 text-xs text-gray-600">
                        <span class="rounded-full border border-gray-300 px-2 py-1">Top</span>
                        <span class="rounded-full border border-gray-300 px-2 py-1">Left</span>
                        <span class="rounded-full border border-gray-300 px-2 py-1">Right</span>
                        <span class="rounded-full border border-gray-300 px-2 py-1">Front</span>
                        <span class="rounded-full border border-gray-300 px-2 py-1">Back</span>
                    </div>

                    <p
                        v-if="pastaToothNumber !== null"
                        class="mb-4 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-medium text-sky-800"
                    >
                        Pasta lock active on tooth {{ pastaToothLabel }} ({{ pastaToothNumber }}).
                    </p>

                    <p
                        v-if="assignmentMessage"
                        class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                    >
                        {{ assignmentMessage }}
                    </p>

                    <p v-if="isLoadingChart" class="mb-4 text-xs text-gray-500">Loading existing chart...</p>

                    <div class="rounded-lg border border-gray-100 bg-gray-50 p-4">
                        <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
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
                                    <span class="text-xs text-gray-500">{{ tooth.label }}</span>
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
                                            class="cursor-pointer stroke-[1.5] transition"
                                            :class="selectorSurfaceClass(tooth.number, surface)"
                                            @click="assignSurface(tooth.number, surface)"
                                        >
                                            <title>{{ surfaceLabels[surface] }}</title>
                                        </polygon>
                                    </svg>
                                    <span class="text-xs font-medium text-gray-700">{{ tooth.number }}</span>
                                </div>
                            </div>
                        </div>

                        <p class="mb-3 mt-6 text-xs font-semibold uppercase tracking-wider text-gray-500">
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
                                    <span class="text-xs text-gray-500">{{ tooth.label }}</span>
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
                                            class="cursor-pointer stroke-[1.5] transition"
                                            :class="selectorSurfaceClass(tooth.number, surface)"
                                            @click="assignSurface(tooth.number, surface)"
                                        >
                                            <title>{{ surfaceLabels[surface] }}</title>
                                        </polygon>
                                    </svg>
                                    <span class="text-xs font-medium text-gray-700">{{ tooth.number }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="grid gap-6 lg:grid-cols-3">
                    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-1">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-700">
                            Category Totals
                        </h3>
                        <p class="mb-3 text-xs text-gray-500">
                            Totals count selected surfaces, not full teeth.
                        </p>
                        <ul class="space-y-2 text-sm">
                            <li
                                v-for="category in categories"
                                :key="`count-${category}`"
                                class="flex items-center justify-between rounded-md border px-3 py-2"
                                :class="categoryClass(category)"
                            >
                                <span>{{ category }}</span>
                                <strong>{{ categoryCounts[category] }}</strong>
                            </li>
                        </ul>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-2">
                        <div class="mb-3 flex items-center justify-between">
                            <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-700">
                                Save Record
                            </h3>
                            <span v-if="lastSavedAt" class="text-xs text-gray-500">
                                Last saved {{ new Date(lastSavedAt).toLocaleString() }}
                            </span>
                        </div>

                        <p v-if="submitError" class="mb-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-800">
                            {{ submitError }}
                        </p>
                        <p v-if="submitSuccess" class="mb-3 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">
                            Odontogram saved to {{ currentPatient?.user.name }}'s record.
                        </p>

                        <button
                            type="button"
                            :disabled="isSubmitting"
                            @click="submitChart"
                            class="inline-flex items-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50"
                        >
                            {{ isSubmitting ? 'Saving...' : 'Save to Patient Record' }}
                        </button>
                    </div>
                </section>
            </template>
        </div>
    </div>
</template>
