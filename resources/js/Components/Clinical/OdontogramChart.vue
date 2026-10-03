<script setup lang="ts">
import { computed } from 'vue';
import { teeth, toothPaths, surfaces, type SurfaceState, type ToothCategory, type ToothSurface } from '@/composables/useOdontogram';

/**
 * Presentational tooth grid shared by the live Odontogram editor and the
 * read-only historical chart view in Patient History. In readonly mode,
 * surface color reflects the stored chart value directly (no "active
 * category" preview tinting, no click handling).
 */
const props = withDefaults(
    defineProps<{
        chart: Record<number, SurfaceState>;
        readonly?: boolean;
        selectedCategory?: ToothCategory;
        isChartLocked?: boolean;
    }>(),
    {
        readonly: false,
        selectedCategory: 'Cleaning',
        isChartLocked: false,
    },
);

const emit = defineEmits<{ (e: 'assign', toothNumber: number, surface: ToothSurface): void }>();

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
    top: 'Facial',
    left: 'Left',
    right: 'Right',
    front: 'Lingual',
    back: 'Occlusal',
};

const isCleaningMode = computed(() => props.selectedCategory === 'Cleaning');

function toothClass(): string {
    if (props.readonly) {
        return 'fill-slate-50 stroke-slate-400';
    }

    if (props.isChartLocked) {
        return 'fill-slate-100 stroke-slate-300';
    }

    return isCleaningMode.value ? 'fill-emerald-100 stroke-emerald-600' : 'fill-slate-50 stroke-slate-400';
}

function valueClass(value: ToothCategory | null): string {
    if (value === null) return 'fill-white stroke-slate-300';
    if (value === 'Cleaning') return 'fill-emerald-200 stroke-emerald-700';
    return 'fill-sky-300 stroke-sky-700';
}

function selectorSurfaceClass(toothNumber: number, surface: ToothSurface): string {
    const value = props.chart[toothNumber]?.[surface] ?? null;

    if (props.readonly) {
        return valueClass(value);
    }

    if (props.isChartLocked) {
        return 'fill-white stroke-slate-300';
    }

    if (isCleaningMode.value) {
        return 'fill-emerald-200 stroke-emerald-700';
    }

    if (value === null) {
        return 'fill-white stroke-slate-700 hover:fill-slate-100';
    }

    return valueClass(value);
}

function onSurfaceClick(toothNumber: number, surface: ToothSurface) {
    if (props.readonly) return;
    emit('assign', toothNumber, surface);
}
</script>

<template>
    <div class="rounded-lg border border-slate-100 bg-slate-50 p-4" :class="!readonly && isChartLocked && 'pointer-events-none select-none opacity-60'" :inert="!readonly && isChartLocked">
        <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-500">Upper Arch</p>
        <div class="overflow-x-auto pb-2">
            <div class="grid min-w-[1200px] gap-2" style="grid-template-columns: repeat(16, minmax(0, 1fr));">
                <div v-for="tooth in upperTeeth" :key="`upper-${tooth.number}`" class="flex min-w-[70px] flex-col items-center gap-1">
                    <span class="text-xs text-slate-500">{{ tooth.label }}</span>
                    <svg viewBox="0 0 70 95" class="h-20 w-14" role="img" :aria-label="`Tooth ${tooth.number}`">
                        <path :d="toothPaths[tooth.shape]" :class="toothClass()" />
                    </svg>
                    <svg viewBox="0 0 64 64" class="h-16 w-16" role="img" :aria-label="`Surface selector for tooth ${tooth.number}`">
                        <polygon
                            v-for="surface in surfaces"
                            :key="`upper-control-${tooth.number}-${surface}`"
                            :points="surfacePolygons[surface]"
                            class="stroke-[1.5] transition"
                            :class="[selectorSurfaceClass(tooth.number, surface), !readonly && !isChartLocked ? 'cursor-pointer' : '']"
                            @click="onSurfaceClick(tooth.number, surface)"
                        >
                            <title>{{ surfaceLabels[surface] }}</title>
                        </polygon>
                        <path d="M27 27 L37 37 M37 27 L27 37" class="pointer-events-none fill-none stroke-slate-500" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                    <span class="text-xs font-medium text-slate-700">{{ tooth.number }}</span>
                </div>
            </div>
        </div>

        <p class="mb-3 mt-6 text-xs font-semibold uppercase tracking-wider text-slate-500">Lower Arch</p>
        <div class="overflow-x-auto pb-2">
            <div class="grid min-w-[1200px] gap-2" style="grid-template-columns: repeat(16, minmax(0, 1fr));">
                <div v-for="tooth in lowerTeeth" :key="`lower-${tooth.number}`" class="flex min-w-[70px] flex-col items-center gap-1">
                    <span class="text-xs text-slate-500">{{ tooth.label }}</span>
                    <svg viewBox="0 0 70 95" class="h-20 w-14 -scale-y-100" role="img" :aria-label="`Tooth ${tooth.number}`">
                        <path :d="toothPaths[tooth.shape]" :class="toothClass()" />
                    </svg>
                    <svg viewBox="0 0 64 64" class="h-16 w-16" role="img" :aria-label="`Surface selector for tooth ${tooth.number}`">
                        <polygon
                            v-for="surface in surfaces"
                            :key="`lower-control-${tooth.number}-${surface}`"
                            :points="surfacePolygons[surface]"
                            class="stroke-[1.5] transition"
                            :class="[selectorSurfaceClass(tooth.number, surface), !readonly && !isChartLocked ? 'cursor-pointer' : '']"
                            @click="onSurfaceClick(tooth.number, surface)"
                        >
                            <title>{{ surfaceLabels[surface] }}</title>
                        </polygon>
                        <path d="M27 27 L37 37 M37 27 L27 37" class="pointer-events-none fill-none stroke-slate-500" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                    <span class="text-xs font-medium text-slate-700">{{ tooth.number }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
