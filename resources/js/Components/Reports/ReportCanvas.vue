<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const props = defineProps<{
    title: string;
    timeframe?: string;
}>();

const page = usePage();

const generatedOn = new Date().toLocaleString('en-US', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
});
</script>

<template>
    <div id="report-canvas" class="rounded-lg bg-white p-8 shadow-sm">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">
                    ACMS Adamson University Clinic Management System
                </p>
                <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-900">{{ props.title }}</h1>
                <p v-if="props.timeframe" class="mt-1 text-sm text-slate-600">{{ props.timeframe }}</p>
            </div>
            <p class="whitespace-nowrap pt-1 text-xs text-slate-500">Generated on: {{ generatedOn }}</p>
        </div>

        <div class="py-6">
            <slot />
        </div>

        <div class="grid grid-cols-2 gap-8 border-t border-slate-200 pt-8 text-sm">
            <div>
                <p class="border-b border-slate-400 pb-8"></p>
                <p class="mt-2 font-medium text-slate-900">{{ page.props.auth.user.name }}</p>
                <p class="text-xs text-slate-500">Prepared by</p>
            </div>
            <div>
                <p class="border-b border-slate-400 pb-8"></p>
                <p class="mt-2 font-medium text-slate-900">Clinic Director</p>
                <p class="text-xs text-slate-500">Noted by</p>
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    .no-print {
        display: none !important;
    }

    body {
        background: white;
    }

    #report-canvas {
        box-shadow: none;
        border-radius: 0;
    }
}
</style>
