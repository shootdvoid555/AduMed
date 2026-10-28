<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

type SourceView = 'all' | 'online' | 'walk_in';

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
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null; source?: SourceView; compare?: string; compare_start?: string; compare_end?: string };
    columns: { key: string; label: string; align?: 'left' | 'right' | 'center' }[];
    rows: Record<string, string | number>[];
    totals?: Record<string, string | number>;
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
    supportsCompare: boolean;
    availableCompare: CompareOption[];
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const selectedSource = ref<SourceView>(props.filters.source ?? 'all');

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: props.filters.clinic_id,
    source: selectedSource.value,
    compare: props.filters.compare,
    compare_start: props.filters.compare_start,
    compare_end: props.filters.compare_end,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null; compare: string; compare_start?: string; compare_end?: string }): void {
    router.get(
        route('reports.foot-traffic'),
        { ...payload, source: selectedSource.value },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters', 'columns', 'totals', 'preview'],
        },
    );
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
                :approvers="approvers"
                :export-params="exportParams"
                :supports-compare="supportsCompare"
                :available-compare="availableCompare"
                :compare-initial="filters"
                @run="runReport"
            >
                <template #filters>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Source</label>
                        <div class="mt-1 flex rounded-md border border-slate-300 p-0.5">
                            <button
                                v-for="option in (['all', 'online', 'walk_in'] as SourceView[])"
                                :key="option"
                                type="button"
                                class="rounded px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                                :class="selectedSource === option ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                                @click="selectedSource = option"
                            >
                                {{ option === 'all' ? 'All' : option === 'online' ? 'Online' : 'Walk-ins' }}
                            </button>
                        </div>
                    </div>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="Daily Clinic Foot Traffic" v-bind="preview">
                <DataTable :columns="columns" :rows="rows" :totals="totals" />
            </ReportCanvas>
        </div>
    </div>
</template>
