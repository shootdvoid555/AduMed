<script setup lang="ts">
import ApeFileViewer, {
    type ViewerItem,
} from '@/Components/Ape/ApeFileViewer.vue';
import ApeLabTestCard from '@/Components/Ape/ApeLabTestCard.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import type { UploadProgress } from '@/composables/useApeCompliance';
import type { CardFeedback } from '@/composables/useApeFeedback';
import { computed, ref, useId } from 'vue';

// Unique per instance, so labels stay linked when this component renders more than once on a page.
const uid = useId();

type RequiredTestDocument = {
    id: number;
    original_filename: string;
    mime_type: string;
    file_size: number;
    uploaded_at: string | null;
    reviewed_at: string | null;
    reviewed_by: string | null;
};

type RequiredTest = {
    id: number;
    test_type: string;
    label: string;
    is_default: boolean;
    document: RequiredTestDocument | null;
};

type PastRecord = {
    id: number;
    academic_year: string;
    status: string;
    cleared_at: string | null;
    remarks: string | null;
    required_tests_count: number;
};

const props = defineProps<{
    show: boolean;
    canManageTests: boolean;
    patient: {
        type: 'student' | 'employee';
        id: string | number;
        name: string;
        department: string | null;
    } | null;
    record: {
        id: number;
        academic_year: string;
        status: string;
        remarks: string | null;
        cleared_at: string | null;
        can_be_cleared: boolean;
    } | null;
    requiredTests: RequiredTest[];
    availableTestTypes: { value: string; label: string }[];
    pastRecords: PastRecord[];
    isSubmitting: boolean;
    uploadProgress: Record<number, UploadProgress>;
    feedbackByTest: Record<number, CardFeedback>;
    error: string | null;
}>();

const emit = defineEmits<{
    close: [];
    retry: [];
    upload: [requiredTestId: number, file: File];
    'cancel-upload': [requiredTestId: number];
    delete: [documentId: number];
    'add-test': [testType: string];
    'toggle-reviewed': [requiredTestId: number, checked: boolean];
    'update-remarks': [remarks: string];
    clear: [];
}>();

const remarksDraft = ref('');
const selectedTestType = ref('');
const showPastRecords = ref(false);

const remarksChanged = computed(
    () => remarksDraft.value !== (props.record?.remarks ?? ''),
);

const confirmingRemarks = ref(false);

const startUpdateRemarks = () => {
    if (!remarksChanged.value) return;
    confirmingRemarks.value = true;
};

const confirmUpdateRemarks = () => {
    emit('update-remarks', remarksDraft.value);
    confirmingRemarks.value = false;
};

const syncRemarksDraft = () => {
    remarksDraft.value = props.record?.remarks ?? '';
};

defineExpose({ syncRemarksDraft });

const confirmingAddTest = ref(false);

const addTestLabel = computed(
    () =>
        props.availableTestTypes.find((t) => t.value === selectedTestType.value)
            ?.label ?? selectedTestType.value,
);

const startAddTest = () => {
    if (selectedTestType.value) confirmingAddTest.value = true;
};

const confirmAddTest = () => {
    if (selectedTestType.value) {
        emit('add-test', selectedTestType.value);
        selectedTestType.value = '';
    }
    confirmingAddTest.value = false;
};

const confirmingClear = ref(false);

const statusLabel = (status: string) =>
    ({
        cleared: 'Cleared',
        pending: 'Pending',
        incomplete: 'Incomplete',
        not_started: 'Not Started',
    })[status] ?? status;

// The viewer walks every test that has a document, so "Next" moves between
// the patient's files.
const testsWithDocument = computed(() =>
    props.requiredTests.filter((test) => test.document !== null),
);

const previewItems = computed<ViewerItem[]>(() =>
    testsWithDocument.value.map((test) => ({
        url: route('ape.compliance.documents.download', {
            apeDocument: test.document!.id,
        }),
        filename: test.document!.original_filename,
        mimeType: test.document!.mime_type,
        fileSize: test.document!.file_size,
    })),
);

const previewIndex = ref(0);
const showPreview = ref(false);

const openPreview = (test: RequiredTest) => {
    previewIndex.value = Math.max(
        0,
        testsWithDocument.value.findIndex((t) => t.id === test.id),
    );
    showPreview.value = true;
};
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('close')">
        <div v-if="patient && record" class="flex max-h-[85vh] flex-col">
            <div
                class="flex items-start justify-between border-b border-slate-200 px-6 py-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-700 text-sm font-semibold text-white"
                    >
                        {{
                            patient.name
                                .split(' ')
                                .map((p) => p[0])
                                .slice(0, 2)
                                .join('')
                        }}
                    </div>
                    <div>
                        <p
                            class="flex items-center gap-2 font-semibold text-slate-900"
                        >
                            {{ patient.name }}
                            <span
                                class="rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium capitalize text-brand-700"
                            >
                                {{
                                    patient.type === 'employee'
                                        ? 'Employee'
                                        : 'Student Assistant'
                                }}
                            </span>
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ patient.id }} &middot;
                            {{ patient.department ?? 'No department' }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="-mr-2 -mt-2 inline-flex h-11 w-11 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    <AppIcon name="x-mark" class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-6 py-4">
                <p
                    v-if="error"
                    class="mb-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"
                >
                    {{ error }}
                </p>

                <p
                    class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"
                >
                    Section 1 — Required Medical Clearances
                </p>
                <div class="mt-3 space-y-2">
                    <ApeLabTestCard
                        v-for="test in requiredTests"
                        :key="test.id"
                        :test="test"
                        :progress="uploadProgress[test.id]"
                        :feedback="feedbackByTest[test.id] ?? null"
                        :can-review="true"
                        @upload="(file) => emit('upload', test.id, file)"
                        @cancel-upload="emit('cancel-upload', test.id)"
                        @delete="emit('delete', test.document!.id)"
                        @toggle-reviewed="
                            (checked) =>
                                emit('toggle-reviewed', test.id, checked)
                        "
                        @view="openPreview(test)"
                    />

                    <p
                        v-if="requiredTests.length === 0"
                        class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500"
                    >
                        No required tests assigned yet.
                    </p>
                </div>

                <div
                    v-if="canManageTests && availableTestTypes.length > 0"
                    class="mt-3 flex items-center gap-2"
                >
                    <select
                        v-model="selectedTestType"
                        aria-label="Add a required test"
                        class="min-h-11 rounded-md border-slate-300 text-sm"
                    >
                        <option value="">Add a required test&hellip;</option>
                        <option
                            v-for="opt in availableTestTypes"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                    <SecondaryButton
                        class="min-h-11"
                        :disabled="!selectedTestType || isSubmitting"
                        @click="startAddTest"
                        >Add Test</SecondaryButton
                    >
                </div>

                <div class="mt-5">
                    <label
                        :for="`${uid}-physician-remarks`"
                        class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500"
                        >Physician Remarks</label
                    >
                    <textarea
                        :id="`${uid}-physician-remarks`"
                        v-model="remarksDraft"
                        rows="2"
                        class="mt-1 w-full rounded-md border-slate-300 text-sm"
                        placeholder="Add remarks for this clearance record&hellip;"
                    />
                    <div class="mt-1 flex justify-end">
                        <SecondaryButton
                            class="min-h-11"
                            :disabled="!remarksChanged || isSubmitting"
                            @click="startUpdateRemarks"
                        >
                            Save Remarks
                        </SecondaryButton>
                    </div>
                </div>

                <div class="mt-5 border-t border-slate-200 pt-4">
                    <button
                        type="button"
                        class="min-h-11 text-xs font-semibold uppercase tracking-[0.14em] text-slate-600 hover:text-slate-800"
                        :aria-expanded="showPastRecords"
                        @click="showPastRecords = !showPastRecords"
                    >
                        Section 2 — View Past Records ({{ pastRecords.length }})
                    </button>
                    <div v-if="showPastRecords" class="mt-2 space-y-2">
                        <p
                            v-if="pastRecords.length === 0"
                            class="text-sm text-slate-500"
                        >
                            No prior APE records for this patient.
                        </p>
                        <div
                            v-for="past in pastRecords"
                            :key="past.id"
                            class="flex items-center justify-between rounded-lg border border-slate-200 p-2 text-sm"
                        >
                            <span class="font-medium text-slate-700"
                                >AY {{ past.academic_year }}</span
                            >
                            <span class="text-xs text-slate-500">{{
                                statusLabel(past.status)
                            }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-4"
            >
                <div class="min-w-0 pr-3">
                    <p class="text-xs text-slate-500">
                        Academic Year {{ record.academic_year }} &middot; APE
                        Compliance Record
                    </p>
                    <p
                        v-if="!record.can_be_cleared && record.status !== 'cleared'"
                        :id="`${uid}-clear-reason`"
                        class="mt-0.5 text-xs text-slate-600"
                    >
                        To clear this record, every required test needs a
                        reviewed document.
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <SecondaryButton class="min-h-11" @click="emit('close')"
                        >Close</SecondaryButton
                    >
                    <PrimaryButton
                        class="min-h-11"
                        :aria-describedby="
                            !record.can_be_cleared && record.status !== 'cleared'
                                ? `${uid}-clear-reason`
                                : undefined
                        "
                        :disabled="
                            !record.can_be_cleared ||
                            isSubmitting ||
                            record.status === 'cleared'
                        "
                        @click="confirmingClear = true"
                    >
                        {{
                            record.status === 'cleared'
                                ? 'Cleared'
                                : `Clear ${patient.type === 'employee' ? 'Employee' : 'Student Assistant'} for ${record.academic_year}`
                        }}
                    </PrimaryButton>
                </div>
            </div>
        </div>

        <!-- Record still loading, or the request failed: never an empty box. -->
        <div v-else-if="show" class="px-6 py-8">
            <div v-if="error" role="alert" class="text-center">
                <AppIcon
                    name="exclamation-triangle"
                    class="mx-auto h-8 w-8 text-amber-700"
                />
                <p class="mt-3 text-base font-semibold text-slate-900">
                    This record could not be loaded.
                </p>
                <p class="mt-1 text-sm text-slate-600">{{ error }}</p>
                <div class="mt-4 flex items-center justify-center gap-2">
                    <SecondaryButton class="min-h-11" @click="emit('close')"
                        >Close</SecondaryButton
                    >
                    <PrimaryButton class="min-h-11" @click="emit('retry')"
                        >Try again</PrimaryButton
                    >
                </div>
            </div>
            <div
                v-else
                role="status"
                class="flex items-center justify-center gap-3 text-sm text-slate-600"
            >
                <AppIcon
                    name="activity"
                    class="h-5 w-5 animate-spin motion-reduce:animate-none"
                />
                Loading record&hellip;
            </div>
        </div>
    </Modal>

    <ApeFileViewer
        :show="showPreview"
        :items="previewItems"
        :index="previewIndex"
        @close="showPreview = false"
    />

    <ConfirmDialog
        :show="confirmingAddTest"
        :title="`Add ${addTestLabel} as a required test?`"
        message="This adds a new required clearance for the patient to submit. It can't be removed once added."
        icon="document"
        tone="primary"
        confirm-label="Add test"
        :processing="isSubmitting"
        processing-label="Adding…"
        @confirm="confirmAddTest"
        @cancel="confirmingAddTest = false"
    />

    <ConfirmDialog
        :show="confirmingRemarks"
        title="Save physician remarks?"
        message="This replaces the remarks on this clearance record."
        icon="pencil"
        tone="primary"
        confirm-label="Save remarks"
        :processing="isSubmitting"
        processing-label="Saving…"
        @confirm="confirmUpdateRemarks"
        @cancel="confirmingRemarks = false"
    >
        <p>{{ remarksDraft || '(empty)' }}</p>
    </ConfirmDialog>

    <ConfirmDialog
        v-if="patient && record"
        :show="confirmingClear"
        :title="`Clear ${patient.type === 'employee' ? 'employee' : 'student assistant'} for ${record.academic_year}?`"
        message="This marks the patient's APE record as fully cleared for the academic year."
        icon="check-circle"
        tone="success"
        confirm-label="Clear patient"
        :processing="isSubmitting"
        processing-label="Clearing…"
        @confirm="
            () => {
                emit('clear');
                confirmingClear = false;
            }
        "
        @cancel="confirmingClear = false"
    />
</template>
