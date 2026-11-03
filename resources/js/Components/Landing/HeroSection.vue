<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import HeroCarousel from '@/Components/Landing/HeroCarousel.vue';
import { landing } from '@/content/landing';
import HeroCarouselControls from '@/Components/Landing/HeroCarouselControls.vue';
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const { hero } = landing;
const carousel = ref<InstanceType<typeof HeroCarousel> | null>(null);
</script>

<template>
    <section class="relative bg-ink text-white">
        <HeroCarousel
            ref="carousel"
            :slides="hero.slides"
            :image-duration-ms="hero.imageDurationMs"
            :transition-ms="hero.transitionMs"
        />

        <div
            class="relative mx-auto max-w-6xl px-4 pb-16 pt-14 sm:px-6 sm:pb-20 sm:pt-24"
        >
            <h1
                class="max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl lg:text-6xl"
            >
                {{ hero.title }}
            </h1>

            <p class="mt-3 max-w-2xl text-lg font-medium text-brand-tint">
                {{ hero.lead }}
            </p>

            <p class="mt-4 max-w-2xl text-base leading-7 sm:mt-5 text-brand-tint">
                {{ hero.body }}
            </p>

            <p class="mt-3 flex items-start gap-2 text-base text-brand-tint sm:mt-4">
                <AppIcon name="shield" class="mt-0.5 h-5 w-5 shrink-0 text-brand-sky" />
                {{ hero.trust }}
            </p>

            <div class="mt-6 flex flex-col gap-3 sm:mt-8 sm:flex-row sm:flex-wrap sm:items-center sm:gap-4">
                <Link
                    :href="route(hero.primaryCta.routeName)"
                    class="inline-flex min-h-12 w-full items-center justify-center rounded-lg sm:w-auto bg-brand-sky px-6 py-3 text-base font-semibold text-ink transition hover:bg-brand-tint focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-sky"
                >
                    {{ hero.primaryCta.label }}
                </Link>
                <Link
                    :href="route(hero.secondaryCta.routeName)"
                    class="inline-flex min-h-12 w-full items-center justify-center rounded-lg sm:w-auto border border-white/40 bg-ink/60 px-6 py-3 text-base font-semibold text-white transition hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-sky"
                >
                    {{ hero.secondaryCta.label }}
                </Link>
            </div>
        </div>

        <div class="relative z-30 -mt-8 flex justify-center pb-4 sm:-mt-12">
            <HeroCarouselControls
                :count="hero.slides.length"
                :active-index="carousel?.activeIndex ?? 0"
                :paused="carousel?.userPaused ?? false"
                @select="carousel?.goToSlide($event)"
                @toggle-pause="carousel?.toggleUserPause()"
            />
        </div>

        <div class="relative z-20 mx-auto -mb-10 max-w-6xl px-4 sm:px-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div
                    v-for="tab in hero.tabs"
                    :key="tab.title"
                    class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <AppIcon :name="tab.icon" class="h-6 w-6 text-brand" />
                    <p class="mt-3 text-base font-semibold text-ink">
                        {{ tab.title }}
                    </p>
                    <p class="mt-1 text-base text-slate">{{ tab.text }}</p>
                </div>
            </div>
        </div>
    </section>
</template>
