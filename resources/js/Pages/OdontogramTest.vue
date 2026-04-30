<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type ToothCategory = 'Cleaning' | 'Pasta';
type ToothSurface = 'top' | 'left' | 'right' | 'front' | 'back';

type ToothDefinition = {
    number: number;
    label: string;
};

type SurfaceState = Record<ToothSurface, ToothCategory | null>;

type ToothRecord = {
    number: number;
    label: string;
    surfaces: SurfaceState;
};

const categories: ToothCategory[] = ['Cleaning', 'Pasta'];
const surfaces: ToothSurface[] = ['top', 'left', 'right', 'front', 'back'];

const selectedCategory = ref<ToothCategory>('Cleaning');
const assignmentMessage = ref('');

const teeth: ToothDefinition[] = [
    { number: 18, label: 'UR8' },
    { number: 17, label: 'UR7' },
    { number: 16, label: 'UR6' },
    { number: 15, label: 'UR5' },
    { number: 14, label: 'UR4' },
    { number: 13, label: 'UR3' },
    { number: 12, label: 'UR2' },
    { number: 11, label: 'UR1' },
    { number: 21, label: 'UL1' },
    { number: 22, label: 'UL2' },
    { number: 23, label: 'UL3' },
    { number: 24, label: 'UL4' },
    { number: 25, label: 'UL5' },
    { number: 26, label: 'UL6' },
    { number: 27, label: 'UL7' },
    { number: 28, label: 'UL8' },
    { number: 48, label: 'LR8' },
    { number: 47, label: 'LR7' },
    { number: 46, label: 'LR6' },
    { number: 45, label: 'LR5' },
    { number: 44, label: 'LR4' },
    { number: 43, label: 'LR3' },
    { number: 42, label: 'LR2' },
    { number: 41, label: 'LR1' },
    { number: 31, label: 'LL1' },
    { number: 32, label: 'LL2' },
    { number: 33, label: 'LL3' },
    { number: 34, label: 'LL4' },
    { number: 35, label: 'LL5' },
    { number: 36, label: 'LL6' },
    { number: 37, label: 'LL7' },
    { number: 38, label: 'LL8' },
];

const toothNumbers = teeth.map((tooth) => tooth.number);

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

function emptySurfaceState(): SurfaceState {
    return {
        top: null,
        left: null,
        right: null,
        front: null,
        back: null,
    };
}

const odontogram = ref<Record<number, SurfaceState>>(
    Object.fromEntries(toothNumbers.map((number) => [number, emptySurfaceState()])),
);

const upperTeeth = computed(() => teeth.slice(0, 16));
const lowerTeeth = computed(() => teeth.slice(16));

const categoryClassMap: Record<ToothCategory, string> = {
    Cleaning: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    Pasta: 'border-sky-200 bg-sky-50 text-sky-800',
};

const isCleaningMode = computed(() => selectedCategory.value === 'Cleaning');

const categoryCounts = computed(() => {
    const counts = Object.fromEntries(categories.map((category) => [category, 0])) as Record<ToothCategory, number>;

    Object.values(odontogram.value).forEach((surfaceState) => {
        Object.values(surfaceState).forEach((value) => {
            if (value !== null) {
                counts[value] += 1;
            }
        });
    });

    return counts;
});

const pastaToothNumber = computed<number | null>(() => {
    for (const number of toothNumbers) {
        const hasPasta = Object.values(odontogram.value[number]).some((value) => value === 'Pasta');

        if (hasPasta) {
            return number;
        }
    }

    return null;
});

const pastaToothLabel = computed(() => {
    if (pastaToothNumber.value === null) {
        return null;
    }

    return teeth.find((tooth) => tooth.number === pastaToothNumber.value)?.label ?? `${pastaToothNumber.value}`;
});

const recordPreview = computed((): ToothRecord[] => {
    return teeth.map(({ number, label }) => ({
        number,
        label,
        surfaces: { ...odontogram.value[number] },
    }));
});

function assignSurface(toothNumber: number, surface: ToothSurface) {
    const currentValue = odontogram.value[toothNumber][surface];

    if (currentValue === selectedCategory.value) {
        odontogram.value[toothNumber][surface] = null;
        assignmentMessage.value = '';
        return;
    }

    if (selectedCategory.value === 'Pasta') {
        const existingPastaTooth = pastaToothNumber.value;

        if (existingPastaTooth !== null && existingPastaTooth !== toothNumber) {
            const lockedTooth = teeth.find((tooth) => tooth.number === existingPastaTooth);
            assignmentMessage.value = `Only one tooth can be tagged as Pasta per semester. Current Pasta tooth: ${lockedTooth?.label ?? existingPastaTooth}.`;
            return;
        }
    }

    odontogram.value[toothNumber][surface] = selectedCategory.value;
    assignmentMessage.value = '';
}

function resetAll() {
    toothNumbers.forEach((number) => {
        odontogram.value[number] = emptySurfaceState();
    });

    assignmentMessage.value = '';
}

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

    const value = odontogram.value[toothNumber][surface];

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
    <Head title="Odontogram Test" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-1">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Interactive Odontogram Test
                </h2>
                <div class="inline-flex w-fit items-center rounded-md border border-indigo-300 bg-indigo-50 px-2 py-1 text-xs font-semibold text-indigo-800">
                    Version: Surface Box UI v3
                </div>
                <p class="text-sm text-gray-500">
                    Select a category, then use the odontogram box under each tooth.
                </p>
                <p class="text-xs text-amber-700">
                    School clinic rule: only one tooth can be tagged as Pasta per semester.
                </p>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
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
                            @click="resetAll"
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
                                            d="M35 6 C22 6 14 16 14 28 C14 40 19 49 22 58 C24 66 25 82 30 89 C32 91 38 91 40 89 C45 82 46 66 48 58 C51 49 56 40 56 28 C56 16 48 6 35 6 Z"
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
                                            d="M35 6 C22 6 14 16 14 28 C14 40 19 49 22 58 C24 66 25 82 30 89 C32 91 38 91 40 89 C45 82 46 66 48 58 C51 49 56 40 56 28 C56 16 48 6 35 6 Z"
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
                                Record Payload Preview
                            </h3>
                            <span class="text-xs text-gray-500">Per-tooth, per-surface state</span>
                        </div>
                        <pre class="max-h-80 overflow-auto rounded-lg bg-gray-900 p-4 text-xs text-gray-100">{{ JSON.stringify(recordPreview, null, 2) }}</pre>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
