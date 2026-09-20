<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import { reportsCatalog, reportCategories, type Report } from '@/reportsCatalog';
import AppIcon from '@/Components/AppIcon.vue';

defineOptions({ layout: ClinicStaffLayout });

const selectedCategory = ref<string | null>(null);
const lastVisited = ref<Record<string, string>>({});

const filteredReports = computed(() => {
    const category = selectedCategory.value;
    if (!category) {
        return reportsCatalog;
    }
    return reportsCatalog.filter((r) => r.category === category);
});

function getLastVisited(reportKey: string): string {
    const timestamp = lastVisited.value[reportKey];
    if (!timestamp) {
        return 'Never';
    }
    const date = new Date(timestamp);
    return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

function stampLastVisited(reportKey: string): void {
    const newLastVisited = { ...lastVisited.value, [reportKey]: new Date().toISOString() };
    localStorage.setItem('reportLastVisited', JSON.stringify(newLastVisited));
}

onMounted(() => {
    const stored = localStorage.getItem('reportLastVisited');
    if (stored) {
        try {
            lastVisited.value = JSON.parse(stored);
        } catch {
            // Ignore parse errors
        }
    }
});
</script>

<template>
    <Head title="Reports Center" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-4">
                <!-- Left Sidebar: Category Filter -->
                <div class="rounded-lg bg-white p-6 shadow-sm lg:col-span-1">
                    <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-700">
                        Report Categories
                    </h2>
                    <div class="space-y-2">
                        <button
                            type="button"
                            class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium transition"
                            :class="
                                selectedCategory === null
                                    ? 'bg-brand-700 text-white'
                                    : 'text-gray-700 hover:bg-gray-100'
                            "
                            @click="selectedCategory = null"
                        >
                            All Reports
                        </button>
                        <button
                            v-for="cat in reportCategories"
                            :key="cat.key"
                            type="button"
                            class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium transition"
                            :class="
                                selectedCategory === cat.key
                                    ? 'bg-brand-700 text-white'
                                    : 'text-gray-700 hover:bg-gray-100'
                            "
                            @click="selectedCategory = cat.key"
                        >
                            {{ cat.label }}
                        </button>
                    </div>
                </div>

                <!-- Main Area: Reports Table -->
                <div class="lg:col-span-3">
                    <div class="rounded-lg bg-white shadow-sm">
                        <table class="w-full">
                            <thead class="border-b border-gray-200 bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-700">
                                        Report Name
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-700">
                                        Last Visited
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-700">
                                        Created By
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-700">
                                        Action
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <tr v-for="report in filteredReports" :key="report.key" class="hover:bg-gray-50">
                                    <td class="px-6 py-4 text-sm font-medium text-gray-900">
                                        {{ report.name }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        {{ getLastVisited(report.key) }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        System Generated
                                    </td>
                                    <td class="px-6 py-4 text-sm">
                                        <Link
                                            v-if="report.built"
                                            :href="route(report.routeName)"
                                            @click="stampLastVisited(report.key)"
                                            class="inline-flex items-center rounded-md bg-brand-700 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-brand-800"
                                        >
                                            Open
                                        </Link>
                                        <span
                                            v-else
                                            class="inline-flex items-center rounded-md bg-gray-100 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-gray-400"
                                        >
                                            Coming Soon
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
