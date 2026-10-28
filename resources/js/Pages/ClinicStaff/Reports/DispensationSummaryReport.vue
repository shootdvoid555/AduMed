<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';
import AlertBanner from '@/Components/AlertBanner.vue';

defineOptions({ layout: ClinicStaffLayout });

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
    categories: string[];
    filters: { start_date?: string; end_date?: string; clinic_id?: number | null; category?: string; compare?: string; compare_start?: string; compare_end?: string };
    columns: { key: string; label: string; align?: 'left' | 'right' | 'center' }[];
    rows: Record<string, string | number>[];
    totals?: Record<string, string | number>;
    warnings?: string[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
    supportsCompare: boolean;
    availableCompare: CompareOption[];
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const selectedCategory = ref<string>(props.filters.category || '');

const exportParams = computed(() => ({
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
    clinic_id: props.filters.clinic_id,
    category: selectedCategory.value || undefined,
    compare: props.filters.compare,
    compare_start: props.filters.compare_start,
    compare_end: props.filters.compare_end,
}));

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null; compare: string; compare_start?: string; compare_end?: string }): void {
    router.get(
        route('reports.dispensation-summary'),
        {
            ...payload,
            category: selectedCategory.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters', 'columns', 'totals', 'preview'],
        },
    );
}
</script>

<template>
    <Head title="Clinic Dispensation Summary" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="academicTerms"
                :clinics="clinics"
                current-report-key="dispensation-summary"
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
                        <label for="dispensation-report-category" class="block text-xs font-medium text-slate-500">Category</label>
                        <select id="dispensation-report-category"
                            v-model="selectedCategory"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="">All Categories</option>
                            <option v-for="cat in categories" :key="cat" :value="cat">
                                {{ cat }}
                            </option>
                        </select>
                    </div>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="Clinic Dispensation Summary" v-bind="preview">
                <AlertBanner v-if="warnings && warnings.length" tone="warning" class="mb-4">
                    <p v-for="warning in warnings" :key="warning">{{ warning }}</p>
                </AlertBanner>
                <DataTable :columns="columns" :rows="rows" :totals="totals" />
            </ReportCanvas>
        </div>
    </div>
</template>
