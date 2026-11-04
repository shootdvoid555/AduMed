<script setup lang="ts">
import type { StatusTone } from '@/Components/StatusBadge.vue';
import { computed } from 'vue';

// Display only: draws a bar for a percentage the caller already worked out.
// The bar never carries meaning alone; callers print the figures beside it.
const props = withDefaults(
    defineProps<{
        percent: number;
        /** Same tone vocabulary as StatusBadge, so a status keeps its colour. */
        tone?: StatusTone;
        /** Accessible description of what the bar measures. */
        label: string;
        size?: 'sm' | 'md';
    }>(),
    { tone: 'neutral', size: 'sm' },
);

const fillClass = computed(
    () =>
        ({
            success: 'bg-emerald-500',
            warning: 'bg-amber-500',
            danger: 'bg-red-500',
            info: 'bg-blue-500',
            orange: 'bg-orange-500',
            neutral: 'bg-slate-500',
        })[props.tone],
);

const clamped = computed(() => Math.max(0, Math.min(100, props.percent)));
</script>

<template>
    <div
        role="meter"
        :aria-label="label"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-valuenow="Math.round(clamped)"
        class="w-full overflow-hidden rounded-full bg-slate-200"
        :class="size === 'md' ? 'h-3' : 'h-2'"
    >
        <div
            class="h-full rounded-full"
            :class="fillClass"
            :style="{ width: `${clamped}%` }"
        />
    </div>
</template>
