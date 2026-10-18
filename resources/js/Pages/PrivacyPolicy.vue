<script setup lang="ts">
import SiteFooter from '@/Components/SiteFooter.vue';
import SiteHeader from '@/Components/SiteHeader.vue';
import {
    privacyPolicyEffectiveDate,
    privacyPolicySections,
    privacyPolicyVersion,
} from '@/data/privacyPolicyContent';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Data Privacy Policy" />

    <div class="flex min-h-screen flex-col bg-slate-50">
        <SiteHeader />

        <main class="flex-1">
            <div
                class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:grid lg:grid-cols-[1fr_220px] lg:gap-10"
            >
                <article class="mx-auto w-full max-w-[800px]">
                    <h1 class="text-3xl font-bold text-slate-900">
                        Data Privacy Policy
                    </h1>
                    <p class="mt-2 text-sm text-slate-500">
                        ACMS: Web-based Medical Information and Appointment
                        Scheduling System with Outbreak Warning
                    </p>
                    <p class="mt-4 text-sm text-slate-500">
                        Effective date:
                        {{ privacyPolicyEffectiveDate }} &middot; Version
                        {{ privacyPolicyVersion }}
                    </p>

                    <div class="mt-10 space-y-10">
                        <section
                            v-for="section in privacyPolicySections"
                            :id="section.id"
                            :key="section.id"
                            class="scroll-mt-24"
                        >
                            <h2
                                v-if="section.heading"
                                class="text-xl font-semibold text-slate-900"
                            >
                                {{ section.heading }}
                            </h2>

                            <p
                                v-for="(paragraph, index) in section.paragraphs"
                                :key="index"
                                class="mt-3 text-sm leading-7 text-slate-700"
                            >
                                {{ paragraph }}
                            </p>

                            <ul
                                v-if="section.bullets"
                                class="mt-3 list-disc space-y-1.5 pl-5 text-sm leading-7 text-slate-700"
                            >
                                <li
                                    v-for="(bullet, index) in section.bullets"
                                    :key="index"
                                >
                                    {{ bullet }}
                                </li>
                            </ul>
                        </section>
                    </div>

                    <p
                        class="mt-12 text-center text-xs uppercase tracking-[0.15em] text-slate-400"
                    >
                        End of Data Privacy Policy
                    </p>
                </article>

                <aside class="hidden lg:block">
                    <nav
                        aria-label="Table of contents"
                        class="sticky top-24 text-sm"
                    >
                        <h2
                            class="text-xs font-semibold uppercase tracking-wider text-slate-400"
                        >
                            On this page
                        </h2>
                        <ul
                            class="mt-3 space-y-2 border-l border-slate-200 pl-3"
                        >
                            <li
                                v-for="section in privacyPolicySections.filter(
                                    (s) => s.heading,
                                )"
                                :key="section.id"
                            >
                                <a
                                    :href="`#${section.id}`"
                                    class="text-slate-500 transition hover:text-brand-700"
                                >
                                    {{ section.heading }}
                                </a>
                            </li>
                        </ul>
                    </nav>
                </aside>
            </div>
        </main>

        <SiteFooter />
    </div>
</template>
