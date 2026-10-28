<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface InventoryRow {
    item_name: string;
    category: string;
    critical_threshold: number;
    quantity: number;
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
    clinics: { id: number; name: string }[];
    categories: string[];
    filters: { clinic_id?: number | null; category?: string; stock_status?: string };
    rows: InventoryRow[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const selectedCategory = ref<string>(props.filters.category || '');
const selectedStockStatus = ref<string>(props.filters.stock_status || 'all');

const exportParams = computed(() => ({
    clinic_id: props.filters.clinic_id,
    category: selectedCategory.value || undefined,
    stock_status: selectedStockStatus.value === 'all' ? undefined : selectedStockStatus.value,
}));

const columns = [
    { key: 'item_name', label: 'Item Name' },
    { key: 'category', label: 'Category' },
    { key: 'critical_threshold', label: 'Critical Threshold', align: 'right' as const },
    { key: 'quantity', label: 'Current Quantity', align: 'right' as const },
];

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(
        route('reports.inventory-status'),
        {
            clinic_id: payload.clinic_id,
            category: selectedCategory.value || undefined,
            stock_status: selectedStockStatus.value === 'all' ? undefined : selectedStockStatus.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters', 'preview'],
        },
    );
}
</script>

<template>
    <Head title="Inventory Status Report" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="[]"
                :clinics="clinics"
                current-report-key="inventory-status"
                hide-date-filters
                :hide-clinic-filter="!canPickClinic"
                :approvers="approvers"
                :export-params="exportParams"
                @run="runReport"
            >
                <template #filters>
                    <div>
                        <label for="inventory-report-category" class="block text-xs font-medium text-slate-500">Category</label>
                        <select id="inventory-report-category"
                            v-model="selectedCategory"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="">All Categories</option>
                            <option v-for="cat in categories" :key="cat" :value="cat">
                                {{ cat }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="inventory-report-stock-status" class="block text-xs font-medium text-slate-500">Stock Status</label>
                        <select id="inventory-report-stock-status"
                            v-model="selectedStockStatus"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="all">All Stock</option>
                            <option value="in_stock">In Stock</option>
                            <option value="out_of_stock">Out of Stock</option>
                        </select>
                    </div>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="Inventory Status Report" v-bind="preview">
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
