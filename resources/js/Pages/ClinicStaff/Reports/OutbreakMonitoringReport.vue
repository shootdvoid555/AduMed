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

interface ReportPreview {
    schoolYearLine?: string;
    rangeLine?: string;
    compareLine?: string;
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

interface CompareOption {
    value: string;
    label: string;
}

const props = defineProps<{
    academicTerms: AcademicTerm[];
    clinics: ClinicOption[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null; compare?: string; compare_start?: string; compare_end?: string };
    columns: { key: string; label: string; align?: 'left' | 'right' | 'center' }[];
    rows: Record<string, string | number>[];
    totals?: Record<string, string | number>;
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
    supportsCompare: boolean;
    availableCompare: CompareOption[];
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: props.filters.clinic_id,
    compare: props.filters.compare,
    compare_start: props.filters.compare_start,
    compare_end: props.filters.compare_end,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null; compare: string; compare_start?: string; compare_end?: string }): void {
    router.get(route('reports.outbreak-monitoring'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters', 'columns', 'totals', 'preview'],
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
                :supports-compare="supportsCompare"
                :available-compare="availableCompare"
                :compare-initial="filters"
                @run="runReport"
            />

            <ReportCanvas title="Outbreak Monitoring & Threshold Alerts" v-bind="preview">
                <p class="text-xs text-slate-500">
                    All recorded symptoms. The dashboard counts outbreak-tracked symptoms only, so totals can differ.
                    Status applies the outbreak rule only to outbreak-tracked symptoms; other symptoms show as Not tracked.
                </p>
                <DataTable :columns="columns" :rows="rows" :totals="totals" />
            </ReportCanvas>
        </div>
    </div>
</template>
