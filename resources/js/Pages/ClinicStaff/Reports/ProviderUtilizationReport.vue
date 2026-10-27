<script setup lang="ts">
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';
import { formatReportRange } from '@/composables/useReportFormat';

defineOptions({ layout: ClinicStaffLayout });

interface ProviderRow {
    clinic: string;
    service: string;
    total: number;
    completed: number;
    cancelled: number;
    missed: number;
    completion_rate: number;
    no_show_rate: number;
    [key: string]: string | number;
}

const props = defineProps<{
    academicTerms: { id: number; school_year: string; semester: string; start_date: string; end_date: string; is_active: boolean; periods: any[] }[];
    clinics: { id: number; name: string }[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: ProviderRow[];
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const columns = [
    { key: 'clinic', label: 'Clinic' },
    { key: 'service', label: 'Service' },
    { key: 'total', label: 'Total Booked', align: 'right' as const },
    { key: 'completed', label: 'Completed', align: 'right' as const },
    { key: 'cancelled', label: 'Cancelled', align: 'right' as const },
    { key: 'missed', label: 'Missed', align: 'right' as const },
    { key: 'completion_rate', label: 'Completion Rate (%)', align: 'right' as const },
    { key: 'no_show_rate', label: 'No-show Rate (%)', align: 'right' as const },
];

const timeframe = computed(() => formatReportRange(props.filters.start_date, props.filters.end_date));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.provider-utilization'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters'],
    });
}
</script>

<template>
    <Head title="Provider Service Utilization" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="provider-utilization"
                :hide-clinic-filter="!canPickClinic"
                :initial="filters"
                @run="runReport"
            />

            <ReportCanvas title="Provider Service Utilization" :timeframe="timeframe">
                <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-700">
                    <strong>Note:</strong> Appointments are attributed by branch and specialty, not by individual provider — the system does not yet record which staff member handled each visit.
                </div>
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
