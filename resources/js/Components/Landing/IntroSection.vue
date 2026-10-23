<script setup lang="ts">
import { landing } from '@/content/landing';

const { intro } = landing;
</script>

<template>
    <section class="relative z-0 bg-white pb-12 pt-28 sm:pt-32">
        <div class="mx-auto max-w-3xl px-4 text-center sm:px-6">
            <h2 class="text-2xl font-bold text-slate-900 sm:text-3xl">
                {{ intro.title }}
            </h2>
            <p class="mt-4 text-base leading-7 text-slate-600">
                {{ intro.body }}
            </p>
        </div>
    </section>
</template>
