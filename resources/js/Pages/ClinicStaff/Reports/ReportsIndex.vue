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
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-7xl">
            <div class="mb-2">
                <h2 class="text-base font-semibold text-slate-900">Report Library</h2>
                <p class="text-sm text-slate-500">
                    {{ filteredReports.length }}
                    {{ filteredReports.length === 1 ? 'report' : 'reports' }}
                </p>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-[13rem_1fr]">
                <!-- Category Filter -->
                <nav class="flex h-fit flex-wrap gap-1 rounded-lg bg-white p-2 shadow-sm lg:block">
                    <button
                        v-for="cat in [{ key: null, label: 'All Reports' }, ...reportCategories]"
                        :key="cat.key ?? 'all'"
                        type="button"
                        class="block rounded-md px-3 py-2 text-left text-sm font-medium transition lg:w-full lg:py-1.5"
                        :class="
                            selectedCategory === cat.key
                                ? 'bg-brand-700 text-white'
                                : 'text-slate-700 hover:bg-slate-100'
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
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search reports by name..."
                            class="w-full rounded-md border-slate-300 pl-9 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        />
                    </div>
                    <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                        <table class="min-w-[40rem] w-full text-sm">
                            <colgroup>
                                <col class="w-[30%]" />
                                <col class="w-[22%]" />
                                <col class="w-[14%]" />
                                <col class="w-[18%]" />
                                <col class="w-[16%]" />
                            </colgroup>
                            <thead class="bg-slate-50">
                                <tr>
                                    <th
                                        v-for="heading in ['Report Name', 'Category', 'Last Visited', 'Created By', 'Action']"
                                        :key="heading"
                                        class="px-4 py-3 text-left font-semibold text-slate-700"
                                    >
                                        {{ heading }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="report in filteredReports" :key="report.key" class="transition-colors hover:bg-slate-50/70">
                                    <td class="px-4 py-3 text-sm font-semibold text-slate-900">
                                        {{ report.name }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-slate-600">
                                        {{ categoryLabel(report.category) }}
                                    </td>
                                    <td class="px-4 py-3 text-sm text-slate-600">
                                        {{ getLastVisited(report.key) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-slate-600">System Generated</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-sm">
                                        <Link
                                            v-if="report.built"
                                            :href="route(report.routeName)"
                                            @click="stampLastVisited(report.key)"
                                            class="font-medium text-brand-700 hover:text-brand-800 hover:underline"
                                        >
                                            View Report
                                        </Link>
                                        <span v-else class="text-xs font-medium text-slate-400">Coming Soon</span>
                                    </td>
                                </tr>
                                <tr v-if="filteredReports.length === 0">
                                    <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">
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
