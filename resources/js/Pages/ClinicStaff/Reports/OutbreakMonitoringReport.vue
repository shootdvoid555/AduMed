<script setup lang="ts">
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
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
    status: string;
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
    clinics: ClinicOption[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: DiseaseRow[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const columns = [
    { key: 'disease', label: 'Disease / Condition' },
    { key: 'total', label: 'Cases in Date Range', align: 'right' as const },
    { key: 'status', label: 'Status', align: 'center' as const },
];

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: props.filters.clinic_id,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(route('reports.outbreak-monitoring'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters', 'preview'],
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
                :hide-clinic-filter="!canPickClinic"
                :initial="filters"
                :approvers="approvers"
                :export-params="exportParams"
                @run="runReport"
            />

            <ReportCanvas title="Outbreak Monitoring & Threshold Alerts" v-bind="preview">
                <p class="text-xs text-slate-500">
                    All recorded symptoms. The dashboard counts outbreak-tracked symptoms only, so totals can differ.
                    Status applies the outbreak rule only to outbreak-tracked symptoms; other symptoms show as Not tracked.
                </p>
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
