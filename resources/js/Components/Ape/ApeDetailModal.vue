<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import ApeFilePreviewModal from '@/Components/Ape/ApeFilePreviewModal.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { computed, ref } from 'vue';

type RequiredTestDocument = {
    id: number;
    original_filename: string;
    mime_type: string;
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
    patient: { type: 'student' | 'employee'; id: string | number; name: string; department: string | null } | null;
    record: { id: number; academic_year: string; status: string; remarks: string | null; cleared_at: string | null; can_be_cleared: boolean } | null;
    requiredTests: RequiredTest[];
    availableTestTypes: { value: string; label: string }[];
    pastRecords: PastRecord[];
    isSubmitting: boolean;
    uploadProgress: Record<number, number>;
    error: string | null;
}>();

const emit = defineEmits<{
    close: [];
    upload: [requiredTestId: number, file: File];
    delete: [documentId: number];
    'add-test': [testType: string];
    'mark-reviewed': [requiredTestId: number];
    'update-remarks': [remarks: string];
    clear: [];
}>();

const remarksDraft = ref('');
const selectedTestType = ref('');
const showPastRecords = ref(false);

const onRemarksBlur = () => {
    if (remarksDraft.value !== (props.record?.remarks ?? '')) {
        emit('update-remarks', remarksDraft.value);
    }
};

const syncRemarksDraft = () => {
    remarksDraft.value = props.record?.remarks ?? '';
};

defineExpose({ syncRemarksDraft });

const onFileChange = (requiredTestId: number, event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file) emit('upload', requiredTestId, file);
    input.value = '';
};

const addTest = () => {
    if (selectedTestType.value) {
        emit('add-test', selectedTestType.value);
        selectedTestType.value = '';
    }
};

const statusLabel = (status: string) =>
    ({ cleared: 'Cleared', pending: 'Pending', incomplete: 'Incomplete', not_started: 'Not Started' })[status] ?? status;

const previewTest = ref<RequiredTest | null>(null);
const showPreview = ref(false);

const openPreview = (test: RequiredTest) => {
    previewTest.value = test;
    showPreview.value = true;
};

const previewUrl = computed(() =>
    previewTest.value?.document ? route('ape.compliance.documents.download', { apeDocument: previewTest.value.document.id }) : null,
);
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('close')">
        <div v-if="patient && record" class="flex max-h-[85vh] flex-col">
            <div class="flex items-start justify-between border-b border-slate-200 px-6 py-4">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-700 text-sm font-semibold text-white">
                        {{ patient.name.split(' ').map((p) => p[0]).slice(0, 2).join('') }}
                    </div>
                    <div>
                        <p class="flex items-center gap-2 font-semibold text-slate-900">
                            {{ patient.name }}
                            <span class="rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium capitalize text-brand-700">
                                {{ patient.type === 'employee' ? 'Employee' : 'Student Assistant' }}
                            </span>
                        </p>
                        <p class="text-xs text-slate-500">{{ patient.id }} &middot; {{ patient.department ?? 'No department' }}</p>
                    </div>
                </div>
                <button type="button" class="text-slate-400 hover:text-slate-600" @click="emit('close')">
                    <AppIcon name="x-mark" class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-6 py-4">
                <p v-if="error" class="mb-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Section 1 — Required Medical Clearances</p>
                <div class="mt-3 space-y-2">
                    <div
                        v-for="test in requiredTests"
                        :key="test.id"
                        class="rounded-lg border p-3"
                        :class="test.document ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-white'"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <AppIcon
                                    :name="test.document ? 'check-circle' : 'hourglass'"
                                    class="h-5 w-5"
                                    :class="test.document ? 'text-emerald-600' : 'text-amber-500'"
                                />
                                <div>
                                    <p class="text-sm font-semibold text-slate-900">{{ test.label }}</p>
                                    <p v-if="test.document" class="text-xs text-slate-500">
                                        {{ test.document.original_filename }}
                                        <span v-if="test.document.reviewed_at" class="text-emerald-600">&middot; Reviewed</span>
                                    </p>
                                    <p v-else-if="uploadProgress[test.id] === undefined" class="text-xs text-slate-500">No document uploaded yet</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    v-if="test.document"
                                    type="button"
                                    class="text-xs font-semibold text-brand-700 hover:underline"
                                    @click="openPreview(test)"
                                >
                                    View
                                </button>
                                <template v-if="uploadProgress[test.id] === undefined">
                                    <label class="cursor-pointer text-xs font-semibold text-slate-600 hover:underline">
                                        {{ test.document ? 'Replace' : 'Upload' }}
                                        <input type="file" class="hidden" accept=".pdf,.jpg,.jpeg,.png" @change="onFileChange(test.id, $event)" />
                                    </label>
                                    <button
                                        v-if="test.document"
                                        type="button"
                                        class="text-slate-400 hover:text-red-600"
                                        title="Delete document"
                                        @click="emit('delete', test.document.id)"
                                    >
                                        <AppIcon name="x-mark" class="h-4 w-4" />
                                    </button>
                                </template>
                                <button
                                    v-if="test.document && !test.document.reviewed_at"
                                    type="button"
                                    class="rounded-full bg-brand-700 px-2.5 py-1 text-xs font-medium text-white hover:bg-brand-800"
                                    @click="emit('mark-reviewed', test.id)"
                                >
                                    Mark Reviewed
                                </button>
                            </div>
                        </div>
                        <div v-if="uploadProgress[test.id] !== undefined" class="mt-2">
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div
                                    class="h-full rounded-full bg-brand-600 transition-all"
                                    :style="{ width: `${uploadProgress[test.id]}%` }"
                                />
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500">Uploading&hellip; {{ uploadProgress[test.id] }}%</p>
                        </div>
                    </div>

                    <p v-if="requiredTests.length === 0" class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500">
                        No required tests assigned yet.
                    </p>

                    <p v-else class="text-xs text-slate-500">Accepted formats: JPG, PNG, PDF &middot; Max 10MB</p>
                </div>

                <div v-if="canManageTests && availableTestTypes.length > 0" class="mt-3 flex items-center gap-2">
                    <select v-model="selectedTestType" class="rounded-md border-slate-300 text-sm">
                        <option value="">Add a required test&hellip;</option>
                        <option v-for="opt in availableTestTypes" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </select>
                    <SecondaryButton :disabled="!selectedTestType || isSubmitting" @click="addTest">Add Test</SecondaryButton>
                </div>

                <div class="mt-5">
                    <label class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Physician Remarks</label>
                    <textarea
                        v-model="remarksDraft"
                        rows="2"
                        class="mt-1 w-full rounded-md border-slate-300 text-sm"
                        placeholder="Add remarks for this clearance record&hellip;"
                        @blur="onRemarksBlur"
                    />
                </div>

                <div class="mt-5 border-t border-slate-200 pt-4">
                    <button type="button" class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500 hover:text-slate-700" @click="showPastRecords = !showPastRecords">
                        Section 2 — View Past Records ({{ pastRecords.length }})
                    </button>
                    <div v-if="showPastRecords" class="mt-2 space-y-2">
                        <p v-if="pastRecords.length === 0" class="text-sm text-slate-500">No prior APE records for this patient.</p>
                        <div v-for="past in pastRecords" :key="past.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-2 text-sm">
                            <span class="font-medium text-slate-700">AY {{ past.academic_year }}</span>
                            <span class="text-xs text-slate-500">{{ statusLabel(past.status) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-4">
                <p class="text-xs text-slate-500">AY {{ record.academic_year }} &middot; APE Compliance Record</p>
                <div class="flex items-center gap-2">
                    <SecondaryButton @click="emit('close')">Cancel</SecondaryButton>
                    <PrimaryButton :disabled="!record.can_be_cleared || isSubmitting || record.status === 'cleared'" @click="emit('clear')">
                        {{ record.status === 'cleared' ? 'Cleared' : `Clear ${patient.type === 'employee' ? 'Employee' : 'Student Assistant'} for ${record.academic_year}` }}
                    </PrimaryButton>
                </div>
            </div>
        </div>
    </Modal>

    <ApeFilePreviewModal
        :show="showPreview"
        :file-url="previewUrl"
        :filename="previewTest?.document?.original_filename ?? null"
        :mime-type="previewTest?.document?.mime_type ?? null"
        @close="showPreview = false"
    />
</template>
