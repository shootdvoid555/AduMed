<script setup lang="ts">
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import { computed } from 'vue';

// Display only: one quiet figure in a summary strip. The icon and the note
// carry the meaning, so the tone never has to be read from colour.
const props = withDefaults(
    defineProps<{
        label: string;
        value: number | string;
        note?: string;
        glyph: IconName;
        tone?: 'neutral' | 'danger';
    }>(),
    { note: undefined, tone: 'neutral' },
);

const iconClass = computed(() =>
    props.tone === 'danger'
        ? 'bg-red-100 text-red-700'
        : 'bg-slate-100 text-slate-700',
);
</script>

<template>
    <div class="flex items-start gap-3 bg-white px-4 py-3">
        <span
            class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-md"
            :class="iconClass"
        >
            <AppIcon :name="glyph" class="h-5 w-5" />
        </span>
        <div class="min-w-0">
            <p class="text-sm font-medium text-slate-700">{{ label }}</p>
            <p class="text-3xl font-semibold tabular-nums text-ink">
                {{ value }}
            </p>
            <p v-if="note" class="mt-0.5 text-xs text-slate-700">
                {{ note }}
            </p>
        </div>
    </div>
</template>
