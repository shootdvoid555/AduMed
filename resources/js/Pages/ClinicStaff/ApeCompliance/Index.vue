<script setup lang="ts">
import ApeDetailModal from '@/Components/Ape/ApeDetailModal.vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import Pagination, { type PaginatorLink } from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextInput from '@/Components/TextInput.vue';
import { statusTone } from '@/statusTones';
import { useApeCompliance } from '@/composables/useApeCompliance';
import { useApeFeedback } from '@/composables/useApeFeedback';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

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
    records: {
        data: PatientRow[];
        from: number | null;
        to: number | null;
        total: number;
        last_page: number;
        links: PaginatorLink[];
    };
    filters: { tab: 'employee' | 'student'; search: string; status: 'all' | 'not_started' | 'pending' | 'cleared' };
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

const activeTab = ref(props.filters.tab);
const search = ref(props.filters.search);
const statusFilter = ref(props.filters.status);

// Local copy so a row's status/document counts can be patched in place
// after modal actions, instead of only refreshing the modal and leaving the
// outer table stale until the page is reloaded.
const rows = ref<PatientRow[]>([...props.records.data]);
watch(
    () => props.records.data,
    (data) => (rows.value = [...data]),
);

// Tab, search, status and paging are all server-side, so any change re-queries
// from page 1 (the page param is deliberately not sent).
const applyQuery = (): void => {
    const query: Record<string, string> = {};
    if (activeTab.value !== 'employee') query.tab = activeTab.value;
    if (search.value.trim()) query.search = search.value.trim();
    if (statusFilter.value !== 'all') query.status = statusFilter.value;
    if (props.academicYear) query.academic_year = props.academicYear;

    router.get(route('ape.compliance.index'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['records', 'filters'],
    });
};

let searchTimer: ReturnType<typeof setTimeout> | undefined;
const onSearchInput = (): void => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyQuery, 300);
};
onBeforeUnmount(() => clearTimeout(searchTimer));

const setTab = (tab: 'employee' | 'student'): void => {
    activeTab.value = tab;
    applyQuery();
};

const statusOptions = [
    { value: 'all', label: 'All' },
    { value: 'not_started', label: 'Not started' },
    { value: 'pending', label: 'Pending' },
    { value: 'cleared', label: 'Cleared' },
] as const;

const setStatus = (status: (typeof statusOptions)[number]['value']): void => {
    statusFilter.value = status;
    applyQuery();
};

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
        label: 'Pending Clearance',
        value: props.stats.pending,
        note: 'Not cleared yet, including those not started',
        cardBg: 'bg-amber-50',
        cardBorder: 'border-amber-300',
        iconColor: 'text-amber-700',
        glyph: 'exclamation-triangle',
    },
]);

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
const { feedbackByTest, setFeedback } = useApeFeedback();

// Guards refreshDetail() against out-of-order responses: if a physician
// marks two tests reviewed in quick succession, two overlapping requests can
// resolve out of order and let a stale response overwrite a newer one,
// leaving can_be_cleared stuck false. Only the most recently issued request
// is allowed to apply its result.
let refreshToken = 0;

const patchRowFromDetail = () => {
    if (!detail.value) return;
    const { patient, record, requiredTests } = detail.value;
    const index = rows.value.findIndex((row) => row.type === patient.type && String(row.id) === String(patient.id));
    if (index === -1) return;

    rows.value[index] = {
        ...rows.value[index],
        status: record.status,
        documents_uploaded: requiredTests.filter((t) => t.document !== null)
            .length,
        documents_required: requiredTests.length,
    };
};

// Kept so "Try again" can reopen the same record after a failed load.
let lastOpenedRow: PatientRow | null = null;

const openRow = async (row: PatientRow) => {
    lastOpenedRow = row;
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
        setFeedback(requiredTestId, 'success', `${label} uploaded successfully.`);
    } else {
        setFeedback(requiredTestId, 'error', error.value ?? 'Upload failed. Please try again.');
        error.value = null;
    }

    await refreshDetail();
};

const onCancelUpload = (requiredTestId: number) => {
    cancelUpload(requiredTestId);
};

const onDelete = async (documentId: number) => {
    const test = detail.value?.requiredTests.find((t) => t.document?.id === documentId);
    const label = test?.label ?? 'Document';

    const result = await deleteJson(
        route('ape.compliance.documents.destroy', { apeDocument: documentId }),
    );

    if (test) {
        if (result) {
            setFeedback(test.id, 'success', `${label} document deleted.`);
        } else {
            setFeedback(test.id, 'error', error.value ?? 'Delete failed. Please try again.');
            error.value = null;
        }
    }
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
            class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]"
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
                role="group"
                aria-label="Population"
                class="flex w-fit overflow-hidden rounded-lg border border-slate-300 bg-white text-sm font-semibold"
            >
                <button
                    type="button"
                    class="min-h-11 px-4 py-2"
                    :class="activeTab === 'employee' ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                    :aria-pressed="activeTab === 'employee'"
                    @click="setTab('employee')"
                >
                    Employee APE
                </button>
                <button
                    type="button"
                    class="min-h-11 px-4 py-2"
                    :class="activeTab === 'student' ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                    :aria-pressed="activeTab === 'student'"
                    @click="setTab('student')"
                >
                    Student Assistant APE
                </button>
            </div>

            <section class="grid gap-3 md:grid-cols-3">
                <article
                    v-for="card in statCards"
                    :key="card.label"
                    :class="[
                        'rounded-lg border p-4 shadow-sm',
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
                            class="rounded-lg bg-white p-3 shadow-sm"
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
                    aria-label="Search by name, ID, or department"
                    class="min-h-11 w-full max-w-md"
                    @input="onSearchInput"
                />
                <div
                    role="group"
                    aria-label="Filter by status"
                    class="flex w-fit overflow-hidden rounded-lg border border-slate-300 bg-white text-sm font-semibold"
                >
                    <button
                        v-for="option in statusOptions"
                        :key="option.value"
                        type="button"
                        class="min-h-11 px-3 py-2"
                        :class="statusFilter === option.value ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                        :aria-pressed="statusFilter === option.value"
                        @click="setStatus(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                ID Number
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Name
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Department
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Overall Clearance Status
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Documents
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="row in rows"
                            :key="`${row.type}-${row.id}`"
                            class="cursor-pointer hover:bg-slate-50"
                            @click="openRow(row)"
                        >
                            <td class="px-4 py-3 text-slate-600">
                                {{ row.id }}
                            </td>
                            <td class="px-4 py-3 font-medium text-slate-900">
                                <!-- The whole row opens the record for mouse users;
                                     this button gives keyboard and screen reader users
                                     the same action. -->
                                <button
                                    type="button"
                                    class="rounded text-left font-medium text-slate-900 underline-offset-2 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
                                    aria-haspopup="dialog"
                                    @click.stop="openRow(row)"
                                >
                                    {{ row.name }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ row.department ?? '—' }}
                            </td>
                            <td class="px-4 py-3">
                                <StatusBadge :tone="statusTone(row.status)">{{ statusText(row.status) }}</StatusBadge>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ row.documents_uploaded }}/{{
                                    row.documents_required || '—'
                                }}
                            </td>
                        </tr>
                        <tr v-if="rows.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500">No records found.</td>
                        </tr>
                    </tbody>
                </table>
                <Pagination
                    :from="records.from"
                    :to="records.to"
                    :total="records.total"
                    :last-page="records.last_page"
                    :links="records.links"
                />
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
        :feedback-by-test="feedbackByTest"
        :error="error"
        @close="closeModal"
        @retry="lastOpenedRow && openRow(lastOpenedRow)"
        @upload="onUpload"
        @cancel-upload="onCancelUpload"
        @delete="onDelete"
        @add-test="onAddTest"
        @toggle-reviewed="onToggleReviewed"
        @update-remarks="onUpdateRemarks"
        @clear="onClear"
    />
</template>
