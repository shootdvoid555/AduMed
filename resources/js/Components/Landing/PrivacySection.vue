<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { landing } from '@/content/landing';
import { Link } from '@inertiajs/vue3';

const { privacy } = landing;
</script>

<template>
    <section class="bg-slate-50 py-16 sm:py-20">
        <div class="mx-auto max-w-3xl px-4 text-center sm:px-6">
            <AppIcon name="shield" class="mx-auto h-10 w-10 text-brand-700" />
            <h2 class="mt-4 text-2xl font-bold text-slate-900 sm:text-3xl">
                {{ privacy.title }}
            </h2>

            <ul
                class="mt-6 space-y-3 text-left text-sm leading-6 text-slate-600"
            >
                <li
                    v-for="(point, index) in privacy.points"
                    :key="index"
                    class="flex items-start gap-2"
                >
                    <AppIcon
                        name="check"
                        class="mt-0.5 h-4 w-4 shrink-0 text-brand-700"
                    />
                    <span>{{ point }}</span>
                </li>
            </ul>

            <Link
                href="/privacy-policy"
                class="mt-6 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800"
            >
                Read the Data Privacy Policy
                <AppIcon name="arrow-right" class="h-4 w-4" />
            </Link>
        </div>
    </section>
</template>
