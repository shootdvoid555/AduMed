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
const isPlaying = ref(false);

const { isInView } = useInView(sectionRef);

function play() {
    videoRef.value?.play();
    isPlaying.value = true;
}

function pause() {
    videoRef.value?.pause();
    isPlaying.value = false;
}

function togglePlayback() {
    isPlaying.value ? pause() : play();
}

watch(isInView, (inView) => {
    if (inView && !prefersReducedMotion() && !videoErrored.value) {
        play();
    }
});
</script>

<template>
    <section ref="sectionRef" class="bg-slate-50 py-16 sm:py-20">
        <div
            class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-6 lg:grid-cols-2 lg:items-center lg:gap-14"
        >
            <div class="order-1 lg:order-2">
                <div
                    class="relative aspect-video overflow-hidden rounded-2xl bg-gradient-to-br from-brand-100 to-sky-100 shadow-lg"
                >
                    <video
                        v-if="!videoErrored"
                        ref="videoRef"
                        class="h-full w-full object-cover"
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

                    <button
                        v-if="!videoErrored"
                        type="button"
                        class="absolute bottom-3 right-3 inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-brand-700 shadow transition hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500"
                        :aria-label="isPlaying ? 'Pause video' : 'Play video'"
                        @click="togglePlayback"
                    >
                        <AppIcon
                            :name="isPlaying ? 'pause' : 'play'"
                            class="h-5 w-5"
                        />
                    </button>
                </div>
            </div>

            <div class="order-2 lg:order-1">
                <LandingImage
                    :src="about.logo.src"
                    :alt="about.logo.alt"
                    :width="about.logo.width"
                    :height="about.logo.height"
                    class="h-[140px] w-[140px] rounded-full bg-white p-2 shadow-sm"
                />

                <h2 class="mt-5 text-2xl font-bold text-slate-900 sm:text-3xl">
                    {{ about.title }}
                </h2>

                <p
                    v-for="(paragraph, index) in about.body"
                    :key="index"
                    class="mt-4 text-sm leading-7 text-slate-600"
                >
                    {{ paragraph }}
                </p>

                <div class="mt-6 flex flex-wrap gap-2">
                    <span
                        v-for="value in about.values"
                        :key="value"
                        class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700"
                    >
                        {{ value }}
                    </span>
                </div>

                <p class="mt-6 text-sm font-medium text-slate-700">
                    {{ about.closing }}
                </p>
            </div>
        </div>
    </section>
</template>
