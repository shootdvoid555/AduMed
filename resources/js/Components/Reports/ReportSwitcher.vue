<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { reportsCatalog, type Report } from '@/reportsCatalog';
import AppIcon from '@/Components/AppIcon.vue';

const props = defineProps<{
    currentReportKey?: string;
}>();

const isOpen = ref(false);
const searchQuery = ref('');

const currentReport = computed(() =>
    reportsCatalog.find((r) => r.key === props.currentReportKey),
);

const filteredReports = computed(() =>
    reportsCatalog.filter((report) =>
        report.name.toLowerCase().includes(searchQuery.value.toLowerCase()),
    ),
);

function selectReport(report: Report): void {
    isOpen.value = false;
    searchQuery.value = '';
    router.visit(route(report.routeName));
}

function toggleOpen(): void {
    isOpen.value = !isOpen.value;
    if (isOpen.value) {
        searchQuery.value = '';
    }
}
</script>

<template>
    <div class="relative w-64">
        <button
            type="button"
            @click="toggleOpen"
            class="flex w-full items-center justify-between rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2"
        >
            <span class="truncate">
                {{ currentReport?.name ?? 'Select report...' }}
            </span>
            <AppIcon name="chevron-right" class="h-4 w-4 shrink-0 text-slate-400" />
        </button>

        <div
            v-show="isOpen"
            class="absolute top-full z-50 mt-2 w-full rounded-md border border-slate-200 bg-white shadow-lg"
        >
            <div class="border-b border-slate-200 p-2">
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Search reports..."
                    class="w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    @click.stop
                />
            </div>
            <ul class="max-h-64 overflow-y-auto">
                <li v-for="report in filteredReports" :key="report.key">
                    <button
                        type="button"
                        class="block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-brand-50 focus:bg-brand-50 focus:outline-none"
                        :class="
                            report.key === props.currentReportKey ? 'bg-brand-50' : ''
                        "
                        @click="selectReport(report)"
                    >
                        {{ report.name }}
                    </button>
                </li>
            </ul>
            <div v-if="filteredReports.length === 0" class="px-4 py-3 text-center text-sm text-slate-500">
                No reports found
            </div>
        </div>

        <div
            v-show="isOpen"
            class="fixed inset-0 z-40"
            @click="isOpen = false"
        />
    </div>
</template>
