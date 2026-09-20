<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface AcademicTerm {
    id: number;
    school_year: string;
    semester: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
    periods: { id: number; name: string; start_date: string; end_date: string }[];
}

interface DemographicsRow {
    college: string;
    total_patients: number;
    percentage: number;
    [key: string]: string | number;
}

const props = defineProps<{
    academicTerms: AcademicTerm[];
    clinics: { id: number; name: string }[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: DemographicsRow[];
}>();

const columns = [
    { key: 'college', label: 'College' },
    { key: 'total_patients', label: 'Total Patients Served', align: 'right' as const },
    { key: 'percentage', label: '% of Total Traffic', align: 'right' as const },
];

const timeframe = computed(() => {
    if (!props.filters.start_date || !props.filters.end_date) {
        return undefined;
    }
    return `${props.filters.start_date} to ${props.filters.end_date}`;
});

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.patient-demographics'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters'],
    });
}
</script>

<template>
    <Head title="Patient Demographics by College" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="mx-auto max-w-5xl space-y-4 px-4 sm:px-6 lg:px-8">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="patient-demographics"
                @run="runReport"
            />

            <ReportCanvas title="Patient Demographics by College" :timeframe="timeframe">
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
