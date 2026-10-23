<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { landing } from '@/content/landing';
</script>

<template>
    <section class="bg-white py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <h2
                class="text-center text-2xl font-bold text-slate-900 sm:text-3xl"
            >
                Who It Is For
            </h2>

            <div class="mt-10 grid gap-6 sm:grid-cols-3">
                <div
                    v-for="audience in landing.audiences"
                    :key="audience.title"
                    class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
                >
                    <div
                        class="inline-flex h-12 w-12 items-center justify-center rounded-full bg-brand-50"
                    >
                        <AppIcon
                            :name="audience.icon"
                            class="h-6 w-6 text-brand-700"
                        />
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">
                        {{ audience.title }}
                    </h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        {{ audience.text }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
