<script setup lang="ts">
import { landing } from '@/content/landing';
</script>

<template>
    <section class="bg-white py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <h2
                class="text-center text-2xl font-bold text-slate-900 sm:text-3xl"
            >
                How It Works
            </h2>

            <ol class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="(step, index) in landing.steps"
                    :key="step.title"
                    class="rounded-xl border border-slate-200 bg-slate-50 p-6"
                >
                    <span
                        class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-brand-700 text-sm font-semibold text-white"
                    >
                        {{ index + 1 }}
                    </span>
                    <h3 class="mt-3 text-base font-semibold text-slate-900">
                        {{ step.title }}
                    </h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        {{ step.text }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
