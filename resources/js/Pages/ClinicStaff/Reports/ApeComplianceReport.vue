<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface ApeRow {
    name: string;
    college: string;
    status: string;
    passed: string;
    [key: string]: string | number;
}

const props = defineProps<{
    academic_years: string[];
    colleges: string[];
    filters: { academic_year?: string; college?: string; compliance_status?: string };
    rows: ApeRow[];
}>();

const selectedYear = ref<string>(props.filters.academic_year || '');
const selectedCollege = ref<string>(props.filters.college || '');
const selectedStatus = ref<string>(props.filters.compliance_status || 'all');

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'college', label: 'College / Department' },
    { key: 'status', label: 'Status' },
    { key: 'passed', label: 'Passed (Cleared)' },
];

function runReport(): void {
    router.get(
        route('reports.ape-compliance'),
        {
            academic_year: selectedYear.value || undefined,
            college: selectedCollege.value || undefined,
            compliance_status: selectedStatus.value === 'all' ? undefined : selectedStatus.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters'],
        },
    );
}
</script>

<template>
    <Head title="APE (Annual Physical Exam) Compliance Report" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="mx-auto max-w-5xl space-y-4 px-4 sm:px-6 lg:px-8">
            <ReportFilterBar
                :academic-terms="[]"
                :clinics="[]"
                current-report-key="ape-compliance"
                hide-date-filters
                hide-clinic-filter
                @run="runReport"
            >
                <template #filters>
                    <div>
                        <label class="block text-xs font-medium text-gray-500">Academic Year</label>
                        <select
                            v-model="selectedYear"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="">Select year</option>
                            <option v-for="year in academic_years" :key="year" :value="year">
                                {{ year }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500">College</label>
                        <select
                            v-model="selectedCollege"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="">All Colleges</option>
                            <option v-for="college in colleges" :key="college" :value="college">
                                {{ college }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500">Status</label>
                        <select
                            v-model="selectedStatus"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="all">All</option>
                            <option value="pending">Pending</option>
                            <option value="cleared">Cleared</option>
                        </select>
                    </div>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="APE (Annual Physical Exam) Compliance Report" timeframe="By academic year">
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
