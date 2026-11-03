<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { landing } from '@/content/landing';
import { Link } from '@inertiajs/vue3';

const { privacy } = landing;
</script>

<template>
    <section class="bg-surface py-16 sm:py-20">
        <div class="mx-auto max-w-3xl px-4 text-center sm:px-6">
            <AppIcon name="shield" class="mx-auto h-10 w-10 text-brand" />
            <h2 class="mt-4 text-2xl font-bold text-ink sm:text-3xl">
                {{ privacy.title }}
            </h2>

            <ul
                class="mt-6 space-y-3 text-left text-base leading-7 text-slate"
            >
                <li
                    v-for="(point, index) in privacy.points"
                    :key="index"
                    class="flex items-start gap-2"
                >
                    <AppIcon
                        name="check"
                        class="mt-0.5 h-4 w-4 shrink-0 text-brand"
                    />
                    <span>{{ point }}</span>
                </li>
            </ul>

            <Link
                href="/privacy-policy"
                class="mt-6 inline-flex min-h-11 items-center gap-1 text-base font-semibold text-brand hover:text-brand-dark"
            >
                Read the Data Privacy Policy
                <AppIcon name="arrow-right" class="h-4 w-4" />
            </Link>
        </div>
    </section>
</template>
