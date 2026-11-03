<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { landing } from '@/content/landing';
import { computed } from 'vue';

const points = computed(() =>
    landing.valueStrip.filter((point) => point.enabled !== false),
);
</script>

<template>
    <section class="bg-brand py-10">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="grid gap-6 sm:grid-cols-3">
                <div
                    v-for="point in points"
                    :key="point.label"
                    class="flex flex-col items-center gap-2 text-center"
                >
                    <AppIcon :name="point.icon" class="h-7 w-7 text-brand-sky" />
                    <p class="text-base font-medium text-white">
                        {{ point.label }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
