<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ReportFilterBar from '@/Components/Reports/ReportFilterBar.vue';
import ReportCanvas from '@/Components/Reports/ReportCanvas.vue';
import DataTable from '@/Components/Reports/DataTable.vue';

defineOptions({ layout: ClinicStaffLayout });

interface ApeRow {
    name: string;
    college: string;
    status: string;
    passed: string;
    [key: string]: string | number;
}

interface SummaryRow {
    unit: string;
    total_registered: number;
    with_record: number;
    cleared: number;
    pending: number;
    compliance_pct: number;
    [key: string]: string | number;
}

type PersonType = 'students' | 'student_assistants' | 'employees';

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
    academic_years: string[];
    unitOptions: string[];
    filters: { academic_year?: string; person_type?: PersonType; unit?: string; compliance_status?: string };
    columns: { key: string; label: string; align?: 'left' | 'right' | 'center' }[];
    rows: ApeRow[];
    summaryColumns: { key: string; label: string; align?: 'left' | 'right' | 'center' }[];
    summaryRows: SummaryRow[];
    preview: ReportPreview;
    approvers: { list: Approver[]; default_id: number | null };
}>();

const selectedYear = ref<string>(props.filters.academic_year || '');
const selectedPersonType = ref<PersonType>(props.filters.person_type || 'students');
const selectedUnit = ref<string>(props.filters.unit || '');
const selectedStatus = ref<string>(props.filters.compliance_status || 'all');

// Changing person type invalidates the previous unit choice (a college id means
// nothing on the employees view), so reset it rather than send a stale filter.
watch(selectedPersonType, () => {
    selectedUnit.value = '';
});

const unitLabel = computed(
    () => ({ students: 'College', student_assistants: 'Assigned Department', employees: 'Department / Office' })[selectedPersonType.value],
);

const exportParams = computed(() => ({
    academic_year: selectedYear.value || undefined,
    person_type: selectedPersonType.value,
    unit: selectedUnit.value || undefined,
    compliance_status: selectedStatus.value === 'all' ? undefined : selectedStatus.value,
}));

function runReport(): void {
    router.get(
        route('reports.ape-compliance'),
        {
            academic_year: selectedYear.value || undefined,
            person_type: selectedPersonType.value,
            unit: selectedUnit.value || undefined,
            compliance_status: selectedStatus.value === 'all' ? undefined : selectedStatus.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['rows', 'filters', 'columns', 'summaryRows', 'summaryColumns', 'unitOptions', 'preview'],
        },
    );
}
</script>

<template>
    <Head title="Annual Physical Exam Compliance Report" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Reports</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <ReportFilterBar
                :academic-terms="[]"
                :clinics="[]"
                current-report-key="ape-compliance"
                hide-date-filters
                hide-clinic-filter
                :approvers="approvers"
                :export-params="exportParams"
                @run="runReport"
            >
                <template #filters>
                    <div>
                        <label id="ape-report-person-type-label" class="block text-xs font-medium text-slate-500">Person Type</label>
                        <div class="mt-1 flex rounded-md border border-slate-300 p-0.5" role="group" aria-labelledby="ape-report-person-type-label">
                            <button
                                v-for="option in (['students', 'student_assistants', 'employees'] as PersonType[])"
                                :key="option"
                                type="button"
                                class="rounded px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                                :class="selectedPersonType === option ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                                @click="selectedPersonType = option"
                            >
                                {{ option === 'students' ? 'Students' : option === 'student_assistants' ? 'Student Assistants' : 'Employees' }}
                            </button>
                        </div>
                        <p v-if="selectedPersonType === 'students'" class="mt-1 text-xs text-slate-500">
                            Students include student assistants.
                        </p>
                    </div>
                    <div>
                        <label for="ape-report-academic-year" class="block text-xs font-medium text-slate-500">Academic Year</label>
                        <select id="ape-report-academic-year"
                            v-model="selectedYear"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="">Select year</option>
                            <option v-for="year in academic_years" :key="year" :value="year">
                                {{ year }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="ape-report-unit" class="block text-xs font-medium text-slate-500">{{ unitLabel }}</label>
                        <select id="ape-report-unit"
                            v-model="selectedUnit"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="">All</option>
                            <option v-for="unit in unitOptions" :key="unit" :value="unit">
                                {{ unit }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="ape-report-status" class="block text-xs font-medium text-slate-500">Status</label>
                        <select id="ape-report-status"
                            v-model="selectedStatus"
                            class="mt-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="all">All</option>
                            <option value="pending">Pending</option>
                            <option value="cleared">Cleared</option>
                        </select>
                    </div>
                </template>
            </ReportFilterBar>

            <ReportCanvas title="Annual Physical Exam Compliance Report" v-bind="preview">
                <h2 class="mb-2 text-sm font-semibold text-slate-700">Totals by {{ unitLabel.toLowerCase() }}</h2>
                <DataTable :columns="summaryColumns" :rows="summaryRows" />
                <p class="mt-2 text-xs text-slate-500">
                    Total registered counts active registered accounts, not official HR or registrar headcount.
                </p>

                <h2 class="mt-8 mb-2 text-sm font-semibold text-slate-700">Detail</h2>
                <DataTable :columns="columns" :rows="rows" />
            </ReportCanvas>
        </div>
    </div>
</template>
