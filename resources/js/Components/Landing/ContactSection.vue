<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { landing } from '@/content/landing';

const { contact } = landing;

const mapsHref = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(contact.address)}`;
</script>

<template>
    <section id="contact" class="bg-white py-16 sm:py-20">
        <div class="mx-auto max-w-5xl px-4 sm:px-6">
            <h2
                class="text-center text-2xl font-bold text-slate-900 sm:text-3xl"
            >
                Clinic Locations and Contact
            </h2>

            <div class="mt-10 grid gap-8 lg:grid-cols-2">
                <div class="space-y-4 text-sm text-slate-600">
                    <p class="flex items-start gap-2">
                        <AppIcon
                            name="map-pin"
                            class="mt-0.5 h-5 w-5 shrink-0 text-brand-700"
                        />
                        <span>{{ contact.address }}</span>
                    </p>
                    <p class="flex items-center gap-2">
                        <AppIcon
                            name="document"
                            class="h-5 w-5 shrink-0 text-brand-700"
                        />
                        <a
                            :href="`mailto:${contact.email}`"
                            class="hover:text-brand-700 hover:underline"
                        >
                            {{ contact.email }}
                        </a>
                    </p>
                    <p class="flex items-center gap-2">
                        <AppIcon
                            name="bell"
                            class="h-5 w-5 shrink-0 text-brand-700"
                        />
                        <span
                            >Trunkline {{ contact.trunkline }}, local
                            {{ contact.clinicLocal }}</span
                        >
                    </p>
                    <p class="flex items-center gap-2 text-slate-500">
                        <AppIcon
                            name="hourglass"
                            class="h-5 w-5 shrink-0 text-brand-700"
                        />
                        <span>{{ contact.hours }}</span>
                    </p>

                    <a
                        :href="mapsHref"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800"
                    >
                        Get Directions
                        <AppIcon name="arrow-right" class="h-4 w-4" />
                    </a>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"
                        >
                            <tr>
                                <th class="px-4 py-3 font-semibold">Clinic</th>
                                <th class="px-4 py-3 font-semibold">
                                    Extension
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="clinic in contact.clinics"
                                :key="clinic.name"
                            >
                                <td class="px-4 py-3 text-slate-700">
                                    {{ clinic.name }}
                                </td>
                                <td class="px-4 py-3 text-slate-500">
                                    {{ clinic.extension }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</template>
