<script setup lang="ts">
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { contact } from '@/content/contact';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const currentYear = computed(() => new Date().getFullYear());

const services = [
    'Medical Consultation',
    'Dental Consultation',
    'Online Appointment Scheduling',
    'Annual Physical Examination (APE) Compliance',
    'Health Monitoring and Outbreak Alerts',
    'Medicines and Supplies Dispensing',
];
</script>

<template>
    <footer class="bg-brand-dark text-brand-tint">
        <div
            class="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:grid-cols-2 sm:px-6 lg:grid-cols-4"
        >
            <div>
                <div class="flex items-center gap-3">
                    <ApplicationLogo class="h-10 w-10" />
                    <span class="text-base font-semibold text-white"
                        >AdU CMS</span
                    >
                </div>
                <p class="mt-4 text-sm leading-6 text-brand-tint">
                    Web-based medical information and appointment scheduling
                    system for Adamson University clinics.
                </p>
            </div>

            <div>
                <h3
                    class="text-sm font-semibold uppercase tracking-wider text-white"
                >
                    Services
                </h3>
                <ul class="mt-4 space-y-2 text-sm text-brand-tint">
                    <li v-for="service in services" :key="service">
                        {{ service }}
                    </li>
                </ul>
            </div>

            <div>
                <h3
                    class="text-sm font-semibold uppercase tracking-wider text-white"
                >
                    Legal
                </h3>
                <ul class="mt-4 space-y-2 text-sm">
                    <li>
                        <Link
                            href="/privacy-policy"
                            class="inline-flex min-h-11 items-center text-brand-tint underline-offset-2 hover:text-white hover:underline"
                        >
                            Privacy Policy
                        </Link>
                    </li>
                </ul>
            </div>

            <div>
                <h3
                    class="text-sm font-semibold uppercase tracking-wider text-white"
                >
                    Contact
                </h3>
                <ul class="mt-4 space-y-2 text-sm text-brand-tint">
                    <li>{{ contact.address }}</li>
                    <li>
                        <a
                            :href="`mailto:${contact.email}`"
                            class="inline-flex min-h-11 items-center hover:text-white hover:underline"
                        >
                            {{ contact.email }}
                        </a>
                    </li>
                    <li>
                        Trunkline {{ contact.trunkline }}, local
                        {{ contact.clinicLocal }}
                    </li>
                </ul>
            </div>
        </div>

        <div class="border-t border-white/10">
            <div
                class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 py-4 text-xs text-brand-tint/80 sm:flex-row sm:px-6"
            >
                <p>
                    (c) {{ currentYear }} Adamson University Center for Health
                    Services. All rights reserved.
                </p>
                <Link
                    href="/privacy-policy"
                    class="inline-flex min-h-11 items-center hover:text-white hover:underline"
                    >Privacy Policy</Link
                >
            </div>
        </div>
    </footer>
</template>
