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

const search = ref('');

const filteredReports = computed(() => {
    const category = selectedCategory.value;
    const term = search.value.trim().toLowerCase();
    return reportsCatalog.filter(
        (r) => (!category || r.category === category) && (!term || r.name.toLowerCase().includes(term)),
    );
});

function categoryLabel(key: string): string {
    return reportCategories.find((c) => c.key === key)?.label ?? key;
}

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

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mb-2">
                <h2 class="text-lg font-semibold text-gray-900">Report Library</h2>
                <p class="text-sm text-gray-500">
                    {{ filteredReports.length }}
                    {{ filteredReports.length === 1 ? 'report' : 'reports' }}
                </p>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-[13rem_1fr]">
                <!-- Category Filter -->
                <nav class="h-fit rounded-lg bg-white p-2 shadow-sm">
                    <button
                        v-for="cat in [{ key: null, label: 'All Reports' }, ...reportCategories]"
                        :key="cat.key ?? 'all'"
                        type="button"
                        class="block w-full rounded-md px-3 py-1.5 text-left text-sm font-medium transition"
                        :class="
                            selectedCategory === cat.key
                                ? 'bg-brand-700 text-white'
                                : 'text-gray-700 hover:bg-gray-100'
                        "
                        @click="selectedCategory = cat.key"
                    >
                        {{ cat.label }}
                    </button>
                </nav>

                <!-- Reports Table -->
                <div class="space-y-3">
                    <div class="relative w-full sm:max-w-sm">
                        <AppIcon
                            name="magnifying-glass"
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                        />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search reports by name..."
                            class="w-full rounded-md border-gray-300 pl-9 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        />
                    </div>
                    <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                        <table class="w-full">
                            <colgroup>
                                <col class="w-[30%]" />
                                <col class="w-[22%]" />
                                <col class="w-[14%]" />
                                <col class="w-[18%]" />
                                <col class="w-[16%]" />
                            </colgroup>
                            <thead class="border-b border-gray-200 bg-gray-50">
                                <tr>
                                    <th
                                        v-for="heading in ['Report Name', 'Category', 'Last Visited', 'Created By', 'Action']"
                                        :key="heading"
                                        class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-700"
                                    >
                                        {{ heading }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <tr v-for="report in filteredReports" :key="report.key" class="transition-colors hover:bg-gray-50/70">
                                    <td class="px-6 py-3 text-sm font-semibold text-gray-900">
                                        {{ report.name }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">
                                        {{ categoryLabel(report.category) }}
                                    </td>
                                    <td class="px-6 py-3 text-sm text-gray-600">
                                        {{ getLastVisited(report.key) }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">System Generated</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm">
                                        <Link
                                            v-if="report.built"
                                            :href="route(report.routeName)"
                                            @click="stampLastVisited(report.key)"
                                            class="font-medium text-brand-700 hover:text-brand-800 hover:underline"
                                        >
                                            View Report
                                        </Link>
                                        <span v-else class="text-xs font-medium text-gray-400">Coming Soon</span>
                                    </td>
                                </tr>
                                <tr v-if="filteredReports.length === 0">
                                    <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500">
                                        No reports match your search.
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
