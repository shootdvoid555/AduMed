<script setup lang="ts">
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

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
    academicTerms: { id: number; school_year: string; semester: string; start_date: string; end_date: string; is_active: boolean; periods: any[] }[];
    clinics: { id: number; name: string }[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null; compare?: string; compare_start?: string; compare_end?: string };
    rows: ProviderRow[];
    byStaffColumns: { key: string; label: string; align?: 'left' | 'right' | 'center' }[];
    byStaffRows: Record<string, string | number>[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
    supportsCompare: boolean;
    availableCompare: CompareOption[];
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

const isComparing = computed(() => Boolean(props.filters.compare) && props.filters.compare !== 'none');

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: props.filters.clinic_id,
    compare: props.filters.compare,
    compare_start: props.filters.compare_start,
    compare_end: props.filters.compare_end,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null; compare: string; compare_start?: string; compare_end?: string }): void {
    router.get(route('reports.provider-utilization'), payload, {
        preserveState: true,
        preserveScroll: true,
        only: ['rows', 'filters', 'byStaffColumns', 'byStaffRows', 'preview'],
    });
}
</script>

<template>
    <Head title="Provider Utilization" />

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
                :approvers="approvers"
                :export-params="exportParams"
                :supports-compare="supportsCompare"
                :available-compare="availableCompare"
                :compare-initial="filters"
                @run="runReport"
            />

            <ReportCanvas title="Provider Utilization" v-bind="preview">
                <DataTable :columns="columns" :rows="rows" />

                <h2 class="mt-8 mb-2 text-sm font-semibold text-slate-700">By staff</h2>
                <p v-if="!isComparing" class="mb-2 text-xs text-slate-500">
                    Appointments completed before the system started recording which staff member handled each
                    visit appear as "Not recorded".
                </p>
                <DataTable :columns="byStaffColumns" :rows="byStaffRows" />
            </ReportCanvas>
        </div>
    </div>
</template>
