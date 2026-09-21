<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(defineProps<{ tone?: 'success' | 'warning' | 'danger' | 'info' }>(), { tone: 'info' });

const toneClass = computed(
    () =>
        ({
            success: 'border-emerald-200 bg-emerald-50 text-emerald-800',
            warning: 'border-amber-200 bg-amber-50 text-amber-800',
            danger: 'border-red-200 bg-red-50 text-red-800',
            info: 'border-blue-200 bg-blue-50 text-blue-800',
        })[props.tone],
);
</script>

<template>
    <div class="rounded-lg border px-4 py-3 text-sm" :class="toneClass" role="alert">
        <slot />
    </div>
</template>
