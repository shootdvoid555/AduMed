<script setup lang="ts">
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import ApeFileViewer, {
    type ViewerItem,
} from '@/Components/Ape/ApeFileViewer.vue';
import ApeLabTestCard from '@/Components/Ape/ApeLabTestCard.vue';
import { useApeCompliance } from '@/composables/useApeCompliance';
import {
    usePatientLinks,
    usePatientNavigation,
} from '@/composables/usePatientNavigation';
import { useApeFeedback } from '@/composables/useApeFeedback';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type RequiredTestDocument = {
    id: number;
    original_filename: string;
    mime_type: string;
    file_size: number;
    uploaded_at: string | null;
    reviewed_at: string | null;
};

type RequiredTest = {
    id: number;
    test_type: string;
    label: string;
    document: RequiredTestDocument | null;
};

type PastRecord = {
    id: number;
    academic_year: string;
    status: string;
    cleared_at: string | null;
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    notificationCount: number;
    apeEligible?: boolean;
    record: {
        academic_year: string;
        status: string;
        cleared_at: string | null;
    };
    requiredTests: RequiredTest[];
    pastRecords: PastRecord[];
}>();

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

const { error, uploadProgress, uploadFile, cancelUpload, deleteJson } =
    useApeCompliance();
const requiredTests = ref<RequiredTest[]>(props.requiredTests);
const showPastRecords = ref(false);
const { feedbackByTest, setFeedback } = useApeFeedback();

const cleared = computed(() => props.record.status === 'cleared');
const clearedCount = computed(
    () => requiredTests.value.filter((t) => t.document !== null).length,
);

const onUpload = async (test: RequiredTest, file: File) => {
    const result = await uploadFile<{
        id: number;
        original_filename: string;
        mime_type: string;
        file_size: number;
        uploaded_at: string;
    }>(
        route(`${props.patientType}.ape.compliance.document.store`, {
            apeRequiredTest: test.id,
        }),
        file,
        test.id,
    );

    if (result) {
        test.document = {
            id: result.id,
            original_filename: result.original_filename,
            mime_type: result.mime_type,
            file_size: result.file_size,
            uploaded_at: result.uploaded_at,
            reviewed_at: null,
        };
        setFeedback(test.id, 'success', `${test.label} uploaded successfully.`);
    } else if (error.value) {
        setFeedback(test.id, 'error', error.value);
        error.value = null;
    }
};

const onDelete = async (test: RequiredTest) => {
    if (!test.document) return;
    const result = await deleteJson(
        route(`${props.patientType}.ape.compliance.document.destroy`, {
            apeDocument: test.document.id,
        }),
    );
    if (result) {
        test.document = null;
        setFeedback(test.id, 'success', `${test.label} document deleted.`);
    } else {
        setFeedback(test.id, 'error', error.value ?? 'Delete failed. Please try again.');
        error.value = null;
    }
};

const testsWithDocument = computed(() =>
    requiredTests.value.filter((test) => test.document !== null),
);

const previewItems = computed<ViewerItem[]>(() =>
    testsWithDocument.value.map((test) => ({
        url: route(`${props.patientType}.ape.compliance.document.download`, {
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
    <Head title="APE Compliance" />

    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="
            studentName || (patientType === 'employee' ? 'Employee' : 'Student')
        "
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <PortalPageTitle icon="check-circle" title="APE Compliance" />
        <div class="min-w-0 flex-1">

            <p class="px-4 pt-4 text-sm font-medium text-slate-600 sm:px-6 sm:pt-6 lg:px-8 lg:pt-8">Annual Physical Exam &mdash; Academic Year {{ record.academic_year }}</p>

            <div class="p-4 sm:p-6 lg:p-8">
                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-semibold text-slate-900">
                            Your Clearance Status
                        </h3>
                        <span
                            class="rounded-full px-3 py-1 text-xs font-semibold"
                            :class="
                                cleared
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            "
                        >
                            {{
                                cleared
                                    ? 'Cleared — Fit to Work'
                                    : 'Pending Clearance'
                            }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ clearedCount }} of
                        {{ requiredTests.length }} required documents uploaded.
                    </p>

                    <p
                        v-if="error"
                        role="alert"
                        class="mt-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"
                    >
                        {{ error }}
                    </p>

                    <div class="mt-4 space-y-2">
                        <ApeLabTestCard
                            v-for="test in requiredTests"
                            :key="test.id"
                            :test="test"
                            :progress="uploadProgress[test.id]"
                            :feedback="feedbackByTest[test.id] ?? null"
                            :can-review="false"
                            :can-replace="!cleared"
                            :can-delete="!cleared && !test.document?.reviewed_at"
                            :locked-reason="
                                cleared
                                    ? 'Your APE is cleared, so these documents can no longer be changed. Contact the clinic if something needs correcting.'
                                    : test.document?.reviewed_at
                                      ? 'The clinic has reviewed this document, so it can no longer be deleted. You can still replace it.'
                                      : null
                            "
                            @upload="(file) => onUpload(test, file)"
                            @cancel-upload="cancelUpload(test.id)"
                            @delete="onDelete(test)"
                            @view="openPreview(test)"
                        />
                    </div>
                </section>

                <section
                    class="mt-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <button
                        type="button"
                        class="min-h-11 text-sm font-semibold text-slate-700"
                        :aria-expanded="showPastRecords"
                        @click="showPastRecords = !showPastRecords"
                    >
                        View Past Records ({{ pastRecords.length }})
                    </button>
                    <div v-if="showPastRecords" class="mt-3 space-y-2">
                        <p
                            v-if="pastRecords.length === 0"
                            class="text-sm text-slate-500"
                        >
                            No prior APE records on file.
                        </p>
                        <div
                            v-for="past in pastRecords"
                            :key="past.id"
                            class="flex items-center justify-between rounded-lg border border-slate-200 p-2 text-sm"
                        >
                            <span class="font-medium text-slate-700"
                                >AY {{ past.academic_year }}</span
                            >
                            <span class="text-xs capitalize text-slate-500">{{
                                past.status
                            }}</span>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </ClinicPortalLayout>

    <ApeFileViewer
        :show="showPreview"
        :items="previewItems"
        :index="previewIndex"
        @close="showPreview = false"
    />
</template>
