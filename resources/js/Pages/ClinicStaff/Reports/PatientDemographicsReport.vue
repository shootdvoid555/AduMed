<script setup lang="ts">
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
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
    unique_patients: number;
    total: number;
    completed: number;
    cancelled: number;
    missed: number;
    percentage: number;
    [key: string]: string | number;
}

interface ReportPreview {
    schoolYearLine?: string;
    rangeLine?: string;
    filterLines?: string[];
    generatedAt: string;
    generatedBy: string;
    generatedByRole?: string;
    approvedBy?: { name: string; role: string } | null;
}

interface Approver {
    id: number;
    name: string;
    role_label: string;
}

const props = defineProps<{
    academicTerms: AcademicTerm[];
    clinics: { id: number; name: string }[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: DemographicsRow[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const columns = [
    { key: 'college', label: 'College or Office' },
    { key: 'unique_patients', label: 'Unique Patients', align: 'right' as const },
    { key: 'total', label: 'Total Appointments', align: 'right' as const },
    { key: 'completed', label: 'Completed', align: 'right' as const },
    { key: 'cancelled', label: 'Cancelled', align: 'right' as const },
    { key: 'missed', label: 'Missed', align: 'right' as const },
    { key: 'percentage', label: 'Share %', align: 'right' as const },
];

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: props.filters.clinic_id,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.patient-demographics'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters', 'preview'],
    });
}
</script>

<template>
    <Head title="Patient Demographics by College" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="patient-demographics"
                :hide-clinic-filter="!canPickClinic"
                :initial="filters"
                :approvers="approvers"
                :export-params="exportParams"
                @run="runReport"
            />

            <ReportCanvas title="Patient Demographics by College" v-bind="preview">
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
