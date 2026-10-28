<script setup lang="ts">
import { computed, ref } from 'vue';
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
    id: number | null;
    name: string;
}

interface DiseaseRow {
    disease: string;
    total: number;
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
    clinicOptions: ClinicOption[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null };
    rows: DiseaseRow[];
    provenance?: { updated_at: string | null; last_consultation_at: string | null };
    scopeLabel: string;
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
}>();

// clinic_id is null whenever no option is picked (university-wide), so start from
// the server's resolved filter rather than defaulting to the first dropdown entry.
const selectedClinicId = ref<number | null>(props.filters.clinic_id ?? null);

const columns = [
    { key: 'disease', label: 'Disease / Symptom' },
    { key: 'total', label: 'Total Cases', align: 'right' as const },
];

const totalRecorded = computed(() => props.rows.reduce((sum, row) => sum + row.total, 0));

const totalSummary = computed(
    () => `Total recorded: ${totalRecorded.value.toLocaleString()} cases across ${props.rows.length} symptoms`,
);

const totals = computed(() => ({ disease: 'Total', total: totalRecorded.value }));

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: selectedClinicId.value,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(
        route('reports.disease-trend'),
        { ...payload, clinic_id: selectedClinicId.value },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters', 'scopeLabel', 'preview'],
        },
    );
}
</script>

<template>
    <Head title="Disease Trend Analysis" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="[]"
                current-report-key="disease-trend"
                hide-clinic-filter
                :initial="filters"
                :approvers="approvers"
                :export-params="exportParams"
                @run="runReport"
            >
                <template #filters>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Branch</label>
                        <select
                            v-model="selectedClinicId"
                            class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option v-for="option in clinicOptions" :key="option.id ?? 'all'" :value="option.id">
                                {{ option.name }}
                            </option>
                        </select>
                    </div>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="Disease Trend Analysis" v-bind="preview">
                <p class="text-sm font-semibold text-slate-700">{{ totalSummary }}</p>
                <DataTable :columns="columns" :rows="rows" :totals="totals" />
            </ReportCanvas>
        </div>
    </div>
</template>
