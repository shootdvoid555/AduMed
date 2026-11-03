<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { prefersReducedMotion } from '@/composables/useInView';
import type { HeroSlide } from '@/content/landing';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    slides: HeroSlide[];
    imageDurationMs: number;
    transitionMs: number;
}>();

const activeIndex = ref(0);
const videoRef = ref<HTMLVideoElement | null>(null);
const userPaused = ref(false);
const tabHidden = ref(
    typeof document !== 'undefined' ? document.hidden : false,
);
const reduced = prefersReducedMotion();

let imageTimer: ReturnType<typeof setTimeout> | undefined;
let stuckTimer: ReturnType<typeof setTimeout> | undefined;
let videoPlayingFired = false;
let imagesPreloaded = false;

function clearTimers() {
    clearTimeout(imageTimer);
    clearTimeout(stuckTimer);
}

function preloadImages() {
    if (imagesPreloaded) return;
    imagesPreloaded = true;
    props.slides.forEach((slide) => {
        const src = slide.type === 'image' ? slide.src : slide.fallbackImage;
        const img = new Image();
        img.src = src;
    });
}

function scheduleCurrent() {
    const slide = props.slides[activeIndex.value];
    if (!slide) return;

    if (slide.type === 'image') {
        imageTimer = setTimeout(advance, props.imageDurationMs);
        return;
    }

    videoPlayingFired = false;
    if (videoRef.value) {
        videoRef.value.currentTime = 0;
        videoRef.value.play().catch(() => advance());
    }
    stuckTimer = setTimeout(() => {
        if (!videoPlayingFired) advance();
    }, 6000);
}

function activateSlide(index: number) {
    clearTimers();
    activeIndex.value = index;
    if (reduced || tabHidden.value || userPaused.value) return;
    scheduleCurrent();
}

function advance() {
    activateSlide((activeIndex.value + 1) % props.slides.length);
}

function goToSlide(index: number) {
    activateSlide(index);
}

function toggleUserPause() {
    userPaused.value = !userPaused.value;
    if (userPaused.value) {
        clearTimers();
        videoRef.value?.pause();
    } else {
        scheduleCurrent();
    }
}

function onVideoPlaying() {
    videoPlayingFired = true;
    clearTimeout(stuckTimer);
    preloadImages();
}

function handleVisibility() {
    tabHidden.value = document.hidden;
    if (tabHidden.value) {
        clearTimers();
        videoRef.value?.pause();
    } else if (!userPaused.value && !reduced) {
        scheduleCurrent();
    }
}

onMounted(() => {
    document.addEventListener('visibilitychange', handleVisibility);
    if (!reduced) scheduleCurrent();
});

onBeforeUnmount(() => {
    clearTimers();
    document.removeEventListener('visibilitychange', handleVisibility);
});
</script>

<template>
    <div class="absolute inset-0 overflow-hidden">
        <div
            class="flex h-full"
            :style="{
                transform: `translateX(-${activeIndex * 100}%)`,
                transitionProperty: 'transform',
                transitionDuration: `${transitionMs}ms`,
                transitionTimingFunction: 'ease-in-out',
                willChange: 'transform',
            }"
        >
            <div
                v-for="(slide, index) in slides"
                :key="index"
                class="h-full w-full shrink-0"
            >
                <video
                    v-if="slide.type === 'video' && !reduced"
                    :ref="(el) => (videoRef = el as HTMLVideoElement | null)"
                    class="h-full w-full object-cover object-center"
                    muted
                    playsinline
                    :aria-hidden="activeIndex !== index"
                    @playing="onVideoPlaying"
                    @ended="advance"
                    @error="advance"
                >
                    <source :src="slide.src" type="video/mp4" />
                </video>
                <img
                    v-else
                    :src="
                        slide.type === 'video' ? slide.fallbackImage : slide.src
                    "
                    :alt="slide.type === 'image' ? slide.alt : ''"
                    class="h-full w-full object-cover object-center"
                />
            </div>
        </div>

        <div
            class="absolute inset-0 bg-gradient-to-t from-ink via-ink/75 to-ink/35"
        />

        <!-- Controls sit above the hero content (z-30) at the top, clear of the quick-link cards that overlap the bottom edge -->
        <div class="absolute inset-x-0 top-2 z-30 flex justify-center">
            <div class="flex items-center rounded-full bg-ink/60 px-1">
                <button
                    v-for="(slide, index) in slides"
                    :key="index"
                    type="button"
                    class="inline-flex h-11 w-11 items-center justify-center rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-4px] focus-visible:outline-brand-sky"
                    :aria-label="`Go to slide ${index + 1} of ${slides.length}`"
                    :aria-current="activeIndex === index ? 'true' : undefined"
                    @click="goToSlide(index)"
                >
                    <span
                        class="block h-2.5 w-2.5 rounded-full transition"
                        :class="
                            activeIndex === index
                                ? 'bg-white'
                                : 'bg-white/50 hover:bg-white/70'
                        "
                    />
                </button>
                <button
                    type="button"
                    class="inline-flex h-11 w-11 items-center justify-center rounded-full text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-4px] focus-visible:outline-brand-sky"
                    :aria-label="
                        userPaused ? 'Play carousel' : 'Pause carousel'
                    "
                    @click="toggleUserPause"
                >
                    <span
                        class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-white/20 transition hover:bg-white/30"
                    >
                        <AppIcon
                            :name="userPaused ? 'play' : 'pause'"
                            class="h-3.5 w-3.5"
                        />
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
