<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import LandingImage from '@/Components/Landing/LandingImage.vue';
import { landing } from '@/content/landing';
import { Link } from '@inertiajs/vue3';

const { hero } = landing;
</script>

<template>
    <section class="relative overflow-hidden bg-slate-950 text-white">
        <div class="absolute inset-0">
            <LandingImage :src="hero.image.src" :alt="hero.image.alt" eager />
            <div
                class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/80 to-slate-950/40"
            />
        </div>

        <div
            class="relative mx-auto max-w-6xl px-4 pb-20 pt-16 sm:px-6 sm:pt-24"
        >
            <p
                class="inline-flex items-center gap-2 rounded-full border border-sky-400/30 bg-sky-400/10 px-4 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-sky-200"
            >
                {{ hero.eyebrow }}
            </p>

            <h1
                class="mt-6 max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl lg:text-6xl"
            >
                {{ hero.title }}
            </h1>

            <p class="mt-3 max-w-2xl text-lg font-medium text-sky-100">
                {{ hero.lead }}
            </p>

            <p class="mt-5 max-w-2xl text-base leading-7 text-slate-300">
                {{ hero.body }}
            </p>

            <p class="mt-4 flex items-center gap-2 text-sm text-slate-300">
                <AppIcon name="shield" class="h-5 w-5 text-sky-300" />
                {{ hero.trust }}
            </p>

            <div class="mt-8 flex flex-wrap items-center gap-4">
                <Link
                    :href="route(hero.primaryCta.routeName)"
                    class="inline-flex items-center justify-center rounded-lg bg-sky-400 px-6 py-3 text-sm font-semibold text-slate-950 transition hover:bg-sky-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-300"
                >
                    {{ hero.primaryCta.label }}
                </Link>
                <Link
                    :href="route(hero.secondaryCta.routeName)"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-600 bg-slate-900/60 px-6 py-3 text-sm font-semibold text-slate-100 transition hover:bg-slate-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-300"
                >
                    {{ hero.secondaryCta.label }}
                </Link>
            </div>
        </div>

        <div class="relative mx-auto -mb-10 max-w-6xl px-4 sm:px-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div
                    v-for="tab in hero.tabs"
                    :key="tab.title"
                    class="rounded-xl border border-slate-200 bg-white p-5 shadow-lg"
                >
                    <AppIcon :name="tab.icon" class="h-6 w-6 text-brand-700" />
                    <p class="mt-3 text-sm font-semibold text-slate-900">
                        {{ tab.title }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">{{ tab.text }}</p>
                </div>
            </div>
        </div>
    </section>
</template>
