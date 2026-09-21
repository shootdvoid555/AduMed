<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface AcademicPeriod {
    id: number;
    name: string;
    start_date: string;
    end_date: string;
}

interface AcademicTerm {
    id: number;
    school_year: string;
    semester: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
    periods: AcademicPeriod[];
}

interface ClinicOption {
    id: number;
    name: string;
}

interface DiseaseRow {
    disease: string;
    total: number;
    [key: string]: string | number;
}

const props = defineProps<{
    academicTerms: AcademicTerm[];
    clinics: ClinicOption[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: DiseaseRow[];
}>();

const columns = [
    { key: 'disease', label: 'Disease / Condition' },
    { key: 'total', label: 'Cases in Date Range', align: 'right' as const },
    { key: 'status', label: 'Status', align: 'center' as const },
];

const timeframe = computed(() => {
    if (!props.filters.start_date || !props.filters.end_date) {
        return undefined;
    }
    return `${props.filters.start_date} to ${props.filters.end_date}`;
});

const rowsWithStatus = computed(() =>
    props.rows.map((row) => ({
        ...row,
        status:
            row.total > 50 ? 'Critical' : row.total > 20 ? 'Warning' : 'Normal',
    })),
);

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.outbreak-monitoring'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters'],
    });
}
</script>

<template>
    <Head title="Outbreak Monitoring & Threshold Alerts" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="outbreak-monitoring"
                @run="runReport"
            />

            <ReportCanvas title="Outbreak Monitoring & Threshold Alerts" :timeframe="timeframe">
                <DataTable :columns="columns" :rows="rowsWithStatus" />
            </ReportCanvas>
        </div>
    </div>
</template>
