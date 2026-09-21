<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface ProviderRow {
    provider_name: string;
    role: string;
    total_appointments: number;
    completion_rate: number;
    [key: string]: string | number;
}

const props = defineProps<{
    academicTerms: { id: number; school_year: string; semester: string; start_date: string; end_date: string; is_active: boolean; periods: any[] }[];
    clinics: { id: number; name: string }[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: ProviderRow[];
}>();

const columns = [
    { key: 'provider_name', label: 'Provider Name' },
    { key: 'role', label: 'Role (Physician / Dentist)' },
    { key: 'total_appointments', label: 'Total Appointments Handled', align: 'right' as const },
    { key: 'completion_rate', label: 'Completion Rate (%)', align: 'right' as const },
];

const timeframe = computed(() => {
    if (!props.filters.start_date || !props.filters.end_date) {
        return undefined;
    }
    return `${props.filters.start_date} to ${props.filters.end_date}`;
});

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.provider-utilization'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters'],
    });
}
</script>

<template>
    <Head title="Provider Schedule Utilization" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="provider-utilization"
                @run="runReport"
            />

            <ReportCanvas title="Provider Schedule Utilization" :timeframe="timeframe">
                <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-700">
                    <strong>Note:</strong> Appointments are attributed by branch and specialty, not by individual provider — the system does not yet record which staff member handled each visit.
                </div>
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
