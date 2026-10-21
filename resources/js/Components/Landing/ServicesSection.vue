<script setup lang="ts">
import LandingImage from '@/Components/Landing/LandingImage.vue';
import { landing } from '@/content/landing';
</script>

<template>
    <section class="bg-slate-50 py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <h2
                class="text-center text-2xl font-bold text-slate-900 sm:text-3xl"
            >
                Services and Features
            </h2>

            <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="service in landing.services"
                    :key="service.title"
                    class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
                >
                    <div class="aspect-[4/3]">
                        <LandingImage
                            :src="service.image.src"
                            :alt="service.image.alt"
                            :width="service.image.width"
                            :height="service.image.height"
                        />
                    </div>
                    <div class="p-5">
                        <h3 class="text-base font-semibold text-slate-900">
                            {{ service.title }}
                        </h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">
                            {{ service.text }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
