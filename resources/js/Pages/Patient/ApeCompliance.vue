<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import ApeFilePreviewModal from '@/Components/Ape/ApeFilePreviewModal.vue';
import { usePatientLinks, usePatientNavigation } from '@/composables/usePatientNavigation';
import { useApeCompliance } from '@/composables/useApeCompliance';
import { useToast } from '@/composables/useToast';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type RequiredTestDocument = {
    id: number;
    original_filename: string;
    mime_type: string;
    uploaded_at: string | null;
    reviewed_at: string | null;
};

type RequiredTest = {
    id: number;
    test_type: string;
    label: string;
    document: RequiredTestDocument | null;
};

type PastRecord = { id: number; academic_year: string; status: string; cleared_at: string | null };

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    notificationCount: number;
    apeEligible?: boolean;
    record: { academic_year: string; status: string; cleared_at: string | null };
    requiredTests: RequiredTest[];
    pastRecords: PastRecord[];
}>();

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

const { error, uploadProgress, uploadFile, deleteJson } = useApeCompliance();
const requiredTests = ref<RequiredTest[]>(props.requiredTests);
const showPastRecords = ref(false);
const { success: toastSuccess, error: toastError } = useToast();

const cleared = computed(() => props.record.status === 'cleared');
const clearedCount = computed(() => requiredTests.value.filter((t) => t.document !== null).length);

const onFileChange = async (test: RequiredTest, event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    const result = await uploadFile<{ id: number; original_filename: string; mime_type: string; uploaded_at: string }>(
        route(`${props.patientType}.ape.compliance.document.store`, { apeRequiredTest: test.id }),
        file,
        test.id,
    );

    input.value = '';

    if (result) {
        test.document = {
            id: result.id,
            original_filename: result.original_filename,
            mime_type: result.mime_type,
            uploaded_at: result.uploaded_at,
            reviewed_at: null,
        };
        toastSuccess(`${test.label} uploaded successfully.`);
    } else {
        toastError(error.value ?? 'Upload failed. Please try again.');
    }
};

const onDelete = async (test: RequiredTest) => {
    if (!test.document) return;
    const result = await deleteJson(route(`${props.patientType}.ape.compliance.document.destroy`, { apeDocument: test.document.id }));
    if (result) {
        test.document = null;
        toastSuccess(`${test.label} document deleted.`);
    } else {
        toastError(error.value ?? 'Delete failed. Please try again.');
    }
};

const previewTest = ref<RequiredTest | null>(null);
const showPreview = ref(false);

const openPreview = (test: RequiredTest) => {
    previewTest.value = test;
    showPreview.value = true;
};

const previewUrl = computed(() =>
    previewTest.value?.document
        ? route(`${props.patientType}.ape.compliance.document.download`, { apeDocument: previewTest.value.document.id })
        : null,
);
</script>

<template>
    <Head title="APE Compliance" />

    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="studentName || (patientType === 'employee' ? 'Employee' : 'Student')"
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <main class="min-w-0 flex-1">
            <header class="border-b border-slate-200 bg-white px-4 py-4 shadow-sm sm:px-6 lg:px-8">
                <div class="flex items-center justify-between gap-4">
                    <p class="text-sm text-slate-500">
                        Patient Portal <span class="mx-2">&gt;</span> <span class="font-semibold text-slate-700">APE Compliance</span>
                    </p>
                    <div class="text-sm text-slate-600">ID {{ studentNumber }}</div>
                </div>
                <p class="mt-2 text-lg font-semibold text-slate-800">Annual Physical Exam &mdash; AY {{ record.academic_year }}</p>
            </header>

            <div class="p-4 sm:p-6 lg:p-8">
                <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-semibold text-slate-900">Your Clearance Status</h3>
                        <span
                            class="rounded-full px-3 py-1 text-xs font-semibold"
                            :class="cleared ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                        >
                            {{ cleared ? 'Cleared — Fit to Work' : 'Pending Clearance' }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ clearedCount }} of {{ requiredTests.length }} required documents uploaded.
                    </p>

                    <p v-if="error" class="mt-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

                    <div class="mt-4 space-y-2">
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
                                            <span v-if="test.document.reviewed_at" class="text-emerald-600">&middot; Reviewed by clinic</span>
                                            <span v-else class="text-amber-600">&middot; Awaiting physician review</span>
                                        </p>
                                        <p v-else-if="uploadProgress[test.id] === undefined" class="text-xs text-slate-500">Not yet uploaded</p>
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
                                        <label
                                            class="cursor-pointer rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                        >
                                            {{ test.document ? 'Replace' : 'Upload' }}
                                            <input
                                                type="file"
                                                class="hidden"
                                                accept=".pdf,.jpg,.jpeg,.png"
                                                @change="onFileChange(test, $event)"
                                            />
                                        </label>
                                        <button
                                            v-if="test.document"
                                            type="button"
                                            class="text-slate-400 hover:text-red-600"
                                            title="Delete document"
                                            @click="onDelete(test)"
                                        >
                                            <AppIcon name="x-mark" class="h-4 w-4" />
                                        </button>
                                    </template>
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
                    </div>

                    <p class="mt-3 text-xs text-slate-500">Accepted formats: JPG, PNG, PDF &middot; Max 10MB</p>
                </section>

                <section class="mt-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                    <button type="button" class="text-sm font-semibold text-slate-700" @click="showPastRecords = !showPastRecords">
                        View Past Records ({{ pastRecords.length }})
                    </button>
                    <div v-if="showPastRecords" class="mt-3 space-y-2">
                        <p v-if="pastRecords.length === 0" class="text-sm text-slate-500">No prior APE records on file.</p>
                        <div v-for="past in pastRecords" :key="past.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-2 text-sm">
                            <span class="font-medium text-slate-700">AY {{ past.academic_year }}</span>
                            <span class="text-xs text-slate-500 capitalize">{{ past.status }}</span>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    </ClinicPortalLayout>

    <ApeFilePreviewModal
        :show="showPreview"
        :file-url="previewUrl"
        :filename="previewTest?.document?.original_filename ?? null"
        :mime-type="previewTest?.document?.mime_type ?? null"
        @close="showPreview = false"
    />
</template>
