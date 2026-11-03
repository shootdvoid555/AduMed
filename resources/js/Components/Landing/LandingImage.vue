<script setup lang="ts">
import { ref } from 'vue';

withDefaults(
    defineProps<{
        src: string;
        alt: string;
        width?: number;
        height?: number;
        eager?: boolean;
    }>(),
    { eager: false },
);

const failed = ref(false);
</script>

<template>
    <img
        v-if="!failed"
        :src="src"
        :alt="alt"
        :width="width"
        :height="height"
        :loading="eager ? 'eager' : 'lazy'"
        :fetchpriority="eager ? 'high' : undefined"
        class="h-full w-full object-cover"
        @error="failed = true"
    />
    <div
        v-else
        role="img"
        :aria-label="alt"
        class="flex h-full w-full items-center justify-center bg-gradient-to-br from-brand-tint to-brand-sky/30 text-center text-xs text-brand"
    >
        <span class="px-4">{{ alt }}</span>
    </div>
</template>
