<script setup lang="ts">
import ApeDetailModal from '@/Components/Ape/ApeDetailModal.vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import TextInput from '@/Components/TextInput.vue';
import { useApeCompliance } from '@/composables/useApeCompliance';
import { useToast } from '@/composables/useToast';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type PatientRow = {
    type: 'student' | 'employee';
    id: string | number;
    name: string;
    department: string | null;
    status: string;
    documents_uploaded: number;
    documents_required: number;
};

const props = defineProps<{
    academicYear: string;
    employeeRecords: PatientRow[];
    studentAssistantRecords: PatientRow[];
    stats: { total: number; cleared: number; pending: number };
    testLabels: Record<string, string>;
}>();

const page = usePage();
const canManageTests = computed(() => {
    const role = (page.props.auth as { staff?: { role: string | null } }).staff
        ?.role;
    return (
        role === 'physician' || role === 'director' || role === 'super_admin'
    );
});

const activeTab = ref<'employee' | 'student'>('employee');
const search = ref('');
const statusFilter = ref<'all' | 'pending' | 'cleared'>('all');

// Local copies so a row's status/document counts can be patched in place
// after modal actions, instead of only refreshing the modal and leaving the
// outer table stale until a full page reload.
const employeeRows = ref<PatientRow[]>([...props.employeeRecords]);
const studentRows = ref<PatientRow[]>([...props.studentAssistantRecords]);

const statCards = computed<
    {
        label: string;
        value: number;
        note: string;
        cardBg: string;
        cardBorder: string;
        iconColor: string;
        glyph: IconName;
    }[]
>(() => [
    {
        label: 'Total Required',
        value: props.stats.total,
        note: `AY ${props.academicYear} APE submissions`,
        cardBg: 'bg-brand-50',
        cardBorder: 'border-brand-300',
        iconColor: 'text-brand-700',
        glyph: 'users',
    },
    {
        label: 'Fully Cleared',
        value: props.stats.cleared,
        note: 'All required tests submitted & verified',
        cardBg: 'bg-emerald-50',
        cardBorder: 'border-emerald-300',
        iconColor: 'text-emerald-700',
        glyph: 'check-circle',
    },
    {
        label: 'Pending / Incomplete',
        value: props.stats.pending,
        note: 'Missing one or more documents',
        cardBg: 'bg-amber-50',
        cardBorder: 'border-amber-300',
        iconColor: 'text-amber-700',
        glyph: 'exclamation-triangle',
    },
]);

const rows = computed(() =>
    activeTab.value === 'employee' ? employeeRows.value : studentRows.value,
);

const filteredRows = computed(() => {
    const q = search.value.trim().toLowerCase();
    return rows.value.filter((row) => {
        const matchesQuery =
            !q ||
            row.name.toLowerCase().includes(q) ||
            String(row.id).toLowerCase().includes(q) ||
            (row.department ?? '').toLowerCase().includes(q);

        const matchesStatus =
            statusFilter.value === 'all' ||
            (statusFilter.value === 'cleared'
                ? row.status === 'cleared'
                : row.status !== 'cleared');

        return matchesQuery && matchesStatus;
    });
});

const statusBadge = (status: string) =>
    ({
        cleared: 'bg-emerald-100 text-emerald-800',
        pending: 'bg-amber-100 text-amber-800',
        incomplete: 'bg-amber-100 text-amber-800',
        not_started: 'bg-slate-100 text-slate-600',
    })[status] ?? 'bg-slate-100 text-slate-600';

const statusText = (status: string) =>
    ({
        cleared: 'Fully Cleared',
        pending: 'Pending Clearance',
        incomplete: 'Pending Clearance',
        not_started: 'Not Started',
    })[status] ?? status;

// --- Detail modal state ---
const {
    isSubmitting,
    error,
    uploadProgress,
    getJson,
    postJson,
    patchJson,
    deleteJson,
    uploadFile,
    cancelUpload,
} = useApeCompliance();

type DetailPayload = {
    record: {
        id: number;
        academic_year: string;
        status: string;
        remarks: string | null;
        cleared_at: string | null;
        can_be_cleared: boolean;
    };
    patient: {
        type: 'student' | 'employee';
        id: string | number;
        name: string;
        department: string | null;
    };
    requiredTests: {
        id: number;
        test_type: string;
        label: string;
        is_default: boolean;
        document: any;
    }[];
    availableTestTypes: { value: string; label: string }[];
    pastRecords: any[];
};

const showModal = ref(false);
const detail = ref<DetailPayload | null>(null);
const modalRef = ref<InstanceType<typeof ApeDetailModal>>();
const { success: toastSuccess, error: toastError } = useToast();

// Guards refreshDetail() against out-of-order responses: if a physician
// marks two tests reviewed in quick succession, two overlapping requests can
// resolve out of order and let a stale response overwrite a newer one,
// leaving can_be_cleared stuck false. Only the most recently issued request
// is allowed to apply its result.
let refreshToken = 0;

const patchRowFromDetail = () => {
    if (!detail.value) return;
    const { patient, record, requiredTests } = detail.value;
    const target = patient.type === 'employee' ? employeeRows : studentRows;
    const index = target.value.findIndex(
        (row) =>
            row.type === patient.type && String(row.id) === String(patient.id),
    );
    if (index === -1) return;

    target.value[index] = {
        ...target.value[index],
        status: record.status,
        documents_uploaded: requiredTests.filter((t) => t.document !== null)
            .length,
        documents_required: requiredTests.length,
    };
};

const openRow = async (row: PatientRow) => {
    showModal.value = true;
    detail.value = null;
    const data = await getJson<DetailPayload>(
        route('ape.compliance.show', {
            patientType: row.type,
            patientNumber: row.id,
        }) + `?academic_year=${props.academicYear}`,
    );
    if (data) {
        detail.value = data;
        modalRef.value?.syncRemarksDraft();
    }
};

const refreshDetail = async () => {
    if (!detail.value) return;
    const token = ++refreshToken;
    const data = await getJson<DetailPayload>(
        route('ape.compliance.show', {
            patientType: detail.value.patient.type,
            patientNumber: detail.value.patient.id,
        }) + `?academic_year=${props.academicYear}`,
    );
    if (data && token === refreshToken) {
        detail.value = data;
        patchRowFromDetail();
    }
};

const closeModal = () => {
    showModal.value = false;
    detail.value = null;
};

const onUpload = async (requiredTestId: number, file: File) => {
    const label =
        detail.value?.requiredTests.find((t) => t.id === requiredTestId)
            ?.label ?? 'Document';

    const result = await uploadFile(
        route('ape.compliance.required-tests.document.store', {
            apeRequiredTest: requiredTestId,
        }),
        file,
        requiredTestId,
    );

    if (result) {
        toastSuccess(`${label} uploaded successfully.`);
    } else {
        toastError(error.value ?? 'Upload failed. Please try again.');
    }

    await refreshDetail();
};

const onCancelUpload = (requiredTestId: number) => {
    cancelUpload(requiredTestId);
};

const onDelete = async (documentId: number) => {
    await deleteJson(
        route('ape.compliance.documents.destroy', { apeDocument: documentId }),
    );
    await refreshDetail();
};

const onAddTest = async (testType: string) => {
    if (!detail.value) return;
    await postJson(
        route('ape.compliance.required-tests.store', {
            apeRecord: detail.value.record.id,
        }),
        { test_type: testType },
    );
    await refreshDetail();
};

const onToggleReviewed = async (requiredTestId: number, checked: boolean) => {
    await patchJson(
        route('ape.compliance.required-tests.review', {
            apeRequiredTest: requiredTestId,
        }),
        { reviewed: checked },
    );
    await refreshDetail();
};

const onUpdateRemarks = async (remarks: string) => {
    if (!detail.value) return;
    await patchJson(
        route('ape.compliance.remarks.update', {
            apeRecord: detail.value.record.id,
        }),
        { remarks },
    );
};

const onClear = async () => {
    if (!detail.value) return;
    await postJson(
        route('ape.compliance.clear', { apeRecord: detail.value.record.id }),
    );
    await refreshDetail();
};
</script>

<template>
    <Head title="APE Compliance" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-[28px] font-black tracking-tight text-[#18181B]"
        >
            Annual Physical Exam Tracking
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-4">
            <p class="text-sm text-slate-500">
                Academic Year {{ academicYear }} &middot; Compliance Dashboard
            </p>

            <div
                class="flex w-fit overflow-hidden rounded-lg border border-slate-300 bg-white text-sm font-semibold"
            >
                <button
                    type="button"
                    class="px-4 py-2"
                    :class="
                        activeTab === 'employee'
                            ? 'bg-brand-700 text-white'
                            : 'text-slate-600 hover:bg-slate-50'
                    "
                    @click="activeTab = 'employee'"
                >
                    Employee APE
                </button>
                <button
                    type="button"
                    class="px-4 py-2"
                    :class="
                        activeTab === 'student'
                            ? 'bg-brand-700 text-white'
                            : 'text-slate-600 hover:bg-slate-50'
                    "
                    @click="activeTab = 'student'"
                >
                    Student Assistant APE
                </button>
            </div>

            <section class="grid gap-3 md:grid-cols-3">
                <article
                    v-for="card in statCards"
                    :key="card.label"
                    :class="[
                        'rounded-2xl border p-4 shadow-sm',
                        card.cardBg,
                        card.cardBorder,
                    ]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p
                                class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500"
                            >
                                {{ card.label }}
                            </p>
                            <p
                                class="mt-2 text-4xl font-semibold tracking-tight text-slate-900"
                            >
                                {{ card.value }}
                            </p>
                            <p class="mt-3 text-xs text-slate-500">
                                {{ card.note }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl bg-white p-3 shadow-sm"
                            :class="card.iconColor"
                        >
                            <AppIcon :name="card.glyph" class="h-6 w-6" />
                        </div>
                    </div>
                </article>
            </section>

            <div class="flex flex-wrap items-center gap-3">
                <TextInput
                    v-model="search"
                    type="text"
                    placeholder="Search by Name, ID, or Department"
                    class="w-full max-w-md"
                />
                <div
                    class="flex w-fit overflow-hidden rounded-lg border border-slate-300 bg-white text-xs font-semibold"
                >
                    <button
                        v-for="option in ['all', 'pending', 'cleared'] as const"
                        :key="option"
                        type="button"
                        class="px-3 py-2 capitalize"
                        :class="
                            statusFilter === option
                                ? 'bg-brand-700 text-white'
                                : 'text-slate-600 hover:bg-slate-50'
                        "
                        @click="statusFilter = option"
                    >
                        {{ option }}
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th
                                class="px-4 py-3 text-left font-semibold text-gray-700"
                            >
                                ID Number
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-gray-700"
                            >
                                Name
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-gray-700"
                            >
                                Department
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-gray-700"
                            >
                                Overall Clearance Status
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-gray-700"
                            >
                                Documents
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr
                            v-for="row in filteredRows"
                            :key="`${row.type}-${row.id}`"
                            class="cursor-pointer hover:bg-slate-50"
                            @click="openRow(row)"
                        >
                            <td class="px-4 py-3 text-gray-600">
                                {{ row.id }}
                            </td>
                            <td class="px-4 py-3 font-medium text-gray-900">
                                {{ row.name }}
                            </td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ row.department ?? '—' }}
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="statusBadge(row.status)"
                                >
                                    {{ statusText(row.status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ row.documents_uploaded }}/{{
                                    row.documents_required || '—'
                                }}
                            </td>
                        </tr>
                        <tr v-if="filteredRows.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-6 text-center text-gray-500"
                            >
                                No records found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <ApeDetailModal
        ref="modalRef"
        :show="showModal"
        :can-manage-tests="canManageTests"
        :patient="detail?.patient ?? null"
        :record="detail?.record ?? null"
        :required-tests="detail?.requiredTests ?? []"
        :available-test-types="detail?.availableTestTypes ?? []"
        :past-records="detail?.pastRecords ?? []"
        :is-submitting="isSubmitting"
        :upload-progress="uploadProgress"
        :error="error"
        @close="closeModal"
        @upload="onUpload"
        @cancel-upload="onCancelUpload"
        @delete="onDelete"
        @add-test="onAddTest"
        @toggle-reviewed="onToggleReviewed"
        @update-remarks="onUpdateRemarks"
        @clear="onClear"
    />
</template>
