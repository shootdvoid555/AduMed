<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import LandingImage from '@/Components/Landing/LandingImage.vue';
import { prefersReducedMotion, useInView } from '@/composables/useInView';
import { landing } from '@/content/landing';
import { ref, watch } from 'vue';

const { about } = landing;

const sectionRef = ref<HTMLElement | null>(null);
const videoRef = ref<HTMLVideoElement | null>(null);
const videoErrored = ref(false);

const { isInView } = useInView(sectionRef);
const reduced = prefersReducedMotion();

watch(isInView, (inView) => {
    if (inView && !reduced && !videoErrored.value) {
        videoRef.value?.play();
    }
});
</script>

<template>
    <section
        ref="sectionRef"
        class="relative isolate min-h-[560px] overflow-hidden bg-brand-dark md:min-h-[520px]"
    >
        <div class="absolute inset-0">
            <video
                v-if="!videoErrored && !reduced"
                ref="videoRef"
                class="h-full w-full object-cover object-center"
                :poster="about.video.poster"
                muted
                loop
                playsinline
                preload="metadata"
                :aria-label="about.video.alt"
                @error="videoErrored = true"
            >
                <source :src="about.video.src" type="video/mp4" />
            </video>
            <LandingImage
                v-else
                :src="about.video.poster"
                :alt="about.video.alt"
                class="h-full w-full"
            />
        </div>

        <!-- Desktop: solid panel behind the text on the left, fading out toward the video -->
        <div
            class="absolute inset-0 hidden bg-gradient-to-r from-brand-tint from-45% via-brand-tint/85 via-60% to-transparent to-90% md:block"
        />
        <!-- Mobile: near-solid panel so text never sits on moving video -->
        <div
            class="absolute inset-0 bg-gradient-to-b from-brand-tint via-brand-tint/95 to-brand-tint/80 md:hidden"
        />

        <div
            class="relative mx-auto flex h-full max-w-6xl px-4 py-12 sm:px-6 sm:py-16"
        >
            <div
                class="flex max-w-[480px] flex-col justify-center text-left"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="text-sm font-semibold uppercase tracking-wide text-brand-dark"
                    >
                        {{ about.label }}
                    </span>
                    <a
                        href="#contact"
                        aria-label="Go to clinic locations and contact"
                        class="hidden h-11 w-11 items-center justify-center rounded-full border border-brand/40 text-brand-dark transition hover:bg-brand/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:inline-flex"
                    >
                        <AppIcon name="arrow-right" class="h-4 w-4" />
                    </a>
                </div>

                <div
                    class="mt-4 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:gap-4"
                >
                    <div class="h-14 w-14 shrink-0 sm:h-[110px] sm:w-[110px]">
                        <LandingImage
                            :src="about.logo.src"
                            :alt="about.logo.alt"
                            :width="about.logo.width"
                            :height="about.logo.height"
                            class="h-full w-full"
                        />
                    </div>
                    <h2
                        class="text-2xl font-light leading-tight text-ink sm:text-4xl"
                    >
                        <span
                            v-for="line in about.titleLines"
                            :key="line"
                            class="block"
                        >
                            {{ line }}
                        </span>
                    </h2>
                </div>

                <p
                    v-for="(paragraph, index) in about.body"
                    :key="index"
                    class="mt-6 text-base leading-7 text-ink"
                >
                    {{ paragraph }}
                </p>
            </div>
        </div>
    </section>
</template>
