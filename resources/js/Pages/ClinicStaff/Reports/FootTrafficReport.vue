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

interface FootTrafficRow {
    date: string;
    total: number;
    completed: number;
    cancelled: number;
    missed: number;
    rejected: number;
    other: number;
    [key: string]: string | number;
}

const props = defineProps<{
    academicTerms: { id: number; school_year: string; semester: string; start_date: string; end_date: string; is_active: boolean; periods: any[] }[];
    clinics: { id: number; name: string }[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: FootTrafficRow[];
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const columns = [
    { key: 'date', label: 'Date' },
    { key: 'total', label: 'Total Booked', align: 'right' as const },
    { key: 'completed', label: 'Completed', align: 'right' as const },
    { key: 'cancelled', label: 'Cancelled', align: 'right' as const },
    { key: 'missed', label: 'Missed', align: 'right' as const },
    { key: 'rejected', label: 'Rejected', align: 'right' as const },
    { key: 'other', label: 'Pending / Upcoming', align: 'right' as const },
];

const timeframe = computed(() => formatReportRange(props.filters.start_date, props.filters.end_date));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.foot-traffic'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters'],
    });
}
</script>

<template>
    <Head title="Daily Clinic Foot Traffic" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="foot-traffic"
                :hide-clinic-filter="!canPickClinic"
                :initial="filters"
                @run="runReport"
            />

            <ReportCanvas title="Daily Clinic Foot Traffic" :timeframe="timeframe">
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
