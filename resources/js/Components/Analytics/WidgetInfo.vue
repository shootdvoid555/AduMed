<script setup lang="ts">
import InfoTip from '@/Components/Analytics/InfoTip.vue';

// The info icon beside a widget title. It holds what used to be the visible
// source line: where the numbers come from, the branches, date range and
// population in use, when they were last updated, and the definition.
withDefaults(
    defineProps<{
        label: string;
        source: string;
        align?: 'start' | 'end';
        width?: 'md' | 'lg';
    }>(),
    { align: 'start', width: 'md' },
);
</script>

<template>
    <InfoTip :label="label" :align="align" :width="width">
        <p class="font-semibold text-slate-700">Source</p>
        <p class="mt-0.5">{{ source }}</p>
        <p class="mt-2 font-semibold text-slate-700">Definition</p>
        <p class="mt-0.5"><slot /></p>
        <template v-if="$slots.details">
            <p class="mt-2 font-semibold text-slate-700">Details</p>
            <slot name="details" />
        </template>
    </InfoTip>
</template>
