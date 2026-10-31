<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface ExpiringMedicineRow {
    item_name: string;
    batch_number: string;
    current_stock: number;
    expiry_date: string;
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
    clinics: { id: number; name: string }[];
    filters: { clinic_id?: number | null; expiry_window?: string; expiry_from?: string; expiry_to?: string };
    rows: ExpiringMedicineRow[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
}>();

const canPickClinic = computed(() => usePage().props.auth.staff?.clinic_branch == null);

const windowOptions = [
    { value: 'next_week', label: 'Next week' },
    { value: 'next_month', label: 'Next month' },
    { value: '3_months', label: '3 months' },
    { value: '6_months', label: '6 months' },
    { value: '12_months', label: '12 months' },
    { value: 'custom', label: 'Custom range' },
];

const selectedWindow = ref<string>(props.filters.expiry_window || 'next_month');
const customFrom = ref<string>(props.filters.expiry_from || '');
const customTo = ref<string>(props.filters.expiry_to || '');

const serverErrors = computed(() => (usePage().props?.errors ?? {}) as Record<string, string>);

const exportParams = computed(() => ({
    clinic_id: props.filters.clinic_id,
    expiry_window: selectedWindow.value,
    expiry_from: selectedWindow.value === 'custom' ? customFrom.value : undefined,
    expiry_to: selectedWindow.value === 'custom' ? customTo.value : undefined,
}));

const columns = [
    { key: 'item_name', label: 'Item Name' },
    { key: 'batch_number', label: 'Batch Number' },
    { key: 'current_stock', label: 'Current Stock', align: 'right' as const },
    { key: 'expiry_date', label: 'Expiry Date' },
    { key: 'status', label: 'Status', align: 'center' as const },
];

function runReport(payload: { start_date: string; end_date: string; clinic_id: number | null }): void {
    router.get(
        route('reports.expiring-medicines'),
        {
            clinic_id: payload.clinic_id,
            expiry_window: selectedWindow.value,
            expiry_from: selectedWindow.value === 'custom' ? customFrom.value : undefined,
            expiry_to: selectedWindow.value === 'custom' ? customTo.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters', 'preview', 'errors'],
        },
    );
}
</script>

<template>
    <Head title="Expiring Medicines List (Batches)" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="[]"
                :clinics="clinics"
                current-report-key="expiring-medicines"
                hide-date-filters
                :hide-clinic-filter="!canPickClinic"
                :approvers="approvers"
                :export-params="exportParams"
                @run="runReport"
            >
                <template #filters>
                    <div>
                        <label for="expiring-report-window" class="block text-xs font-medium text-slate-500">Time to Expiry</label>
                        <select id="expiring-report-window"
                            v-model="selectedWindow"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option v-for="option in windowOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <p v-if="serverErrors.expiry_window" class="mt-1 text-xs text-red-600">{{ serverErrors.expiry_window }}</p>
                    </div>

                    <template v-if="selectedWindow === 'custom'">
                        <div>
                            <label for="expiring-report-from" class="block text-xs font-medium text-slate-500">From</label>
                            <input id="expiring-report-from" type="date" v-model="customFrom"
                                class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <p v-if="serverErrors.expiry_from" class="mt-1 text-xs text-red-600">{{ serverErrors.expiry_from }}</p>
                        </div>
                        <div>
                            <label for="expiring-report-to" class="block text-xs font-medium text-slate-500">To</label>
                            <input id="expiring-report-to" type="date" v-model="customTo"
                                class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <p v-if="serverErrors.expiry_to" class="mt-1 text-xs text-red-600">{{ serverErrors.expiry_to }}</p>
                        </div>
                    </template>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="Expiring Medicines List (Batches)" v-bind="preview">
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
