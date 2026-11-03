<script setup lang="ts">
import { landing } from '@/content/landing';
</script>

<template>
    <section class="bg-brand-tint py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <h2
                class="text-center text-2xl font-bold text-ink sm:text-3xl"
            >
                How It Works
            </h2>

            <ol class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="(step, index) in landing.steps"
                    :key="step.title"
                    class="rounded-xl border border-slate-200 bg-white p-6"
                >
                    <span
                        class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-brand text-sm font-semibold text-white"
                    >
                        {{ index + 1 }}
                    </span>
                    <h3 class="mt-3 text-lg font-semibold text-ink">
                        {{ step.title }}
                    </h3>
                    <p class="mt-2 text-base leading-7 text-slate">
                        {{ step.text }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
