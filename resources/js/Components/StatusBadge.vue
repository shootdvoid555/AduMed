<script setup lang="ts">
import { computed } from 'vue';

export type StatusTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'orange';

const props = withDefaults(defineProps<{ tone?: StatusTone }>(), { tone: 'neutral' });

const toneClass = computed(
    () =>
        ({
            success: 'bg-emerald-100 text-emerald-800',
            warning: 'bg-amber-100 text-amber-800',
            danger: 'bg-red-100 text-red-800',
            info: 'bg-blue-100 text-blue-800',
            neutral: 'bg-slate-100 text-slate-600',
            orange: 'bg-orange-100 text-orange-800',
        })[props.tone],
);
</script>

<template>
    <span
        class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium"
        :class="toneClass"
    >
        <slot />
    </span>
</template>
